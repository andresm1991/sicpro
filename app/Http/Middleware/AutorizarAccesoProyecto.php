<?php

namespace App\Http\Middleware;

use App\Models\Proyecto;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Autoriza el acceso al proyecto indicado en la ruta.
 *
 * `can:view,proyecto` no sirve en rutas cuyo controlador no type-hintea el
 * modelo: el parámetro llega como id crudo, Gate no encuentra la policy y
 * deniega a todo el mundo salvo el bypass de Administrador. Acá resolvemos el
 * modelo y consultamos la policy con una instancia real.
 */
class AutorizarAccesoProyecto
{
    public function handle(Request $request, Closure $next)
    {
        $parametro = $request->route('proyecto');

        if ($parametro === null) {
            return $next($request);
        }

        $user = $request->user();
        $proyecto = $parametro instanceof Proyecto ? $parametro : Proyecto::find($parametro);

        if (! $proyecto) {
            // Un cliente no puede distinguir entre "no existe" y "no es tuyo".
            abort_if($user && $user->esCliente(), 403);

            return $next($request);
        }

        abort_unless($user && Gate::forUser($user)->allows('view', $proyecto), 403);

        return $next($request);
    }
}
