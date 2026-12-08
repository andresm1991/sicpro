<?php

namespace App\Policies;

use App\Models\Proyecto;
use App\Models\User;

class ProyectoPolicy
{
    /**
     * Acceso de lectura a un proyecto.
     *
     * Los perfiles internos pasan: el control de lo que ven es por permiso.
     * El perfil Cliente sólo pasa si el proyecto está en su pivote
     * usuario_proyectos; si no tiene ninguna fila, no ve ningún proyecto.
     */
    public function view(User $user, Proyecto $proyecto): bool
    {
        return $user->puedeVerProyecto($proyecto);
    }
}
