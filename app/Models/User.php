<?php

namespace App\Models;

use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasRoles, HasApiTokens, HasFactory, Notifiable;

    /** Perfil de cliente externo: acceso de sólo lectura y acotado a proyectos. */
    public const ROL_CLIENTE = 'Cliente';

    protected $connection = 'mysql';
    protected $table = 'usuarios';
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nombre',
        'usuario',
        'correo',
        'clave',
        'activo',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'clave',
    ];

    // Relación: Un usuario tiene muchas solicitudes
    public function solicitudes()
    {
        return $this->hasMany(Solicitud::class, 'usuario_id');
    }

    public function tareas()
    {
        return $this->belongsToMany(Tarea::class, 'usuario_tareas', 'usuario_id', 'tarea_id');
    }

    public function usuario_tareas()
    {
        return $this->hasMany(UsuarioTarea::class, 'usuario_id');
    }

    /**
     * Proyectos habilitados para el usuario.
     * El pivote equivale a "sin filas = sin acceso" cuando el perfil es Cliente.
     */
    public function proyectos()
    {
        return $this->belongsToMany(Proyecto::class, 'usuario_proyectos', 'usuario_id', 'proyecto_id')
            ->withPivot('subproyecto')
            ->withTimestamps();
    }

    public function esCliente(): bool
    {
        return $this->hasRole(self::ROL_CLIENTE);
    }

    /**
     * IDs de los proyectos asignados, sin repetir: el pivote puede tener
     * varias filas para el mismo proyecto (una por subproyecto).
     *
     * @return array<int, int>
     */
    public function proyectosPermitidos(): array
    {
        return $this->proyectos()->distinct()->pluck('proyectos.id')->all();
    }

    /**
     * Subproyectos asignados dentro del proyecto. Lista vacía = proyecto completo.
     *
     * @return array<int, string>
     */
    public function subproyectosPermitidos(int $proyectoId): array
    {
        return $this->proyectos()
            ->where('proyectos.id', $proyectoId)
            ->where('usuario_proyectos.subproyecto', '!=', '')
            ->pluck('usuario_proyectos.subproyecto')
            ->all();
    }

    public function tieneAccesoProyectoCompleto(int $proyectoId): bool
    {
        return $this->proyectos()
            ->where('proyectos.id', $proyectoId)
            ->where('usuario_proyectos.subproyecto', '')
            ->exists();
    }

    /**
     * Autorización de acceso a un proyecto: cualquier perfil interno pasa,
     * el cliente sólo si el proyecto está en su pivote.
     */
    public function puedeVerProyecto(Proyecto $proyecto): bool
    {
        return $this->puedeVerProyectoId($proyecto->id);
    }

    /**
     * Igual que puedeVerProyecto() pero por id, para documentos que llegan
     * con un proyecto_id y no con el modelo cargado.
     */
    public function puedeVerProyectoId(?int $proyectoId): bool
    {
        if (! $this->esCliente()) {
            return true;
        }

        if (! $proyectoId) {
            return false;
        }

        return $this->proyectos()->where('proyectos.id', $proyectoId)->exists();
    }

    public function notifications()
    {
        return $this->hasMany(PushNotificationUser::class, 'user_id');
    }

    public function unreadNotifications()
    {
        return $this->notifications()->where('leido', true)->where('tipo', 'operativo')->orderBy('created_at', 'desc');
    }

    public function isNewNotifications()
    {
        return $this->notifications()->where('is_new', true)->where('tipo', 'operativo')->orderBy('created_at', 'desc');
    }

    public function unreadNotificationsAdmin()
    {
        return $this->notifications()->where('leido', true)->where('tipo', 'administrativo')->orderBy('created_at', 'desc');
    }

    public function isNewNotificationsAdmin()
    {
        return $this->notifications()->where('is_new', true)->where('tipo', 'administrativo')->orderBy('created_at', 'desc');
    }

    public function getAuthPassword()
    {
        return $this->clave;
    }


    public static function getUsusarios()
    {
        $user_id = auth()->user()->id;
        if (!auth()->user()->can('sistema.usuarios.ver')) {
            $users = User::where('activo', true)
                ->where('id', $user_id)->get();
        } else {
            $users = User::where('activo', true)->orderBy('nombre', 'asc')->get();
        }

        return $users;
    }
}
