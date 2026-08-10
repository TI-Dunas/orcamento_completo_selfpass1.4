<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Redefinir Senha - CIT</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #0d3b26;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 0;
        }
        .selfpw-card { max-width: 460px; width: 100%; }
        .code-input {
            font-size: 1.8rem;
            letter-spacing: 0.6rem;
            text-align: center;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="card selfpw-card p-4 shadow">
        <div class="text-center mb-3">
            <img src="{{ asset('images/logo.jpg') }}" alt="Logo CIT" height="70" class="rounded mb-2">
            <h1 class="h5 mt-2 mb-0">Redefinição de Senha</h1>
            <p class="text-muted small mb-0">Autoatendimento - Active Directory</p>
        </div>

        @if (session('selfpw_status'))
            <div class="alert alert-success">{{ session('selfpw_status') }}</div>
        @endif

        @if (session('selfpw_error'))
            <div class="alert alert-danger">{{ session('selfpw_error') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        {{-- ==================== ETAPA 1: dados + nova senha ==================== --}}
        @if ($step === 1)
            <form action="{{ route('selfpassword.request') }}" method="POST" id="formSolicitar">
                @csrf

                <div class="mb-3">
                    <label for="username" class="form-label">Usuário (login de rede)</label>
                    <input type="text" name="username" id="username" class="form-control"
                           value="{{ old('username') }}" required autofocus>
                </div>

                <div class="mb-3">
                    <label for="cpf" class="form-label">CPF (só números)</label>
                    <input type="text" name="cpf" id="cpf" class="form-control" inputmode="numeric"
                           maxlength="14" placeholder="000.000.000-00"
                           value="{{ old('cpf') }}" required>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label">E-mail corporativo</label>
                    <input type="email" name="email" id="email" class="form-control"
                           placeholder="para onde enviaremos o código"
                           value="{{ old('email') }}" required>
                </div>

                <div class="mb-3">
                    <label for="new_password" class="form-label">Nova senha</label>
                    <input type="password" name="new_password" id="new_password" class="form-control" required>
                    <div class="form-text">Mínimo 12 caracteres, com letra maiúscula, minúscula e caractere especial.</div>
                </div>

                <div class="mb-3">
                    <label for="new_password_confirmation" class="form-label">Confirmar nova senha</label>
                    <input type="password" name="new_password_confirmation" id="new_password_confirmation" class="form-control" required>
                </div>

                <div class="mb-3 form-check">
                    <input type="checkbox" name="terms" id="terms" class="form-check-input" value="1" required>
                    <label for="terms" class="form-check-label small">
                        Declaro que este é o meu e-mail e os meus dados, e estou ciente das
                        responsabilidades legais desta ação.
                    </label>
                </div>

                <button type="submit" id="btnEnviar" class="btn btn-success w-100" disabled>Enviar</button>
            </form>

            <div class="text-center mt-3">
                <a href="{{ route('login') }}" class="small text-muted">Voltar para o login</a>
            </div>

        {{-- ==================== ETAPA 2: confirmar codigo ==================== --}}
        @elseif ($step === 2)
            <p class="text-center text-muted small">
                Enviamos um código de 4 dígitos para o e-mail informado.
                Digite-o abaixo para concluir a alteração de senha.
            </p>

            <form action="{{ route('selfpassword.confirm') }}" method="POST">
                @csrf
                <div class="mb-3">
                    <input type="text" name="code" class="form-control code-input" inputmode="numeric"
                           maxlength="4" pattern="\d{4}" placeholder="0000" required autofocus>
                </div>
                <button type="submit" class="btn btn-success w-100 mb-2">OK</button>
            </form>

            <form action="{{ route('selfpassword.cancel') }}" method="POST" class="text-center">
                @csrf
                <button type="submit" class="btn btn-link small text-muted">Cancelar e começar novamente</button>
            </form>

        {{-- ==================== ETAPA 3: sucesso ==================== --}}
        @else
            <div class="alert alert-success text-center mb-3">
                ✅ Sua senha foi alterada com sucesso!
            </div>
            <a href="{{ route('login') }}" class="btn btn-success w-100">Ir para o Login</a>
        @endif
    </div>

    {{-- Pop-up de aviso legal, mostrado ao marcar o checkbox --}}
    <div class="modal fade" id="modalAvisoLegal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">⚠️ Aviso Legal</h5>
                </div>
                <div class="modal-body">
                    <p>
                        Este código de verificação será enviado <strong>somente para o e-mail que
                        você informou acima</strong>.
                    </p>
                    <p>
                        Ao continuar, você declara que o e-mail e os dados informados são seus.
                        Informar dados de terceiros para obter acesso à conta de outra pessoa
                        configura <strong>fraude</strong> e pode ser enquadrado nos crimes
                        previstos no Código Penal Brasileiro (arts. 171 e 313-A), além de
                        violação à <strong>Lei Geral de Proteção de Dados (Lei nº 13.709/2018 -
                        LGPD)</strong>, sujeitando o responsável a sanções civis, administrativas
                        e criminais.
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-success" data-bs-dismiss="modal">Entendi</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @include('partials.session-timer')
    <script>
        const termsCheckbox = document.getElementById('terms');
        const btnEnviar = document.getElementById('btnEnviar');

        if (termsCheckbox && btnEnviar) {
            const modalAvisoLegal = new bootstrap.Modal(document.getElementById('modalAvisoLegal'));

            termsCheckbox.addEventListener('change', function () {
                btnEnviar.disabled = !this.checked;

                if (this.checked) {
                    modalAvisoLegal.show();
                }
            });
        }

        // Mascara simples de CPF (so visual - o backend limpa e valida os digitos)
        const cpfInput = document.getElementById('cpf');
        if (cpfInput) {
            cpfInput.addEventListener('input', function () {
                let v = this.value.replace(/\D/g, '').slice(0, 11);
                if (v.length > 9) {
                    v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
                } else if (v.length > 6) {
                    v = v.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
                } else if (v.length > 3) {
                    v = v.replace(/(\d{3})(\d{1,3})/, '$1.$2');
                }
                this.value = v;
            });
        }
    </script>
</body>
</html>
