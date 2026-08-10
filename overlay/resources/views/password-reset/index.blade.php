@extends('layouts.app')

@section('title', 'Redefinir Senha')

@section('content')
    <h1 class="h3 mb-4">Redefinir Senha de Usuário (AD)</h1>

    @if (session('ldap_error'))
        <div class="alert alert-danger">{{ session('ldap_error') }}</div>
    @endif

    <div class="row">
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
                    <div class="alert {{ $foundUser['disabled'] ? 'alert-warning' : 'alert-success' }} mb-0">
                        <strong>{{ $foundUser['full_name'] ?? $foundUser['name'] ?? $foundUser['username'] }}</strong>
                        ({{ $foundUser['username'] }})<br>
                        <strong>E-mail:</strong> {{ $foundUser['email'] ?? 'não cadastrado' }}<br>
                        <strong>Status:</strong> {{ $foundUser['disabled'] ? 'Conta desabilitada' : 'Conta ativa' }}
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="bg-white p-4 rounded shadow-sm h-100">
                <h2 class="h5 mb-3">Redefinir Senha</h2>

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
    </div>
@endsection
