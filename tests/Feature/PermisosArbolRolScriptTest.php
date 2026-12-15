<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * S3 de odd/tasks/permisos-arbol-rol.md: el script que le devuelve a Gerencial
 * los permisos hoja solo inserta, respeta los prefijos del seeder y es
 * idempotente.
 */
class PermisosArbolRolScriptTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIXES = [
        'adquisiciones.', 'caja.', 'contratistas.', 'mano_obra.',
        'prestamos.', 'jp_limpieza.', 'sistema.',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\PermissionTableSeeder::class);
        $this->seed(\Database\Seeders\RoleTableSeeder::class);
    }

    private function scriptBody(): string
    {
        return preg_replace('/--[^\n]*/', '', file_get_contents(base_path('database/scripts/2026_12_15_gerencial_permisos_nivel_2.sql')));
    }

    private function runScript(): void
    {
        $parts = array_map('trim', explode(';', $this->scriptBody()));
        foreach (array_filter($parts) as $stmt) {
            if (preg_match('/^SELECT\b/i', $stmt)) {
                DB::select($stmt);
            } else {
                DB::statement($stmt);
            }
        }
    }

    private function permissionMap(): array
    {
        $map = [];
        foreach (Role::pluck('id') as $roleId) {
            $map[(int) $roleId] = DB::table('role_has_permissions')->where('role_id', $roleId)
                ->pluck('permission_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        }

        return $map;
    }

    public function test_script_solo_inserta_y_respeta_prefijos_y_exclusiones(): void
    {
        $stripped = $this->scriptBody();

        $this->assertDoesNotMatchRegularExpression('/\b(DELETE|UPDATE|REPLACE|TRUNCATE|DROP|ALTER|CREATE)\b/i', $stripped);
        $this->assertSame(1, preg_match_all('/\bINSERT\b/i', $stripped));
        $this->assertStringContainsString("r.name = 'Gerencial'", $stripped);
        $this->assertStringContainsString("p.name NOT LIKE 'sistema.roles.%'", $stripped);
        $this->assertStringContainsString("p.name <> 'reporteria.financiero.ver'", $stripped);
        foreach (self::PREFIXES as $prefix) {
            $this->assertStringContainsString("p.name LIKE '{$prefix}%'", $stripped);
        }
    }

    public function test_script_otorga_las_hojas_a_gerencial_sin_tocar_otros_roles_y_es_idempotente(): void
    {
        $gerencial = Role::findByName('Gerencial');
        $prefixNames = Permission::where(function ($q) {
            foreach (self::PREFIXES as $prefix) {
                $q->orWhere('name', 'like', $prefix . '%');
            }
        })->pluck('name')->all();
        foreach (array_merge($prefixNames, ['reporteria.financiero.ver']) as $name) {
            if ($gerencial->permissions()->where('name', $name)->exists()) {
                $gerencial->revokePermissionTo($name);
            }
        }

        $before = $this->permissionMap();
        $gestorId = (int) $gerencial->id;

        $this->runScript();

        $after = $this->permissionMap();
        foreach ($after as $roleId => $ids) {
            if ($roleId !== $gestorId) {
                $this->assertSame($before[$roleId], $ids, "El rol {$roleId} no debe cambiar");
            }
            $this->assertSame([], array_values(array_diff($before[$roleId] ?? [], $ids)));
        }

        $nombres = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('role_has_permissions.role_id', $gestorId)
            ->pluck('permissions.name')->all();

        foreach (['sistema.usuarios.ver', 'sistema.usuarios.crear', 'adquisiciones.editar', 'caja.eliminar', 'jp_limpieza.adquisiciones.editar'] as $name) {
            $this->assertContains($name, $nombres);
        }
        foreach (['sistema.roles.ver', 'sistema.roles.gestionar', 'reporteria.financiero.ver'] as $name) {
            $this->assertNotContains($name, $nombres);
        }

        $this->runScript();
        $this->assertSame($after, $this->permissionMap());
    }
}
