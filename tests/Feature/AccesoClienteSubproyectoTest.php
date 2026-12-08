<?php

namespace Tests\Feature;

use App\Models\Adquisicion;
use App\Models\CatalogoDato;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regresión S1/S6/S7: cliente con UN solo subproyecto asignado.
 *
 * El desplegable de subproyectos se llena recién al elegir el tipo de
 * adquisición, así que el cliente posteaba el reporte sin `subproyecto` y
 * recibía 403 aunque sólo tuviera un subproyecto posible. El fix
 * (`ReporteAdquisicionesCliente::normalizar`) completa ese único subproyecto
 * y el reporte sigue filtrando por él (sin ampliar el alcance).
 *
 * Estos tests pinean el fix a través de los endpoints públicos y su alcance:
 * un subproyecto se normaliza, varios exigen elegir, proyecto completo no
 * filtra, proyecto ajeno sigue en 403 y el rol interno no se acota.
 */
class AccesoClienteSubproyectoTest extends TestCase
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
        $tag = $this->tag(strtolower($rol).'_sub');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole(Role::findByName($rol));

        return $user;
    }

    private function clienteConSubproyectos(Proyecto $asignado, array $subproyectos): User
    {
        $cliente = $this->usuarioConRol('Cliente');
        foreach ($subproyectos as $subproyecto) {
            $cliente->proyectos()->attach($asignado->id, ['subproyecto' => $subproyecto]);
        }

        return $cliente->fresh();
    }

    private function adquisicion(Proyecto $proyecto, CatalogoDato $etapa, CatalogoDato $tipo, string $subproyecto, User $autor): Adquisicion
    {
        return Adquisicion::create([
            'fecha' => '2025-01-06',
            'numero' => 'SUB-'.$this->tag('n'),
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $tipo->id,
            'usuario_id' => $autor->id,
            'estado' => 'Completado',
            'tipo_adquisicion' => 'operativo',
            'subproyecto' => $subproyecto,
        ]);
    }

    private function payloadReporte(Proyecto $proyecto, CatalogoDato $tipo): array
    {
        return [
            'tipo_reporte' => 'operativo',
            'proyecto' => $proyecto->id,
            'tipo' => $tipo->id,
        ];
    }

    /** @return list<string|null> */
    private function subproyectosDelResultado(array $result): array
    {
        return collect($result)
            ->map(fn ($fila) => $fila['adquisicion']['subproyecto'] ?? null)
            ->all();
    }

    // ============================================================
    // 1. Un solo subproyecto: se normaliza y el reporte se acota a él.
    // ============================================================

    public function test_cliente_un_solo_subproyecto_se_normaliza_y_acota_el_reporte(): void
    {
        $catalogo = $this->catalogo('acceso.sub.unico');
        $etapa = $this->catalogo('acceso.sub.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Sub Unico', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($proyecto, ['X']);

        $this->adquisicion($proyecto, $etapa, $tipo, 'X', $autor);
        $this->adquisicion($proyecto, $etapa, $tipo, 'Y', $autor);

        // Sin `subproyecto`: el desplegable aún no lo conoce, el fix lo completa.
        $response = $this->actingAs($cliente)
            ->post('/reportes/visulizar-reporte-adquisiciones', $this->payloadReporte($proyecto, $tipo));

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $subproyectos = $this->subproyectosDelResultado($response->json('result'));

        $this->assertNotEmpty($subproyectos, 'El reporte debería traer al menos la fila de X.');
        $this->assertTrue(
            collect($subproyectos)->every(fn ($sub) => $sub === 'X'),
            'Todas las filas deben pertenecer al subproyecto asignado X.'
        );
        $this->assertNotContains('Y', $subproyectos, 'La fila del subproyecto Y no debe aparecer.');
    }

    // ============================================================
    // 2. Varios subproyectos sin elegir: 403 que pide el subproyecto.
    // ============================================================

    public function test_cliente_multi_subproyecto_sin_elegir_recibe_403_con_mensaje(): void
    {
        $catalogo = $this->catalogo('acceso.sub.multi');
        $etapa = $this->catalogo('acceso.sub.multi.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Sub Multi', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($proyecto, ['X', 'Y']);

        $this->adquisicion($proyecto, $etapa, $tipo, 'X', $autor);
        $this->adquisicion($proyecto, $etapa, $tipo, 'Y', $autor);

        $response = $this->actingAs($cliente)
            ->post('/reportes/visulizar-reporte-adquisiciones', $this->payloadReporte($proyecto, $tipo));

        $response->assertForbidden();
        $response->assertJsonPath('success', false);
        $this->assertStringContainsString(
            'subproyecto',
            (string) $response->json('mensaje'),
            'El mensaje debe pedirle que elija el subproyecto.'
        );
    }

    // ============================================================
    // 3. Proyecto completo: sin subproyecto ve ambos.
    // ============================================================

    public function test_cliente_proyecto_completo_ve_todos_los_subproyectos(): void
    {
        $catalogo = $this->catalogo('acceso.sub.completo');
        $etapa = $this->catalogo('acceso.sub.completo.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Sub Completo', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($proyecto, ['']);

        $this->adquisicion($proyecto, $etapa, $tipo, 'X', $autor);
        $this->adquisicion($proyecto, $etapa, $tipo, 'Y', $autor);

        $response = $this->actingAs($cliente)
            ->post('/reportes/visulizar-reporte-adquisiciones', $this->payloadReporte($proyecto, $tipo));

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $subproyectos = $this->subproyectosDelResultado($response->json('result'));

        $this->assertContains('X', $subproyectos);
        $this->assertContains('Y', $subproyectos);
    }

    // ============================================================
    // 4. Proyecto ajeno: sigue en 403 (guardia de la regresión anterior).
    // ============================================================

    public function test_cliente_proyecto_ajeno_sigue_en_403(): void
    {
        $catalogo = $this->catalogo('acceso.sub.ajeno');
        $etapa = $this->catalogo('acceso.sub.ajeno.etapa');
        $tipo = $this->catalogo('servicios');
        $asignado = $this->proyecto('Proyecto Sub Propio', $catalogo);
        $ajeno = $this->proyecto('Proyecto Sub Ajeno', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($asignado, ['X']);

        $this->adquisicion($ajeno, $etapa, $tipo, 'X', $autor);

        $response = $this->actingAs($cliente)
            ->post('/reportes/visulizar-reporte-adquisiciones', $this->payloadReporte($ajeno, $tipo));

        $response->assertForbidden();
        $response->assertJsonPath('success', false);
        $this->assertStringContainsString(
            'proyectos',
            (string) $response->json('mensaje'),
            'El mensaje debe pedirle uno de sus proyectos asignados.'
        );
    }

    // ============================================================
    // 5. Rol interno: el mismo payload sin subproyecto no se acota.
    // ============================================================

    public function test_gerencial_sin_subproyecto_no_se_acota(): void
    {
        $catalogo = $this->catalogo('acceso.sub.gerencial');
        $etapa = $this->catalogo('acceso.sub.gerencial.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Sub Gerencial', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');

        $this->adquisicion($proyecto, $etapa, $tipo, 'X', $gerencial);
        $this->adquisicion($proyecto, $etapa, $tipo, 'Y', $gerencial);

        $response = $this->actingAs($gerencial)
            ->post('/reportes/visulizar-reporte-adquisiciones', $this->payloadReporte($proyecto, $tipo));

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $subproyectos = $this->subproyectosDelResultado($response->json('result'));

        $this->assertContains('X', $subproyectos);
        $this->assertContains('Y', $subproyectos);
    }

    // ============================================================
    // 6. El otro call site: el PDF también normaliza el único subproyecto.
    // ============================================================

    public function test_cliente_un_solo_subproyecto_descarga_pdf_sin_elegir(): void
    {
        $catalogo = $this->catalogo('acceso.sub.pdf');
        $etapa = $this->catalogo('acceso.sub.pdf.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Sub Pdf', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($proyecto, ['X']);

        $this->adquisicion($proyecto, $etapa, $tipo, 'X', $autor);

        $response = $this->actingAs($cliente)
            ->post(route('pdf.reporte.adquisiciones', 'pdf'), $this->payloadReporte($proyecto, $tipo));

        $this->assertNotSame(403, $response->getStatusCode());
        $response->assertOk();
        $this->assertStringContainsString(
            'application/pdf',
            (string) $response->headers->get('Content-Type')
        );
    }
}
