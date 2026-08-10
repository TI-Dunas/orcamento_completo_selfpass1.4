@extends('layouts.app')

@section('title', 'Auditoria - Self Password')

@section('content')
    <h1 class="h3 mb-4">auditSelfpass - Histórico de Redefinições de Senha</h1>

    <div class="alert alert-info">
        Aqui ficam registradas todas as vezes em que um colaborador usou a tela de
        autoatendimento (<code>/selfpassword</code>) para redefinir a própria senha do AD
        <strong>com sucesso</strong>. Tentativas que falharam (CPF incorreto, código errado
        etc.) não geram registro aqui.
    </div>

    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card bg-white shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6 text-muted mb-1">Sessões Ativas Agora (selfpassword)</h2>
                    <p class="display-6 fw-bold text-success mb-0">{{ $activeSelfPasswordSessions }}</p>
                    <p class="text-muted small mb-0">Últimos 4 minutos</p>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white p-3 rounded shadow-sm mb-4">
        <form action="{{ route('audit-selfpass.index') }}" method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Usuário</label>
                <input type="text" name="username" class="form-control form-control-sm" value="{{ $username }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">De</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="{{ $dateFrom }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Até</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="{{ $dateTo }}">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-dark btn-sm w-100">Filtrar</button>
            </div>
        </form>
    </div>

    <div class="bg-white p-3 rounded shadow-sm">
        @if ($audits->isEmpty())
            <p class="text-muted mb-0">Nenhuma redefinição de senha registrada ainda.</p>
        @else
            <table class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>Usuário</th>
                        <th>CPF</th>
                        <th>E-mail</th>
                        <th>Data/Hora</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($audits as $audit)
                        <tr>
                            <td>{{ $audit->username }}</td>
                            <td>{{ $audit->cpf_formatado }}</td>
                            <td>{{ $audit->email }}</td>
                            <td>{{ $audit->used_at->format('d/m/Y H:i:s') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="mt-3">
                {{ $audits->links() }}
            </div>
        @endif
    </div>
@endsection
