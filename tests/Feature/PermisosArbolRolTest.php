<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Spec: odd/tasks/permisos-arbol-rol.md, S1.
 *
 * La pantalla sistema.roles.edit debe renderizar el arbol completo de
 * permisos (3 niveles) y guardar sin perder hojas de nivel 2.
 */
class PermisosArbolRolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\PermissionTableSeeder::class);
        $this->seed(\Database\Seeders\RoleTableSeeder::class);
    }

    private function makeUser(string $usuario): User
    {
        return User::factory()->create(['usuario' => $usuario, 'correo' => $usuario.'@test.local']);
    }

    private function makeAdmin(string $usuario): User
    {
        $user = $this->makeUser($usuario);
        $user->assignRole('Administrador');

        return $user;
    }

    /**
     * Devuelve los tags <input ... name="permissions[]" ...> del HTML.
     *
     * @return string[]
     */
    private function permissionInputTags(string $html): array
    {
        preg_match_all('/<input[^>]*name="permissions\[\]"[^>]*>/', $html, $matches);

        return $matches[0];
    }

    private function inputValue(string $tag): ?int
    {
        if (preg_match('/value="(\d+)"/', $tag, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /** @test */
    public function edit_renders_level2_leaves_with_state_and_full_catalog_count()
    {
        $admin = $this->makeAdmin('arbol_admin_render');
        $gerencial = Role::findByName('Gerencial');

        // Gerencial segun seeders: tiene hojas y NO tiene sistema.roles.ver.
        $this->assertTrue($gerencial->hasPermissionTo('sistema.usuarios.ver'));
        $this->assertTrue($gerencial->hasPermissionTo('adquisiciones.editar'));
        $this->assertFalse($gerencial->hasPermissionTo('sistema.roles.ver'));

        $response = $this->actingAs($admin)->get(route('sistema.roles.edit', $gerencial));
        $response->assertOk();

        $html = $response->getContent();
        $tags = $this->permissionInputTags($html);

        // Cada permiso del catalogo se renderiza exactamente una vez.
        $ids = array_map(fn ($tag) => $this->inputValue($tag), $tags);
        $this->assertCount(Permission::count(), $tags);
        $this->assertSame(Permission::count(), count(array_unique($ids)));
        $this->assertEqualsCanonicalizing(Permission::pluck('id')->toArray(), $ids);

        // Las hojas de nivel 2 aparecen con su nombre.
        $response->assertSee('sistema.usuarios.ver');
        $response->assertSee('adquisiciones.editar');

        // Estado actual: hoja otorgada va marcada, permiso ausente no.
        $byId = [];
        foreach ($tags as $tag) {
            $byId[$this->inputValue($tag)] = $tag;
        }

        $hoja = Permission::where('name', 'sistema.usuarios.ver')->firstOrFail();
        $this->assertArrayHasKey($hoja->id, $byId);
        $this->assertStringContainsString('checked', $byId[$hoja->id]);

        $ausente = Permission::where('name', 'sistema.roles.ver')->firstOrFail();
        $this->assertArrayHasKey($ausente->id, $byId);
        $this->assertStringNotContainsString('checked', $byId[$ausente->id]);
    }

    /** @test */
    public function round_trip_from_rendered_form_keeps_role_permissions()
    {
        $admin = $this->makeAdmin('arbol_admin_roundtrip');
        $gerencial = Role::findByName('Gerencial');
        $this->assertTrue($gerencial->hasPermissionTo('sistema.usuarios.ver'));

        $before = $gerencial->permissions()->pluck('name')->sort()->values()->all();

        $html = $this->actingAs($admin)
            ->get(route('sistema.roles.edit', $gerencial))
            ->assertOk()
            ->getContent();

        $checkedIds = [];
        foreach ($this->permissionInputTags($html) as $tag) {
            if (str_contains($tag, 'checked')) {
                $checkedIds[] = $this->inputValue($tag);
            }
        }

        $this->actingAs($admin)
            ->put(route('sistema.roles.update', $gerencial), ['permissions' => $checkedIds])
            ->assertRedirect(route('sistema.roles.edit', $gerencial));

        $after = $gerencial->fresh()->permissions()->pluck('name')->sort()->values()->all();
        $this->assertSame($before, $after);
        $this->assertContains('sistema.usuarios.ver', $after);
        $this->assertContains('adquisiciones.editar', $after);
    }

    /** @test */
    public function gerencial_without_leaf_is_forbidden_and_regains_access_via_form()
    {
        $gerencial = Role::findByName('Gerencial');
        $gerencial->revokePermissionTo('sistema.usuarios.ver');
        $this->assertFalse($gerencial->fresh()->hasPermissionTo('sistema.usuarios.ver'));
        $this->assertTrue($gerencial->fresh()->hasPermissionTo('sistema.ver'));

        $gerencialUser = $this->makeUser('gerencial_sin_hoja');
        $gerencialUser->assignRole('Gerencial');

        $this->actingAs($gerencialUser)->get(route('sistema.users.index'))->assertForbidden();

        // Otorgar la hoja desde el formulario de roles.
        $admin = $this->makeAdmin('arbol_admin_grant');
        $editHtml = $this->actingAs($admin)
            ->get(route('sistema.roles.edit', $gerencial))
            ->assertOk()
            ->getContent();

        $checkedIds = [];
        foreach ($this->permissionInputTags($editHtml) as $tag) {
            if (str_contains($tag, 'checked')) {
                $checkedIds[] = $this->inputValue($tag);
            }
        }
        $hojaId = Permission::where('name', 'sistema.usuarios.ver')->firstOrFail()->id;
        $this->assertNotContains($hojaId, $checkedIds);
        $checkedIds[] = $hojaId;

        $this->actingAs($admin)
            ->put(route('sistema.roles.update', $gerencial), ['permissions' => $checkedIds])
            ->assertRedirect(route('sistema.roles.edit', $gerencial));

        $this->assertTrue($gerencial->fresh()->hasPermissionTo('sistema.usuarios.ver'));
        $this->actingAs($gerencialUser->fresh())->get(route('sistema.users.index'))->assertOk();
    }
}
