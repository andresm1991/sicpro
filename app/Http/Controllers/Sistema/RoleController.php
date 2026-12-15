<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Services\LogService;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    /**
     * Display a listing of roles with permission and user counts.
     */
    public function index()
    {
        $roles = Role::withCount('permissions')
            ->withCount('users')
            ->orderBy('name', 'asc')
            ->get();

        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Sistema', 'url' => route('sistema.index')],
            ['name' => 'Roles y Permisos', 'url' => ''],
        ];

        return view('sistema.roles.index', compact('roles', 'breadcrumbs'));
    }

    /**
     * Show the form for editing role permissions.
     *
     * Construye el arbol completo de permisos a partir de parent_id
     * (recursivo; el catalogo actual tiene 3 niveles) para que el
     * formulario envuelva todo el catalogo y guardar no pierda hojas.
     */
    public function edit(Role $role)
    {
        // Arbol completo: agrupa por parent_id y baja recursivamente.
        $permissions = Permission::orderBy('name', 'asc')->get();

        $byParent = [];
        foreach ($permissions as $permission) {
            $byParent[$permission->parent_id ?? 0][] = $permission;
        }

        $buildChildren = function ($parentId) use (&$buildChildren, $byParent) {
            $nodes = [];
            foreach ($byParent[$parentId] ?? [] as $permission) {
                $nodes[] = [
                    'permission' => $permission,
                    'children' => $buildChildren($permission->id),
                ];
            }

            return $nodes;
        };

        $modulePermissions = [];
        foreach ($byParent[0] ?? [] as $root) {
            $modulePermissions[] = [
                'parent' => $root,
                'children' => $buildChildren($root->id),
            ];
        }

        $rolePermissions = $role->permissions->pluck('id')->toArray();

        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Sistema', 'url' => route('sistema.index')],
            ['name' => 'Roles y Permisos', 'url' => route('sistema.roles.index')],
            ['name' => 'Editar ' . $role->name, 'url' => ''],
        ];

        return view('sistema.roles.edit', compact('role', 'modulePermissions', 'rolePermissions', 'breadcrumbs'));
    }

    /**
     * Update role permissions.
     */
    public function update(Request $request, Role $role)
    {
        $permissionIds = $request->input('permissions', []);

        // Cast to integers — Spatie accepts numeric IDs, but string IDs from
        // form checkboxes can trigger findByName instead of findById in some versions.
        $permissionIds = array_map('intval', $permissionIds);

        $permisosAntes = $role->permissions()->pluck('name')->toArray();
        sort($permisosAntes);

        $role->syncPermissions($permissionIds);

        // Force-clear the permission cache so role changes take effect immediately
        // for all users, not just the admin making the change.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permisosDespues = $role->permissions()->pluck('name')->toArray();
        sort($permisosDespues);

        LogService::auditar(
            'actualizar',
            'rol',
            $role->id,
            'Se actualizaron los permisos del rol ' . $role->name . '.',
            ['permisos' => $permisosAntes],
            ['permisos' => $permisosDespues]
        );

        return redirect()->route('sistema.roles.edit', $role)
            ->with('success', 'Permisos actualizados con éxito.');
    }
}
