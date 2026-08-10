<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bloqueia qualquer requisicao que nao seja GET/HEAD para usuarios do
 * perfil "Consulta" (is_viewer) - eles podem visualizar todas as telas,
 * mas nao podem cadastrar, editar, redefinir senha ou excluir nada.
 *
 * Aplicado no grupo de rotas autenticadas (veja routes/web.php), assim
 * cobre toda a area administrativa de uma vez, sem precisar alterar cada
 * controller individualmente.
 */
class RestrictViewerWrites
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        if ($user && $user->isReadOnly() && !$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            abort(403, 'Seu perfil (Consulta) tem acesso somente leitura - esta ação não é permitida.');
        }

        return $next($request);
    }
}
