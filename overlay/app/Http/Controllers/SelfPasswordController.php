<?php

namespace App\Http\Controllers;

use App\Models\EmailDomain;
use App\Models\EmailSetting;
use App\Models\LdapSetting;
use App\Models\SelfPasswordAudit;
use App\Models\SelfPasswordReset;
use App\Services\LdapService;
use App\Services\WindowsAgentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Fluxo publico (sem login) que permite o proprio colaborador redefinir a
 * senha dele no AD, em duas etapas:
 *
 *  1) Informa usuario, CPF e e-mail. O sistema confirma que o CPF informado
 *     bate com o campo "Caixa Postal" (postOfficeBox) cadastrado no AD para
 *     aquele usuario - o e-mail informado NAO e verificado no AD, serve so
 *     como destino do codigo de verificacao. Se conferir, gera um codigo de
 *     4 digitos e envia por e-mail (usando a mesma conta configurada em
 *     Config. E-mail).
 *
 *  2) O colaborador digita o codigo recebido. Se estiver correto e ainda
 *     dentro do prazo, a senha nova (definida na etapa 1) e aplicada no AD.
 *
 * O estado entre as duas etapas fica na sessao do navegador (ID do registro
 * em self_password_resets), nunca exposto em campos de formulario.
 */
class SelfPasswordController extends Controller
{
    private const CODE_TTL_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    public function show(Request $request)
    {
        $reset = $this->currentReset($request);

        if ($reset && !$reset->isExpired()) {
            return view('selfpassword.index', ['step' => 2, 'email' => $reset->email]);
        }

        if ($reset) {
            $reset->delete();
            $request->session()->forget('self_password_reset_id');
        }

        return view('selfpassword.index', ['step' => 1]);
    }

