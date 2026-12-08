<?php

namespace Tests\Feature;

use App\Models\Adquisicion;
use App\Models\Articulo;
use App\Models\CatalogoDato;
use App\Models\Contratista;
use App\Models\ManoObra;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * S10 — el Cliente abre los PDFs de documentos de SU proyecto/subproyecto,
 * ve el flag `data-es-cliente` en el reporte y no recibe la campanita.
 *
 * Todo HTTP-only. Deny-ONLY: cada prueba también demuestra que el rol
 * interno conserva su acceso con un non-403.
 */
class AccesoClientePdfTest extends TestCase
{
    use RefreshDatabase;

    /** Las escrituras de JP también tienen que revertirse entre tests. */
    protected $connectionsToTransact = ['mysql', 'mysql_jp_limpieza'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\PermissionTableSeeder::class);
        $this->seed(\Database\Seeders\RoleTableSeeder::class);
    }

    private static int $seq = 0;

    private function tag(string $base): string
    {
        return substr($base.'_'.(++self::$seq).'_'.uniqid(), 0, 40);
    }

    private function catalogo(string $slug): CatalogoDato
    {
        return CatalogoDato::create([
            'descripcion' => $slug,
            'detalle' => '',
            'slug' => $slug.'_'.self::$seq,
            'padre_id' => null,
            'activo' => true,
        ]);
    }

    private function proyecto(string $nombre, CatalogoDato $catalogo): Proyecto
    {
        $id = \Illuminate\Support\Facades\DB::table('proyectos')->insertGetId([
            'catalogo_proyecto_id' => $catalogo->id,
            'nombre_proyecto' => $nombre,
            'nombre_propietario' => 'Propietario de prueba',
            'telefono' => '0991000000',
            'correo' => $this->tag('proyecto').'@example.test',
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
        $tag = $this->tag(strtolower($rol).'_pdf');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole($rol);

        return $user;
    }

    /** Cliente con acceso al proyecto completo (fila pivote con subproyecto ''). */
    private function clienteProyectoCompleto(Proyecto $asignado): User
    {
        $cliente = $this->usuarioConRol('Cliente');
        $cliente->proyectos()->attach($asignado->id, ['subproyecto' => '']);

        return $cliente;
    }

    /** Cliente acotado a los subproyectos indicados (sin fila de proyecto completo). */
    private function clienteConSubproyectos(Proyecto $asignado, array $subproyectos): User
    {
        $cliente = $this->usuarioConRol('Cliente');
        foreach ($subproyectos as $subproyecto) {
            $cliente->proyectos()->attach($asignado->id, ['subproyecto' => $subproyecto]);
        }

        return $cliente;
    }

    private function proveedor(CatalogoDato $categoria): \App\Models\Proveedor
    {
        return \App\Models\Proveedor::create([
            'categoria_proveedor_id' => $categoria->id,
            'documento' => '1799'.str_pad((string) (100000 + self::$seq), 6, '0', STR_PAD_LEFT),
            'razon_social' => 'Proveedor PDF '.$this->tag('pv'),
        ]);
    }

    private function articulo(CatalogoDato $categoria): Articulo
    {
        return Articulo::create([
            'categoria_id' => $categoria->id,
            'codigo' => 'PDF-'.self::$seq.'-'.substr(uniqid(), -6),
            'descripcion' => 'Articulo PDF '.$this->tag('art'),
            'valor_unitario' => 10,
            'iva' => 0,
            'activo' => true,
        ]);
    }

    private function adquisicion(Proyecto $proyecto, CatalogoDato $etapa, User $autor, ?string $subproyecto): Adquisicion
    {
        return Adquisicion::create([
            'fecha' => '2025-01-06',
            'numero' => 'PDF-'.$this->tag('n'),
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $etapa->id,
            'usuario_id' => $autor->id,
            'estado' => 'En Proceso',
            'tipo_adquisicion' => 'operativo',
            'subproyecto' => $subproyecto,
        ]);
    }

    private function manoObra(Proyecto $proyecto, CatalogoDato $etapa, User $autor, ?string $subproyecto): ManoObra
    {
        return ManoObra::create([
            'semana' => 1,
            'fecha_inicio' => '2025-01-06',
            'fecha_fin' => '2025-01-11',
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $etapa->id,
            'usuario_id' => $autor->id,
            'subproyecto' => $subproyecto,
        ]);
    }

    private function ordenContratista(Proyecto $proyecto, CatalogoDato $etapa, User $autor, ?string $subproyecto): Contratista
    {
        return Contratista::create([
            'fecha' => '2025-01-06',
            'plazo_semanas' => 4,
            'proveedor_id' => $this->proveedor($etapa)->id,
            'articulo_id' => $this->articulo($etapa)->id,
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $etapa->id,
            'usuario_id' => $autor->id,
            'estado_id' => $etapa->id,
            'numero_casas' => 1,
            'subproyecto' => $subproyecto,
        ]);
    }

    /**
     * @return array{adquisicion: Adquisicion, manoObra: ManoObra, orden: Contratista}
     */
    private function documentos(Proyecto $proyecto, CatalogoDato $etapa, User $autor, ?string $subproyecto): array
    {
        return [
            'adquisicion' => $this->adquisicion($proyecto, $etapa, $autor, $subproyecto),
            'manoObra' => $this->manoObra($proyecto, $etapa, $autor, $subproyecto),
            'orden' => $this->ordenContratista($proyecto, $etapa, $autor, $subproyecto),
        ];
    }

    /** @return string[] */
    private function rutasDocumento(Adquisicion $adquisicion, ManoObra $manoObra, Contratista $orden): array
    {
        return [
            route('pdf.recepcion', $adquisicion->id),
            route('pdf.planificacion.mano.obra', $manoObra->id),
            route('pdf.orden.trabajo.contratista', $orden->id),
        ];
    }

    // ============================================================
    // S10.1. La página del reporte marca al Cliente y le oculta la campanita.
    // ============================================================

    public function test_reporte_adquisiciones_marca_es_cliente_y_campanita_segun_rol(): void
    {
        $catalogo = $this->catalogo('pdf.flag');
        $proyecto = $this->proyecto('Proyecto PDF Flag', $catalogo);
        $cliente = $this->clienteProyectoCompleto($proyecto);
        $gerencial = $this->usuarioConRol('Gerencial');

        $this->actingAs($cliente)->get('/reportes/adquisiciones')
            ->assertOk()
            ->assertSee('data-es-cliente="1"', false)
            ->assertDontSee('contenedor-notificaciones-doble', false);

        $this->actingAs($gerencial)->get('/reportes/adquisiciones')
            ->assertOk()
            ->assertSee('data-es-cliente="0"', false)
            ->assertSee('contenedor-notificaciones-doble', false);
    }

    // ============================================================
    // S10.2. El Cliente no ve la campanita en el inicio; Gerencial sí.
    // ============================================================

    public function test_home_campanita_oculta_para_cliente_y_visible_para_gerencial(): void
    {
        $catalogo = $this->catalogo('pdf.home');
        $proyecto = $this->proyecto('Proyecto PDF Home', $catalogo);
        $cliente = $this->clienteProyectoCompleto($proyecto);
        $gerencial = $this->usuarioConRol('Gerencial');

        $this->actingAs($cliente)->get('/home')
            ->assertOk()
            ->assertDontSee('contenedor-notificaciones-doble', false);

        $this->actingAs($gerencial)->get('/home')
            ->assertOk()
            ->assertSee('contenedor-notificaciones-doble', false);
    }

    // ============================================================
    // S10.3. El Cliente abre los PDFs de SU proyecto y subproyecto.
    // Sin recepción completada el controlador devuelve back() (302):
    // eso ya prueba que el guard lo dejó pasar (no es 403).
    // ============================================================

    public function test_cliente_abre_pdfs_de_su_proyecto_y_subproyecto(): void
    {
        $catalogo = $this->catalogo('pdf.ok');
        $etapa = $this->catalogo('pdf.ok.etapa');
        $proyecto = $this->proyecto('Proyecto PDF OK', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($proyecto, ['TORRE-A']);

        $docs = $this->documentos($proyecto, $etapa, $gerencial, 'TORRE-A');

        foreach ($this->rutasDocumento($docs['adquisicion'], $docs['manoObra'], $docs['orden']) as $url) {
            $this->assertNotSame(
                403,
                $this->actingAs($cliente)->get($url)->getStatusCode(),
                "Cliente debe abrir su documento en {$url}"
            );
        }
    }

    // ============================================================
    // S10.4. El Cliente recibe 403 en documentos de OTRO proyecto
    // (aunque el subproyecto se llame igual).
    // ============================================================

    public function test_cliente_bloqueado_en_pdfs_de_otro_proyecto(): void
    {
        $catalogo = $this->catalogo('pdf.ajeno');
        $etapa = $this->catalogo('pdf.ajeno.etapa');
        $propio = $this->proyecto('Proyecto PDF Propio', $catalogo);
        $ajeno = $this->proyecto('Proyecto PDF Ajeno', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($propio, ['TORRE-A']);

        $docs = $this->documentos($ajeno, $etapa, $gerencial, 'TORRE-A');

        foreach ($this->rutasDocumento($docs['adquisicion'], $docs['manoObra'], $docs['orden']) as $url) {
            $this->actingAs($cliente)->get($url)->assertForbidden("Cliente debe recibir 403 en {$url}");
        }
    }

    // ============================================================
    // S10.5. El Cliente recibe 403 en documentos del MISMO proyecto pero
    // de un subproyecto DISTINTO al asignado.
    // ============================================================

    public function test_cliente_bloqueado_en_pdfs_de_otro_subproyecto_del_mismo_proyecto(): void
    {
        $catalogo = $this->catalogo('pdf.sub');
        $etapa = $this->catalogo('pdf.sub.etapa');
        $proyecto = $this->proyecto('Proyecto PDF Sub', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteConSubproyectos($proyecto, ['TORRE-A']);

        $docs = $this->documentos($proyecto, $etapa, $gerencial, 'TORRE-B');

        foreach ($this->rutasDocumento($docs['adquisicion'], $docs['manoObra'], $docs['orden']) as $url) {
            $this->actingAs($cliente)->get($url)->assertForbidden("Cliente debe recibir 403 en {$url}");
        }
    }

    // ============================================================
    // S10.6. Cliente con fila de proyecto completo: cualquier documento
    // del proyecto pasa (no es 403).
    // ============================================================

    public function test_cliente_proyecto_completo_abre_cualquier_documento_del_proyecto(): void
    {
        $catalogo = $this->catalogo('pdf.full');
        $etapa = $this->catalogo('pdf.full.etapa');
        $proyecto = $this->proyecto('Proyecto PDF Full', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');
        $cliente = $this->clienteProyectoCompleto($proyecto);

        $docs = $this->documentos($proyecto, $etapa, $gerencial, 'TORRE-Z');

        foreach ($this->rutasDocumento($docs['adquisicion'], $docs['manoObra'], $docs['orden']) as $url) {
            $this->assertNotSame(
                403,
                $this->actingAs($cliente)->get($url)->getStatusCode(),
                "Cliente de proyecto completo debe abrir {$url}"
            );
        }
    }

    // ============================================================
    // S11 (S3, S5). Cronograma valorado: el Blade compila (sin directivas
    // literales), el Cliente no ve tfoot ni controles de escritura pero sí
    // exporta; Operativo conserva totales y enlaces semanales.
    // ============================================================

    public function test_cronograma_index_cliente_sin_directivas_ni_totales_y_operativo_con_totales(): void
    {
        $catalogo = $this->catalogo('pdf.crono.page');
        $proyecto = $this->proyecto('Proyecto PDF Crono Page', $catalogo);
        $cliente = $this->clienteProyectoCompleto($proyecto);
        $operativo = $this->usuarioConRol('Operativo');

        $url = route('proyecto.cronograma.index', $proyecto);

        $respuestaCliente = $this->actingAs($cliente)->get($url);
        $respuestaCliente->assertOk();
        // S11: el @php(...) en línea rompía la compilación y dejaba las
        // directivas como texto en la tabla del cronograma.
        $respuestaCliente->assertDontSee('@for', false);
        $respuestaCliente->assertDontSee('@unless', false);
        $respuestaCliente->assertDontSee('@endfor', false);
        // S3: sin bloque de totales para el Cliente.
        $respuestaCliente->assertDontSee('tfoot', false);
        $respuestaCliente->assertDontSee('contemplado', false);
        $respuestaCliente->assertDontSee('ejecutado', false);
        // Sólo lectura: sin modal de alta ni edición semanal...
        $respuestaCliente->assertDontSee('Agregar Actividades', false);
        $respuestaCliente->assertDontSee('Agregar Actividad', false);
        $respuestaCliente->assertDontSee("cronograma/{$proyecto->id}/semana/", false);
        // ...pero con salida a PDF.
        $respuestaCliente->assertSee('Exportar a PDF', false);

        $respuestaOperativo = $this->actingAs($operativo)->get($url);
        $respuestaOperativo->assertOk();
        $respuestaOperativo->assertSee('contemplado', false);
        $respuestaOperativo->assertSee('ejecutado', false);
        $respuestaOperativo->assertSee("cronograma/{$proyecto->id}/semana/", false);
    }

    // ============================================================
    // S11 (S10). El Cliente abre el PDF del cronograma de SU proyecto
    // (sin `no.cliente`, sólo `acceso.proyecto`) y recibe 403 en el ajeno.
    // 200 application/pdf esperado; un redirect también prueba que el
    // guard dejó pasar (no es 403).
    // ============================================================

    public function test_cliente_abre_cronograma_pdf_de_su_proyecto_y_no_del_ajeno(): void
    {
        $catalogo = $this->catalogo('pdf.crono.scope');
        $propio = $this->proyecto('Proyecto PDF Crono Propio', $catalogo);
        $ajeno = $this->proyecto('Proyecto PDF Crono Ajeno', $catalogo);
        $cliente = $this->clienteProyectoCompleto($propio);

        $this->assertNotSame(
            403,
            $this->actingAs($cliente)->get(route('pdf.export.cronograma', $propio))->getStatusCode(),
            'Cliente debe abrir el cronograma PDF de su proyecto'
        );
        $this->actingAs($cliente)->get(route('pdf.export.cronograma', $ajeno))->assertForbidden(
            'Cliente debe recibir 403 en el cronograma PDF de otro proyecto'
        );
    }

    public function test_cliente_abre_cronograma_actividades_dias_pdf_de_su_proyecto_y_no_del_ajeno(): void
    {
        $catalogo = $this->catalogo('pdf.crono.dias');
        $propio = $this->proyecto('Proyecto PDF Crono Dias Propio', $catalogo);
        $ajeno = $this->proyecto('Proyecto PDF Crono Dias Ajeno', $catalogo);
        $cliente = $this->clienteProyectoCompleto($propio);

        $this->assertNotSame(
            403,
            $this->actingAs($cliente)->get(route('pdf.export.cronograma.actividades.dias', [$propio, 1]))->getStatusCode(),
            'Cliente debe abrir el PDF de actividades/días de su proyecto'
        );
        $this->actingAs($cliente)->get(route('pdf.export.cronograma.actividades.dias', [$ajeno, 1]))->assertForbidden(
            'Cliente debe recibir 403 en el PDF de actividades/días de otro proyecto'
        );
    }

    // ============================================================
    // S10.7. Gerencial abre cualquier documento (deny-ONLY).
    // ============================================================

    public function test_gerencial_abre_cualquier_documento(): void
    {
        $catalogo = $this->catalogo('pdf.ger');
        $etapa = $this->catalogo('pdf.ger.etapa');
        $proyecto = $this->proyecto('Proyecto PDF Ger', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');

        $docs = $this->documentos($proyecto, $etapa, $gerencial, 'TORRE-A');

        foreach ($this->rutasDocumento($docs['adquisicion'], $docs['manoObra'], $docs['orden']) as $url) {
            $this->assertNotSame(
                403,
                $this->actingAs($gerencial)->get($url)->getStatusCode(),
                "Gerencial conserva acceso (non-403) en {$url}"
            );
        }
    }
}
