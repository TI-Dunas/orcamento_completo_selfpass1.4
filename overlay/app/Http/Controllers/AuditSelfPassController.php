<?php

namespace App\Http\Controllers;

use App\Models\SelfPasswordAudit;
use App\Models\SelfpasswordActiveSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditSelfPassController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(optional(Auth::user())->is_admin, 403, 'Apenas administradores podem acessar esta página.');

        $username = $request->query('username', '');
        $dateFrom = $request->query('date_from', '');
        $dateTo = $request->query('date_to', '');

        $audits = SelfPasswordAudit::query()
            ->when($username !== '', fn ($query) => $query->where('username', 'like', "%{$username}%"))
            ->when($dateFrom !== '', fn ($query) => $query->whereDate('used_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($query) => $query->whereDate('used_at', '<=', $dateTo))
            ->orderBy('used_at', 'desc')
            ->paginate(25)
            ->withQueryString();

        // Mesma janela de 4 minutos usada como tempo de sessão na página
        // selfpassword - uma sessão "conta" como ativa agora se foi vista
        // nos últimos 4 minutos.
        $activeSelfPasswordSessions = SelfpasswordActiveSession::where('last_seen_at', '>=', now()->subMinutes(4))->count();

        return view('audit-selfpass.index', [
            'audits' => $audits,
            'username' => $username,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'activeSelfPasswordSessions' => $activeSelfPasswordSessions,
        ]);
    }
}
