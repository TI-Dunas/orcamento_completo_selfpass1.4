<?php

namespace App\Http\Middleware;

use App\Models\SelfpasswordActiveSession;
use Closure;
use Illuminate\Http\Request;

/**
 * Registra (upsert) a sessao atual como "ativa" na pagina de
 * autoatendimento de senha, para o painel administrativo (auditSelfpass)
 * poder mostrar quantas sessoes estao abertas agora. Tambem aproveita
 * para limpar registros antigos (evita a tabela crescer indefinidamente).
 */
class TrackSelfPasswordSession
{
    public function handle(Request $request, Closure $next)
    {
        $sessionId = $request->session()->getId();

        SelfpasswordActiveSession::updateOrCreate(
            ['session_id' => $sessionId],
            ['last_seen_at' => now()]
        );

        // Limpeza leve: remove registros com mais de 1 dia, para a tabela
        // nao crescer sem controle (nao precisa ser exato, e so para
        // contagem de sessoes "ativas agora").
        if (random_int(1, 20) === 1) {
            SelfpasswordActiveSession::where('last_seen_at', '<', now()->subDay())->delete();
        }

        return $next($request);
    }
}
