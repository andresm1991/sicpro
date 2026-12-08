<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $roleNames = [
            'Administrador',
            'Gerencial',
            'Operativo',
            'Administrativo',
            'Marketing',
            'Sistema',
            'Cliente',
        ];

        foreach ($roleNames as $name) {
            Role::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web']
            );
        }

        // ============================================================
        // ADMINISTRADOR: No explicit permissions needed (Gate::before bypass)
        // ============================================================
        $admin = Role::findByName('Administrador');
        $admin->syncPermissions([]);

        // ============================================================
        // GERENCIAL: All modules EXCEPT reporteria.financiero.*
        // ============================================================
        $gerencial = Role::findByName('Gerencial');
        $gerencialPermissions = Permission::where(function ($q) {
            $q->where('name', 'like', 'gerencia%')
                ->orWhere('name', 'like', 'proyectos%')
                ->orWhere('name', 'like', 'solicitudes%')
                ->orWhere('name', 'like', 'administrativo%')
                ->orWhere('name', 'like', 'adquisiciones%')
                ->orWhere('name', 'like', 'caja%')
                ->orWhere('name', 'like', 'contratistas%')
                ->orWhere('name', 'like', 'mano_obra%')
                ->orWhere('name', 'like', 'prestamos%')
                ->orWhere('name', 'like', 'agenda%')
                ->orWhereIn('name', [
                    'reporteria.ver',
                    'reporteria.caja.ver',
                    'reporteria.adquisiciones.ver',
                    'reporteria.gasolina.ver',
                    'reporteria.solicitudes.ver',
                ])
                ->orWhere('name', 'like', 'marketing%')
                ->orWhere('name', 'like', 'proformas%')
                ->orWhere('name', 'like', 'clientes%')
                ->orWhere('name', 'like', 'jp_limpieza%')
                ->orWhere('name', 'like', 'sistema%');
        })->whereNotIn('name', [
            'reporteria.financiero.ver',
            // La gestión de roles y permisos solo se otorga de forma explícita,
            // nunca por el comodín 'sistema%'.
            'sistema.roles.ver',
            'sistema.roles.gestionar',
        ])->pluck('name')->toArray();
        $gerencial->syncPermissions($gerencialPermissions);

        // ============================================================
        // OPERATIVO: proyectos.* (menú del proyecto incluido), solicitudes, agenda
        // ============================================================
        $operativo = Role::findByName('Operativo');
        $operativo->syncPermissions([
            'proyectos.ver',
            'proyectos.informacion.ver',
            'proyectos.adquisiciones.ver',
            'proyectos.presupuesto.ver',
            'proyectos.cronograma.ver',
            'solicitudes.ver',
            'solicitudes.crear',
            'agenda.ver',
        ]);

        // ============================================================
        // ADMINISTRATIVO: adquisiciones.*, caja.*, proformas.*, clientes.*
        // Más reporteria.ver + reporteria.caja.ver: es dueño del módulo de
        // caja y usaba legítimamente el reporte de caja.
        // ============================================================
        $administrativo = Role::findByName('Administrativo');
        $administrativoPermissions = Permission::where(function ($q) {
            $q->where('name', 'like', 'adquisiciones%')
                ->orWhere('name', 'like', 'caja%')
                ->orWhere('name', 'like', 'contratistas%')
                ->orWhere('name', 'like', 'mano_obra%')
                ->orWhere('name', 'like', 'prestamos%')
                ->orWhere('name', 'like', 'administrativo%')
                ->orWhere('name', 'like', 'proformas%')
                ->orWhere('name', 'like', 'clientes%');
        })->pluck('name')->toArray();
        $administrativoPermissions[] = 'reporteria.ver';
        $administrativoPermissions[] = 'reporteria.caja.ver';
        $administrativo->syncPermissions(array_values(array_unique($administrativoPermissions)));

        // ============================================================
        // MARKETING: marketing.*
        // ============================================================
        $marketing = Role::findByName('Marketing');
        $marketing->syncPermissions(
            Permission::where('name', 'like', 'marketing%')->pluck('name')->toArray()
        );

        // ============================================================
        // SISTEMA: NO UI permissions (for API/automated processes only)
        // ============================================================
        $sistema = Role::findByName('Sistema');
        $sistema->syncPermissions([]);

        // ============================================================
        // CLIENTE: cliente externo de sólo lectura. Ve únicamente
        // Reportería (Adquisiciones) y el Cronograma Valorado, y sólo
        // sobre los proyectos/subproyectos asignados en usuario_proyectos.
        // ============================================================
        $cliente = Role::findByName('Cliente');
        $cliente->syncPermissions([
            'proyectos.ver',
            'proyectos.cronograma.ver',
            'reporteria.ver',
            'reporteria.adquisiciones.ver',
        ]);

        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