    public function requestCode(Request $request, LdapService $ldap)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'cpf' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'terms' => ['accepted'],
            'new_password' => [
                'required', 'string', 'min:12', 'confirmed',
                'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[^A-Za-z0-9]/',
            ],
        ], [
            'terms.accepted' => 'É necessário confirmar a declaração antes de continuar.',
            'new_password.min' => 'A senha deve ter no mínimo 12 caracteres.',
            'new_password.regex' => 'A senha deve conter letra maiúscula, minúscula e caractere especial.',
            'new_password.confirmed' => 'A confirmação de senha não corresponde.',
        ]);

        $cpfDigits = preg_replace('/\D/', '', $data['cpf']);

        if (!$this->isValidCpf($cpfDigits)) {
            return back()->with('selfpw_error', 'CPF inválido.')->withInput();
        }

        $emailDomain = strtolower(substr($data['email'], strrpos($data['email'], '@') + 1));
        $allowedDomains = EmailDomain::pluck('domain')->map(fn ($d) => strtolower($d))->all();

        if (empty($allowedDomains)) {
            return back()->with('selfpw_error', 'Nenhum domínio de e-mail corporativo foi cadastrado ainda. Contate o administrador.')->withInput();
        }

        if (!in_array($emailDomain, $allowedDomains, true)) {
            return back()->with('selfpw_error', 'Utilize um e-mail corporativo válido. Domínios pessoais não são aceitos.')->withInput();
        }

        try {
            $user = $ldap->findUser($data['username']);
        } catch (Throwable $e) {
            Log::error('SelfPassword: erro ao consultar o AD - ' . $e->getMessage());

            return back()->with('selfpw_error', 'Não foi possível verificar seus dados agora. Tente novamente em alguns minutos.')->withInput();
        }

        $cpfCadastrado = $user ? preg_replace('/\D/', '', (string) ($user['post_office_box'] ?? '')) : null;

        // Mensagem de erro proposital-mente generica (nao diz se foi o
        // usuario ou o CPF que nao bateu), para nao dar pista a tentativas
        // de adivinhacao.
        if (!$user || $user['disabled'] || !$cpfCadastrado || $cpfCadastrado !== $cpfDigits) {
            return back()->with('selfpw_error', 'Não foi possível confirmar seus dados. Verifique o usuário e o CPF informados.')->withInput();
        }

        $emailSetting = EmailSetting::first();

        if (!$emailSetting || !$emailSetting->active) {
            return back()->with('selfpw_error', 'O envio de e-mail ainda não foi configurado neste sistema. Contate o administrador.')->withInput();
        }

        $code = (string) random_int(1000, 9999);

        // Remove qualquer solicitacao anterior pendente deste mesmo usuario.
        SelfPasswordReset::where('username', $data['username'])->delete();

        $reset = SelfPasswordReset::create([
            'username' => $data['username'],
            'email' => $data['email'],
            'cpf' => $cpfDigits,
            'new_password' => $data['new_password'],
            'code' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
        ]);

        try {
            $this->sendCodeByEmail($emailSetting, $data['email'], $code);
        } catch (Throwable $e) {
            $reset->delete();
            Log::error('SelfPassword: erro ao enviar e-mail com o código - ' . $e->getMessage());

            return back()->with('selfpw_error', 'Não foi possível enviar o e-mail com o código. Verifique as configurações de e-mail ou tente novamente.')->withInput();
        }

        $request->session()->put('self_password_reset_id', $reset->id);

        return redirect()->route('selfpassword.index')->with('selfpw_status', 'Enviamos um código de verificação para o e-mail informado.');
    }

    public function confirmCode(Request $request, LdapService $ldap, WindowsAgentService $agent)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:4'],
        ]);

        $reset = $this->currentReset($request);

        if (!$reset) {
            return redirect()->route('selfpassword.index')->with('selfpw_error', 'Sua solicitação expirou. Comece novamente.');
        }

        if ($reset->isExpired()) {
            $reset->delete();
            $request->session()->forget('self_password_reset_id');

            return redirect()->route('selfpassword.index')->with('selfpw_error', 'O código expirou. Comece novamente.');
        }

        if ($reset->attempts >= self::MAX_ATTEMPTS) {
            $reset->delete();
            $request->session()->forget('self_password_reset_id');

            return redirect()->route('selfpassword.index')->with('selfpw_error', 'Número máximo de tentativas excedido. Comece novamente.');
        }

        if (!Hash::check($data['code'], $reset->code)) {
            $reset->increment('attempts');

            return back()->with('selfpw_error', 'Código inválido.');
        }

        try {
            $ldapSettings = LdapSetting::first();

            if ($ldapSettings && $ldapSettings->use_windows_agent) {
                $agent->resetPassword($reset->username, $reset->new_password, false);
            } else {
                $ldap->resetPassword($reset->username, $reset->new_password, false);
            }
        } catch (Throwable $e) {
            return back()->with('selfpw_error', 'Não foi possível alterar sua senha agora: ' . $e->getMessage());
        }

        SelfPasswordAudit::create([
            'username' => $reset->username,
            'cpf' => $reset->cpf,
            'email' => $reset->email,
            'used_at' => now(),
        ]);

        $reset->delete();
        $request->session()->forget('self_password_reset_id');

        return view('selfpassword.index', ['step' => 3]);
    }

    public function cancel(Request $request)
    {
        $reset = $this->currentReset($request);
        $reset?->delete();
        $request->session()->forget('self_password_reset_id');

        return redirect()->route('selfpassword.index');
    }

    private function currentReset(Request $request): ?SelfPasswordReset
    {
        $id = $request->session()->get('self_password_reset_id');

        return $id ? SelfPasswordReset::find($id) : null;
    }

    /**
     * Envia o codigo de verificacao usando as mesmas credenciais cadastradas
     * em Config. E-mail (pensado para conta Gmail com senha de app - as
     * mesmas credenciais usadas para IMAP funcionam tambem para SMTP).
     */
    private function sendCodeByEmail(EmailSetting $emailSetting, string $destinatario, string $code): void
    {
        Config::set('mail.mailers.smtp.host', 'smtp.gmail.com');
        Config::set('mail.mailers.smtp.port', 587);
        Config::set('mail.mailers.smtp.encryption', 'tls');
        Config::set('mail.mailers.smtp.username', $emailSetting->username);
        Config::set('mail.mailers.smtp.password', $emailSetting->password);
        Config::set('mail.from.address', $emailSetting->username);
        Config::set('mail.from.name', 'CIT - Sistema de Orçamentos');
        Config::set('mail.default', 'smtp');

        Mail::raw(
            "Seu código de verificação para redefinição de senha é: {$code}\n\n" .
            'Este código expira em ' . self::CODE_TTL_MINUTES . " minutos.\n\n" .
            "Se você não solicitou esta alteração, ignore este e-mail e comunique o setor de TI imediatamente.\n\n" .
            "-----------------------------------------------------------------\n" .
            "AVISO LEGAL\n" .
            "-----------------------------------------------------------------\n" .
            "Este código foi enviado exclusivamente para o e-mail cadastrado pelo\n" .
            "próprio colaborador no sistema de autoatendimento de senha. A\n" .
            "utilização indevida deste código, ou a solicitação de redefinição de\n" .
            "senha em nome de terceiros sem autorização, pode configurar crime,\n" .
            "sujeitando o responsável às penalidades previstas em:\n\n" .
            "- Artigo 154-A do Código Penal (Invasão de dispositivo informático)\n" .
            "- Artigo 155, § 4º-B do Código Penal (Furto qualificado por fraude eletrônica)\n" .
            "- Artigo 171 do Código Penal (Estelionato)\n" .
            "- Artigo 171, § 2º-A do Código Penal (Fraude eletrônica)\n" .
            "- Artigo 299 do Código Penal (Falsidade ideológica)\n" .
            "- Artigo 307 do Código Penal (Falsa identidade)\n" .
            "- Artigo 308 do Código Penal (Uso de documento alheio)\n" .
            "- Lei nº 12.737/2012 (Lei Carolina Dieckmann)\n" .
            "- Lei nº 14.155/2021 (Lei que endureceu crimes cibernéticos)\n" .
            "- Lei nº 13.709/2018 (Lei Geral de Proteção de Dados - LGPD)\n",
            function ($message) use ($destinatario) {
                $message->to($destinatario)->subject('selfpasswordvia1 - Código de verificação');
            }
        );
    }

    /**
     * Validacao padrao de CPF (digitos verificadores), para rejeitar CPFs
     * obviamente invalidos antes mesmo de consultar o AD.
     */
    private function isValidCpf(string $cpf): bool
    {
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($posicao = 9; $posicao < 11; $posicao++) {
            $soma = 0;

            for ($indice = 0; $indice < $posicao; $indice++) {
                $soma += (int) $cpf[$indice] * (($posicao + 1) - $indice);
            }

            $digito = ((10 * $soma) % 11) % 10;

            if ((int) $cpf[$posicao] !== $digito) {
                return false;
            }
        }

        return true;
    }
}
