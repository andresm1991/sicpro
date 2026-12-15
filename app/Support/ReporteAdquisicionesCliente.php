<?php

namespace App\Support;

use App\Models\Adquisicion;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Alcance del reporte de Adquisiciones para el perfil Cliente.
 *
 * Un cliente externo sólo puede pedir el reporte de los proyectos que tiene
 * asignados y, si el pivote lo limita a subproyectos, de esos subproyectos.
 * Los reportes global y comparativo agregan datos de otros proyectos, así que
 * quedan fuera de su alcance.
 */
class ReporteAdquisicionesCliente
{
    /**
     * Completa el subproyecto cuando no hay ambigüedad.
     *
     * El desplegable de subproyectos se llena recién al elegir el tipo de
     * adquisición, así que un cliente con un solo subproyecto asignado podía
     * generar el reporte y recibir un rechazo por no haberlo elegido. Acá se
     * resuelve antes de consultar: el reporte filtra por ese subproyecto igual,
     * no se amplía el alcance.
     */
    public static function normalizar(User $user, Request $request): void
    {
        if (! $user->esCliente() || $request->filled('subproyecto')) {
            return;
        }

        $proyecto = (int) $request->input('proyecto');

        if ($proyecto <= 0 || $user->tieneAccesoProyectoCompleto($proyecto)) {
            return;
        }

        $permitidos = $user->subproyectosPermitidos($proyecto);

        if (count($permitidos) === 1) {
            $request->merge(['subproyecto' => $permitidos[0]]);
        }
    }

    /**
     * Motivo por el que el pedido queda fuera del alcance del cliente, o null.
     * Los perfiles internos nunca tienen motivo: el reporte no los acota.
     */
    public static function motivoDeRechazo(User $user, Request $request): ?string
    {
        if (! $user->esCliente()) {
            return null;
        }

        if ($request->input('tipo_reporte') === 'comparativo') {
            return 'El reporte comparativo no está disponible para su perfil.';
        }

        $proyecto = (int) $request->input('proyecto');

        if ($proyecto <= 0 || ! in_array($proyecto, $user->proyectosPermitidos(), true)) {
            return 'Seleccione uno de los proyectos que tiene asignados.';
        }

        // Con una fila de proyecto completo el cliente no queda limitado por subproyecto.
        if ($user->tieneAccesoProyectoCompleto($proyecto)) {
            return null;
        }

        $subproyectos = $user->subproyectosPermitidos($proyecto);

        if ($subproyectos === []) {
            return 'Su usuario no tiene subproyectos asignados en este proyecto.';
        }

        if (! in_array($request->input('subproyecto'), $subproyectos, true)) {
            return 'Seleccione el subproyecto que tiene asignado en este proyecto.';
        }

        return null;
    }

    public static function permite(User $user, Request $request): bool
    {
        return self::motivoDeRechazo($user, $request) === null;
    }

    /**
     * La factura de una adquisicion queda dentro del alcance del cliente solo
     * si la adquisicion pertenece a su proyecto y, cuando el pivote lo limita,
     * a su subproyecto.
     */
    public static function permiteAdquisicion(User $user, Adquisicion $adquisicion): bool
    {
        return self::permite($user, new Request([
            'proyecto' => $adquisicion->proyecto_id,
            'subproyecto' => $adquisicion->subproyecto,
        ]));
    }
}
