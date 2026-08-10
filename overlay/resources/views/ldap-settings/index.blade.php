@extends('layouts.app')

@section('title', 'Configurações de LDAP/AD')

@section('content')
    <h1 class="h3 mb-4">Configurações de LDAP / Active Directory</h1>

    <div class="alert alert-info">
        Cadastre aqui uma <strong>conta de serviço</strong> do seu Active Directory (com permissão de
        redefinir senha de outros usuários) para que este sistema possa buscar usuários e trocar a
        senha deles diretamente no AD. A troca de senha só funciona com <strong>LDAPS</strong> (conexão
        criptografada), exigência do próprio Active Directory.
    </div>

    @if (session('ldap_error'))
        <div class="alert alert-danger">{{ session('ldap_error') }}</div>
    @endif

    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="bg-white p-4 rounded shadow-sm h-100">
                <h2 class="h5 mb-3">Conexão com o Active Directory</h2>

                <form action="{{ route('ldap-settings.update') }}" method="POST">
                    @csrf

                    <div class="mb-3">
                        <label for="host" class="form-label">Servidor (Controlador de Domínio)</label>
                        <input type="text" name="host" id="host" class="form-control"
                               value="{{ old('host', optional($settings)->host) }}"
                               placeholder="dc01.empresa.local" required>
                    </div>

                    <div class="mb-3">
                        <label for="port" class="form-label">Porta</label>
                        <input type="number" name="port" id="port" class="form-control"
                               value="{{ old('port', optional($settings)->port ?? 636) }}" required>
                        <div class="form-text">636 = LDAPS (padrão). 389 = LDAP sem criptografia (não permite trocar senha).</div>
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="use_ldaps" id="use_ldaps" class="form-check-input" value="1"
                               {{ optional($settings)->use_ldaps !== false ? 'checked' : '' }}>
                        <label for="use_ldaps" class="form-check-label">Usar LDAPS (obrigatório para redefinir senha)</label>
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="ignore_cert_validation" id="ignore_cert_validation" class="form-check-input" value="1"
                               {{ optional($settings)->ignore_cert_validation !== false ? 'checked' : '' }}>
                        <label for="ignore_cert_validation" class="form-check-label">
                            Ignorar validação do certificado TLS (marque se o AD usa certificado interno/autoassinado)
                        </label>
                    </div>

                    <div class="mb-3">
                        <label for="base_dn" class="form-label">Base DN</label>
                        <input type="text" name="base_dn" id="base_dn" class="form-control"
                               value="{{ old('base_dn', optional($settings)->base_dn) }}"
                               placeholder="DC=empresa,DC=local" required>
                        <div class="form-text">Ponto de partida da busca por usuários no AD.</div>
                    </div>

                    <div class="mb-3">
                        <label for="bind_dn" class="form-label">Conta de serviço</label>
                        <input type="text" name="bind_dn" id="bind_dn" class="form-control"
                               value="{{ old('bind_dn', optional($settings)->bind_dn) }}"
                               placeholder="svc-ldap ou svc-ldap@empresa.local" required>
                        <div class="form-text">
                            Usuário do AD usado só para autenticar e trocar senhas de terceiros. Precisa ter a
                            permissão delegada "Reset password" nas OUs relevantes. Pode ser um DN completo, um
                            UPN (usuario@dominio) ou apenas o nome — nesse caso o "Domínio (sufixo UPN)" abaixo
                            é usado para completar.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="bind_password" class="form-label">Senha da conta de serviço</label>
                        <input type="password" name="bind_password" id="bind_password" class="form-control"
                               placeholder="{{ $settings ? 'Deixe em branco para manter a atual' : '' }}">
                    </div>

                    <div class="mb-3">
                        <label for="account_domain" class="form-label">Domínio (sufixo UPN)</label>
                        <input type="text" name="account_domain" id="account_domain" class="form-control"
                               value="{{ old('account_domain', optional($settings)->account_domain) }}"
                               placeholder="empresa.local">
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="active" id="active" class="form-check-input" value="1"
                               {{ optional($settings)->active !== false ? 'checked' : '' }}>
                        <label for="active" class="form-check-label">Integração ativa</label>
                    </div>

                    <button type="submit" class="btn btn-success">Salvar Configurações</button>
                </form>

                @if ($settings)
                    <form action="{{ route('ldap-settings.test') }}" method="POST" class="mt-3">
                        @csrf
                        <button type="submit" class="btn btn-outline-dark">🔌 Testar Conexão</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="bg-white p-4 rounded shadow-sm h-100">
                <h2 class="h5 mb-3">Método de Troca de Senha</h2>
                <p class="text-muted small">
                    O Active Directory só permite alterar senha em conexão criptografada
                    (LDAPS). Se seu AD não tem LDAPS configurado, use um agente PowerShell
                    rodando numa máquina Windows do domínio — ele troca a senha via Kerberos,
                    que não exige LDAPS.
                </p>

                <form action="{{ route('ldap-settings.update') }}" method="POST">
                    @csrf
                    <input type="hidden" name="host" value="{{ old('host', optional($settings)->host) }}">
                    <input type="hidden" name="port" value="{{ old('port', optional($settings)->port ?? 636) }}">
                    <input type="hidden" name="base_dn" value="{{ old('base_dn', optional($settings)->base_dn) }}">
                    <input type="hidden" name="bind_dn" value="{{ old('bind_dn', optional($settings)->bind_dn) }}">
                    <input type="hidden" name="account_domain" value="{{ old('account_domain', optional($settings)->account_domain) }}">
                    <input type="hidden" name="use_ldaps" value="{{ optional($settings)->use_ldaps ? '1' : '0' }}">
                    <input type="hidden" name="ignore_cert_validation" value="{{ optional($settings)->ignore_cert_validation ? '1' : '0' }}">
                    <input type="hidden" name="active" value="1">

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="use_windows_agent" id="use_windows_agent" class="form-check-input" value="1"
                               {{ optional($settings)->use_windows_agent ? 'checked' : '' }}>
                        <label for="use_windows_agent" class="form-check-label">
                            Usar agente Windows para trocar senha (em vez de LDAPS direto)
                        </label>
                    </div>

                    <div class="mb-3">
                        <label for="agent_url" class="form-label">URL do Agente</label>
                        <input type="text" name="agent_url" id="agent_url" class="form-control"
                               value="{{ old('agent_url', optional($settings)->agent_url) }}"
                               placeholder="http://servidor-agente.empresa.local:8443">
                    </div>

                    <div class="mb-3">
                        <label for="agent_token" class="form-label">Token do Agente</label>
                        <input type="password" name="agent_token" id="agent_token" class="form-control"
                               placeholder="{{ optional($settings)->agent_token ? 'Deixe em branco para manter o atual' : '' }}">
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="agent_verify_ssl" id="agent_verify_ssl" class="form-check-input" value="1"
                               {{ optional($settings)->agent_verify_ssl !== false ? 'checked' : '' }}>
                        <label for="agent_verify_ssl" class="form-check-label">Verificar certificado SSL do agente (se ele usar HTTPS)</label>
                    </div>

                    <button type="submit" class="btn btn-success">Salvar</button>
                </form>

                @if (optional($settings)->agent_url)
                    <form action="{{ route('ldap-settings.agent-test') }}" method="POST" class="mt-3">
                        @csrf
                        <button type="submit" class="btn btn-outline-dark">🔌 Testar Agente</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <div class="row" >
        <div class="col-lg-6 mb-4">
            <div class="bg-white p-4 rounded shadow-sm h-100">
                <h2 class="h5 mb-3">Buscar Usuário no AD</h2>

                <form action="{{ route('ldap-settings.search-user') }}" method="POST" class="row g-2 mb-4">
                    @csrf
                    <div class="col-12">
                        <input type="text" name="username" class="form-control"
                               value="{{ old('username') }}"
                               placeholder="Login do usuário (sAMAccountName)" required>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-outline-success w-100">🔍 Buscar</button>
                    </div>
                </form>

                @if (session('ldap_user'))
                    @php $foundUser = session('ldap_user'); @endphp
                    <div class="alert {{ $foundUser['disabled'] ? 'alert-warning' : 'alert-success' }} mb-4">
                        <strong>{{ $foundUser['full_name'] ?? $foundUser['name'] ?? $foundUser['username'] }}</strong>
                        ({{ $foundUser['username'] }})<br>
                        <strong>E-mail:</strong> {{ $foundUser['email'] ?? 'não cadastrado' }}<br>
                        <strong>Caixa Postal:</strong> {{ $foundUser['post_office_box'] ?? 'não cadastrada' }}<br>
                        <strong>OU atual:</strong> <code class="small">{{ $foundUser['ou'] ?? '-' }}</code><br>
                        <strong>Status:</strong> {{ $foundUser['disabled'] ? 'Conta desabilitada' : 'Conta ativa' }}<br>
                        <strong>Grupos:</strong>
                        @if (!empty($foundUser['groups']))
                            {{ implode(', ', $foundUser['groups']) }}
                        @else
                            nenhum grupo encontrado
                        @endif
                    </div>
                @endif

                <hr>

                <h2 class="h6 mb-3">Mover Usuário entre OUs</h2>

                <form action="{{ route('ldap-settings.move-user') }}" method="POST" class="mb-4">
                    @csrf

                    <div class="mb-3">
                        <label for="move_username" class="form-label">Login do usuário (sAMAccountName)</label>
                        <input type="text" name="username" id="move_username" class="form-control"
                               value="{{ old('username', session('ldap_user')['username'] ?? '') }}" required>
                    </div>

                    <div class="mb-3">
                        <label for="new_ou" class="form-label">Nova OU (DN completo)</label>
                        <input type="text" name="new_ou" id="new_ou" class="form-control"
                               value="{{ old('new_ou') }}"
                               placeholder="OU=Financeiro,OU=Usuarios,DC=empresa,DC=local" required>
                        <div class="form-text">
                            Cole o DN completo da OU de destino. Você pode copiar essa informação
                            direto do "Active Directory Users and Computers" (propriedades da OU).
                        </div>
                    </div>

                    <button type="submit" class="btn btn-warning"
                            onclick="return confirm('Confirma mover este usuário para a nova OU?');">
                        📁 Mover Usuário
                    </button>
                </form>

                <hr>

                <h2 class="h6 mb-3">Redefinir Senha</h2>

                <form action="{{ route('ldap-settings.reset-password') }}" method="POST">
                    @csrf

                    <div class="mb-3">
                        <label for="reset_username" class="form-label">Login do usuário (sAMAccountName)</label>
                        <input type="text" name="username" id="reset_username" class="form-control"
                               value="{{ old('username', session('ldap_user')['username'] ?? '') }}" required>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label">Nova senha</label>
                        <input type="password" name="new_password" id="new_password" class="form-control"
                               minlength="8" required>
                    </div>

                    <div class="mb-3">
                        <label for="new_password_confirmation" class="form-label">Confirmar nova senha</label>
                        <input type="password" name="new_password_confirmation" id="new_password_confirmation" class="form-control"
                               minlength="8" required>
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="force_change" id="force_change" class="form-check-input" value="1">
                        <label for="force_change" class="form-check-label">Exigir troca de senha no próximo logon</label>
                    </div>

                    <button type="submit" class="btn btn-danger"
                            onclick="return confirm('Confirma a redefinição da senha deste usuário no AD?');">
                        🔑 Redefinir Senha no AD
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="bg-white p-4 rounded shadow-sm h-100">
                <h2 class="h5 mb-3">Como preparar o Agente Windows</h2>
                <ol class="mb-0">
                    <li>Escolha uma máquina Windows <strong>no domínio</strong> (não precisa ser o DC).</li>
                    <li>Instale o módulo <code>ActiveDirectory</code> (RSAT) nela.</li>
                    <li>
                        Delegue à conta que vai rodar o agente a permissão
                        <strong>"Reset Password"</strong> nas OUs relevantes (mesma
                        permissão que a conta de serviço LDAP precisaria).
                    </li>
                    <li>Copie o script <code>agente_troca_senha.ps1</code> para essa máquina e configure-o como serviço (veja o guia que acompanha o script).</li>
                    <li>Preencha a URL e o token do agente na coluna acima e clique em "Testar Agente".</li>
                </ol>
            </div>
        </div>
    </div>

    <div class="bg-white p-4 rounded shadow-sm">
        <h2 class="h6">Como preparar a conta de serviço no AD (para busca/LDAPS)</h2>
        <ol class="mb-0">
            <li>Crie um usuário dedicado (ex: <code>svc-ldap</code>) só para esta integração.</li>
            <li>
                No AD, delegue a essa conta a permissão <strong>"Reset Password"</strong> nas
                Organizational Units (OUs) onde estão os usuários que devem poder ser redefinidos
                (Delegation of Control Wizard).
            </li>
            <li>Garanta que o Controlador de Domínio aceita LDAPS na porta 636 (certificado instalado).</li>
            <li>Preencha os dados acima e clique em "Testar Conexão".</li>
        </ol>
    </div>
@endsection
