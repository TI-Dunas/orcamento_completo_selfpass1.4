<?php

namespace App\Services;

use App\Models\LdapSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Servico responsavel por pedir a troca de senha de um usuario do AD a um
 * agente PowerShell rodando numa maquina Windows do dominio (veja
 * scripts-windows/agente_troca_senha.ps1).
 *
 * Usado como alternativa ao LdapService::resetPassword() quando o AD nao
 * tem LDAPS configurado - o agente troca a senha localmente via Kerberos/
 * RPC (Set-ADAccountPassword), que nao exige conexao LDAP criptografada.
 */
class WindowsAgentService
{
    protected ?LdapSetting $settings;

    public function __construct()
    {
        $this->settings = LdapSetting::first();
    }

    public function resetPassword(string $username, string $newPassword, bool $forceChangeAtLogon = false): void
    {
        if (!$this->settings || !$this->settings->agent_url) {
            throw new RuntimeException('O agente Windows ainda não foi configurado nas configurações de LDAP/AD.');
        }

        try {
            $response = Http::withOptions(['verify' => (bool) $this->settings->agent_verify_ssl])
                ->withHeaders(['X-Agent-Token' => $this->settings->agent_token])
                ->timeout(15)
                ->post(rtrim($this->settings->agent_url, '/') . '/reset-password', [
                    'username' => $username,
                    'new_password' => $newPassword,
                    'force_change_at_logon' => $forceChangeAtLogon,
                ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('Não foi possível conectar ao agente Windows: ' . $e->getMessage());
        }

        if (!$response->successful()) {
            $mensagem = $response->json('message') ?? $response->body();

            throw new RuntimeException('O agente Windows retornou um erro: ' . $mensagem);
        }

        if ($response->json('success') !== true) {
            throw new RuntimeException('O agente Windows não confirmou a troca de senha: ' . ($response->json('message') ?? 'motivo desconhecido.'));
        }
    }

    public function testConnection(): bool
    {
        if (!$this->settings || !$this->settings->agent_url) {
            throw new RuntimeException('O agente Windows ainda não foi configurado.');
        }

        try {
            $response = Http::withOptions(['verify' => (bool) $this->settings->agent_verify_ssl])
                ->withHeaders(['X-Agent-Token' => $this->settings->agent_token])
                ->timeout(10)
                ->get(rtrim($this->settings->agent_url, '/') . '/ping');
        } catch (\Throwable $e) {
            throw new RuntimeException('Não foi possível conectar ao agente Windows: ' . $e->getMessage());
        }

        if (!$response->successful()) {
            throw new RuntimeException('O agente Windows respondeu com erro: ' . $response->body());
        }

        return true;
    }
}
