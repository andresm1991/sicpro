<?php

namespace Tests\Feature;

use App\Models\CatalogoDato;
use App\Models\Cronograma;
use App\Models\Proyecto;
use App\Models\RubroCronograma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cronograma Valorado, lectura para el perfil Cliente: al hacer clic en una
 * celda pintada ve los días de esa semana en un popover de sólo lectura y no
 * aparecen los controles de edición.
 */
class CronogramaClienteLecturaTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\PermissionTableSeeder::class);
        $this->seed(\Database\Seeders\RoleTableSeeder::class);
    }

    private function tag(string $base): string
    {
        return substr($base.'_'.(++self::$seq).'_'.uniqid(), 0, 40);
    }

    private function catalogo(string $slug): CatalogoDato
    {
        return CatalogoDato::create([
            'descripcion' => $slug,
            'detalle' => '',
            'slug' => $slug,
            'padre_id' => null,
            'activo' => true,
        ]);
    }

    private function proyecto(string $nombre, CatalogoDato $catalogo): Proyecto
    {
        $id = DB::table('proyectos')->insertGetId([
            'catalogo_proyecto_id' => $catalogo->id,
            'nombre_proyecto' => $nombre,
            'nombre_propietario' => 'Propietario de prueba',
            'telefono' => '0991000000',
            'correo' => 'proyecto@example.test',
            'tipo_proyecto_id' => $catalogo->id,
            'estado_id' => $catalogo->id,
            'portada' => '',
            'fecha_inicio' => '2025-01-06',
            'fecha_finalizacion' => '2025-03-31',
        ]);

        return Proyecto::findOrFail($id);
    }

    private function usuarioConRol(string $rol): User
    {
        $tag = $this->tag(strtolower($rol).'_crono');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole(Role::findByName($rol));

        return $user;
    }

    private function cliente(Proyecto $asignado): User
    {
        $cliente = $this->usuarioConRol('Cliente');
        $cliente->proyectos()->attach($asignado->id, ['subproyecto' => '']);

        return $cliente->fresh();
    }

    private function cronogramaConDias(Proyecto $proyecto, array $observaciones = []): RubroCronograma
    {
        $rubro = RubroCronograma::create(['descripcion' => 'Rubro Cliente Lectura', 'activo' => true]);

        foreach (['lunes', 'martes'] as $dia) {
            Cronograma::create([
                'proyecto_id' => $proyecto->id,
                'rubro_cronograma_id' => $rubro->id,
                'semana' => 1,
                'dia' => $dia,
                'observacion' => $observaciones[$dia] ?? null,
            ]);
        }

        return $rubro;
    }

    public function test_cliente_ve_los_dias_al_hacer_clic_en_una_celda_en_solo_lectura(): void
    {
        $catalogo = $this->catalogo('crono.cliente.lectura');
        $proyecto = $this->proyecto('Proyecto Crono Lectura', $catalogo);
        $this->cronogramaConDias($proyecto);
        $cliente = $this->cliente($proyecto);

        $response = $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.index', ['proyecto' => $proyecto->id]));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('Rubro Cliente Lectura', $html);
        $this->assertStringContainsString('data-toggle="popover"', $html);
        $this->assertStringContainsString('data-trigger="focus"', $html);
        $this->assertStringContainsString('title="Semana 1"', $html);
        $this->assertStringContainsString('data-content="lunes, martes"', $html);
        $this->assertStringContainsString('tabindex="0"', $html);
        $this->assertStringNotContainsString('editar-rubro', $html);
        $this->assertStringNotContainsString('editar-actividad', $html);
        $this->assertStringNotContainsString('modalRubroCronograma', $html);
    }

    public function test_cliente_ve_las_observaciones_de_cada_dia_en_el_popover(): void
    {
        $catalogo = $this->catalogo('crono.cliente.obs');
        $proyecto = $this->proyecto('Proyecto Crono Observaciones', $catalogo);
        $this->cronogramaConDias($proyecto, ['lunes' => 'Pintura de <b>cielo</b> raso']);
        $cliente = $this->cliente($proyecto);

        $response = $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.index', ['proyecto' => $proyecto->id]));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('data-content="lunes: Pintura de &lt;b&gt;cielo&lt;/b&gt; raso<br>martes"', $html);
        $this->assertStringNotContainsString('<b>cielo</b>', $html);
    }

    public function test_cliente_abre_la_pagina_de_la_semana_en_solo_lectura(): void
    {
        $catalogo = $this->catalogo('crono.cliente.semana');
        $proyecto = $this->proyecto('Proyecto Crono Semana', $catalogo);
        $this->cronogramaConDias($proyecto, ['lunes' => 'Pintura de cielo raso']);
        $cliente = $this->cliente($proyecto);
        $ajeno = $this->proyecto('Proyecto Crono Semana Ajeno', $catalogo);

        // La cabecera de la semana es un enlace también para el Cliente.
        $index = $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.index', ['proyecto' => $proyecto->id]));
        $index->assertOk();
        $index->assertSee(route('proyecto.cronograma.actividades.semana', ['proyecto' => $proyecto->id, 'semana' => 1]), false);

        // La página de la semana muestra todas las actividades y observaciones, sin formulario.
        $semana = $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.actividades.semana', ['proyecto' => $proyecto->id, 'semana' => 1]));
        $semana->assertOk();
        $semana->assertSee('Rubro Cliente Lectura');
        $semana->assertSee('Pintura de cielo raso');
        $semana->assertSee('Lunes');
        $semana->assertSee('Generar PDF');
        $semana->assertDontSee(route('proyecto.cronograma.update.actividades.semana', ['proyecto' => $proyecto->id, 'semana' => 1]), false);
        $semana->assertDontSee('name="_method"', false);
        $semana->assertDontSee('name="dias[', false);

        // Proyecto ajeno sigue en 403 y la escritura sigue bloqueada.
        $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.actividades.semana', ['proyecto' => $ajeno->id, 'semana' => 1]))
            ->assertForbidden();

        $this->actingAs($cliente)
            ->put(route('proyecto.cronograma.update.actividades.semana', ['proyecto' => $proyecto->id, 'semana' => 1]), [])
            ->assertForbidden();
    }

    public function test_gerencial_conserva_el_formulario_en_la_pagina_de_la_semana(): void
    {
        $catalogo = $this->catalogo('crono.gerencial.semana');
        $proyecto = $this->proyecto('Proyecto Crono Semana Gerencial', $catalogo);
        $this->cronogramaConDias($proyecto, ['lunes' => 'Observacion gerencial']);
        $gerencial = $this->usuarioConRol('Gerencial');

        $semana = $this->actingAs($gerencial)
            ->get(route('proyecto.cronograma.actividades.semana', ['proyecto' => $proyecto->id, 'semana' => 1]));

        $semana->assertOk();
        $semana->assertSee('Observacion gerencial');
        $semana->assertSee(route('proyecto.cronograma.update.actividades.semana', ['proyecto' => $proyecto->id, 'semana' => 1]), false);
        $semana->assertSee('name="dias[', false);
    }

    public function test_gerencial_conserva_el_clic_de_edicion_sin_popover_de_lectura(): void
    {
        $catalogo = $this->catalogo('crono.gerencial.lectura');
        $proyecto = $this->proyecto('Proyecto Crono Gerencial', $catalogo);
        $this->cronogramaConDias($proyecto);
        $gerencial = $this->usuarioConRol('Gerencial');

        $response = $this->actingAs($gerencial)
            ->get(route('proyecto.cronograma.index', ['proyecto' => $proyecto->id]));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('editar-rubro', $html);
        $this->assertStringContainsString('modalRubroCronograma', $html);
        $this->assertStringNotContainsString('title="Semana 1"', $html);
    }
}
