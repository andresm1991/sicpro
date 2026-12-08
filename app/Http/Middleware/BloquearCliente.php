<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Niega el acceso al perfil Cliente en módulos y documentos internos.
 *
 * Deny-ONLY: aborta 403 únicamente cuando el usuario autenticado es Cliente;
 * cualquier otro perfil (incluido uno sin roles) pasa sin cambios.
 */
class BloquearCliente
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->esCliente()) {
            abort(403, 'El perfil Cliente no tiene acceso a este módulo.');
        }

        return $next($request);
    }
}
