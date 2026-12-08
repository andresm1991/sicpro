<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * El perfil Cliente es de sólo lectura: puede ver el proyecto, su cronograma
 * valorado y el reporte de adquisiciones, pero no puede crear ni modificar nada.
 */
class BloquearEscrituraCliente
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && $user->esCliente() && ! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            abort(403, 'El perfil Cliente es de sólo lectura.');
        }

        return $next($request);
    }
}
