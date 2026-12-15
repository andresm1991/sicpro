<?php

namespace Tests\Feature;

use App\Models\Adquisicion;
use App\Models\CatalogoDato;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Facturas cargadas en las adquisiciones dentro del reporte.
 *
 * El detalle del reporte global (modal) muestra el numero de factura con el
 * enlace a la imagen solo cuando la imagen existe en el servidor. La descarga
 * respeta el alcance por proyecto y subproyecto del perfil Cliente. La purga
 * diaria de archivos no debe borrar las facturas vigentes.
 */
class FacturaReporteAdquisicionesTest extends TestCase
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
        $tag = $this->tag(strtolower($rol).'_fac');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole(Role::findByName($rol));

        return $user;
    }

    private function adquisicion(
        Proyecto $proyecto,
        CatalogoDato $etapa,
        CatalogoDato $tipo,
        User $autor,
        ?string $subproyecto = null,
        ?string $factura = null,
        ?string $archivo = null
    ): Adquisicion {
        return Adquisicion::create([
            'fecha' => '2025-01-06',
            'numero' => 'FAC-'.$this->tag('n'),
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $tipo->id,
            'usuario_id' => $autor->id,
            'estado' => 'Completado',
            'tipo_adquisicion' => 'operativo',
            'subproyecto' => $subproyecto,
            'factura' => $factura,
            'archivo' => $archivo,
        ]);
    }

    // ============================================================
    // 1. Modal de detalle: enlace solo si la imagen existe.
    // ============================================================

    public function test_modal_de_detalle_muestra_enlace_de_factura_solo_si_el_archivo_existe(): void
    {
        Storage::fake('digitalocean');
        $catalogo = $this->catalogo('factura.modal.proyecto');
        $etapa = $this->catalogo('factura.modal.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Factura Modal', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $conFactura = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-001', 'adquisiciones/con-factura.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/con-factura.pdf', 'imagen');

        $sinArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-002', 'adquisiciones/borrada.pdf');
        $sinFactura = $this->adquisicion($proyecto, $etapa, $tipo, $autor);

        $response = $this->actingAs($autor)->post('/reportes/obtener_detalle', [
            'tipo_detalle' => 'materiales',
            'proyecto' => $proyecto->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $html = $response->json('result');

        $this->assertStringContainsString('Factura', $html);
        $this->assertStringContainsString(route('reporte.adquisiciones.factura', $conFactura->id), $html);
        $this->assertStringContainsString('F-001', $html);

        // La imagen figura en la base pero no en el servidor: sin enlace.
        $this->assertStringContainsString('F-002', $html);
        $this->assertStringNotContainsString(route('reporte.adquisiciones.factura', $sinArchivo->id), $html);
        // Sin factura cargada: sin enlace ni numero.
        $this->assertStringNotContainsString(route('reporte.adquisiciones.factura', $sinFactura->id), $html);
    }

    // ============================================================
    // 2. Descarga de la factura: alcance del Cliente y archivo ausente.
    // ============================================================

    public function test_descarga_de_factura_respeta_el_alcance_del_cliente(): void
    {
        Storage::fake('digitalocean');
        Storage::disk('digitalocean')->buildTemporaryUrlsUsing(
            fn ($path, $expiration) => 'https://spaces.test/'.$path
        );

        $catalogo = $this->catalogo('factura.descarga.proyecto');
        $etapa = $this->catalogo('factura.descarga.etapa');
        $tipo = $this->catalogo('servicios');
        $asignado = $this->proyecto('Proyecto Factura Asignado', $catalogo);
        $ajeno = $this->proyecto('Proyecto Factura Ajeno', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $factura = $this->adquisicion($asignado, $etapa, $tipo, $autor, 'X', 'F-100', 'adquisiciones/factura-x.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/factura-x.pdf', 'imagen');

        $enOtroSubproyecto = $this->adquisicion($asignado, $etapa, $tipo, $autor, 'Y', 'F-200', 'adquisiciones/factura-y.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/factura-y.pdf', 'imagen');

        $enProyectoAjeno = $this->adquisicion($ajeno, $etapa, $tipo, $autor, 'X', 'F-300', 'adquisiciones/factura-ajena.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/factura-ajena.pdf', 'imagen');

        $sinImagen = $this->adquisicion($asignado, $etapa, $tipo, $autor, 'X', 'F-400', 'adquisiciones/no-esta.pdf');

        // Cliente con proyecto completo: accede a cualquier factura del proyecto.
        $clienteCompleto = $this->usuarioConRol('Cliente');
        $clienteCompleto->proyectos()->attach($asignado->id, ['subproyecto' => '']);

        $this->actingAs($clienteCompleto)
            ->get(route('reporte.adquisiciones.factura', $enOtroSubproyecto->id))
            ->assertRedirect('https://spaces.test/adquisiciones/factura-y.pdf');

        // Proyecto ajeno: 403.
        $this->actingAs($clienteCompleto)
            ->get(route('reporte.adquisiciones.factura', $enProyectoAjeno->id))
            ->assertForbidden();

        // Cliente limitado al subproyecto X: solo ve la factura de su subproyecto.
        $clienteSub = $this->usuarioConRol('Cliente');
        $clienteSub->proyectos()->attach($asignado->id, ['subproyecto' => 'X']);

        $this->actingAs($clienteSub)
            ->get(route('reporte.adquisiciones.factura', $factura->id))
            ->assertRedirect('https://spaces.test/adquisiciones/factura-x.pdf');

        $this->actingAs($clienteSub)
            ->get(route('reporte.adquisiciones.factura', $enOtroSubproyecto->id))
            ->assertForbidden();

        // Archivo referenciado pero ausente en el servidor: 404.
        $this->actingAs($autor)
            ->get(route('reporte.adquisiciones.factura', $sinImagen->id))
            ->assertNotFound();
    }

    // ============================================================
    // 3. Purga diaria: no borra facturas de adquisiciones vigentes.
    // ============================================================

    public function test_files_delete_old_conserva_facturas_referenciadas_y_borra_huerfanas_a_los_90_dias(): void
    {
        Storage::fake('digitalocean');
        $catalogo = $this->catalogo('factura.purga.proyecto');
        $etapa = $this->catalogo('factura.purga.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Factura Purga', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-500', 'adquisiciones/vigente.pdf');

        Storage::disk('digitalocean')->put('adquisiciones/vigente.pdf', 'imagen');
        Storage::disk('digitalocean')->put('adquisiciones/huerfana-vieja.pdf', 'imagen');
        Storage::disk('digitalocean')->put('adquisiciones/huerfana-reciente.pdf', 'imagen');

        $centenaria = now()->subDays(100)->getTimestamp();
        touch(Storage::disk('digitalocean')->path('adquisiciones/vigente.pdf'), $centenaria);
        touch(Storage::disk('digitalocean')->path('adquisiciones/huerfana-vieja.pdf'), $centenaria);
        $reciente = now()->subDays(10)->getTimestamp();
        touch(Storage::disk('digitalocean')->path('adquisiciones/huerfana-reciente.pdf'), $reciente);

        $this->artisan('files:delete-old')->assertExitCode(0);

        Storage::disk('digitalocean')->assertExists('adquisiciones/vigente.pdf');
        Storage::disk('digitalocean')->assertExists('adquisiciones/huerfana-reciente.pdf');
        Storage::disk('digitalocean')->assertMissing('adquisiciones/huerfana-vieja.pdf');
    }

    // ============================================================
    // 4. S15: preview operativo expone factura_url solo si existe.
    // ============================================================

    public function test_preview_operativo_expone_factura_url_solo_si_archivo_existe(): void
    {
        Storage::fake('digitalocean');
        $catalogo = $this->catalogo('factura.preview.proyecto');
        $etapa = $this->catalogo('factura.preview.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Factura Preview', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $conArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-PV-001', 'adquisiciones/preview-existe.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/preview-existe.pdf', 'imagen');

        $sinArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-PV-002', 'adquisiciones/preview-falta.pdf');

        $response = $this->actingAs($autor)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'operativo',
            'proyecto' => $proyecto->id,
            'tipo' => $tipo->id,
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $rows = $response->json('result');
        $this->assertNotEmpty($rows);

        $porId = collect($rows)->keyBy(fn ($fila) => $fila['adquisicion']['id'] ?? null);

        $this->assertArrayHasKey($conArchivo->id, $porId->all());
        $this->assertArrayHasKey($sinArchivo->id, $porId->all());
        $this->assertArrayHasKey('factura_url', $porId[$conArchivo->id]);
        $this->assertSame(route('reporte.adquisiciones.factura', $conArchivo->id), $porId[$conArchivo->id]['factura_url']);
        $this->assertArrayHasKey('factura_url', $porId[$sinArchivo->id]);
        $this->assertNull($porId[$sinArchivo->id]['factura_url']);
        $this->assertEqualsCanonicalizing(
            ['adquisicion', 'cantidad', 'total', 'necesidad', 'factura_url'],
            array_keys($porId[$conArchivo->id])
        );
    }

    public function test_preview_global_y_comparativo_no_exponen_factura_url(): void
    {
        Storage::fake('digitalocean');
        $catalogo = $this->catalogo('factura.noglobal.proyecto');
        $etapa = $this->catalogo('factura.noglobal.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Factura NoGlobal', $catalogo);
        $otro = $this->proyecto('Proyecto Factura NoGlobal Dos', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-NG-001', 'adquisiciones/noglobal.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/noglobal.pdf', 'imagen');

        $global = $this->actingAs($autor)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'global',
            'proyecto' => $proyecto->id,
        ]);
        $global->assertOk()->assertJson(['success' => true]);
        $this->assertStringNotContainsString('factura_url', $global->getContent());

        $comparativo = $this->actingAs($autor)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'comparativo',
            'proyecto' => $proyecto->id,
            'proyecto_2' => $otro->id,
        ]);
        $comparativo->assertOk()->assertJson(['success' => true]);
        $this->assertStringNotContainsString('factura_url', $comparativo->getContent());
    }

    public function test_pdf_muestra_enlace_factura_solo_si_archivo_existe(): void
    {
        Storage::fake('digitalocean');
        $catalogo = $this->catalogo('factura.pdf.proyecto');
        $etapa = $this->catalogo('factura.pdf.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Factura PDF', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $conArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-PDF-001', 'adquisiciones/pdf-existe.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/pdf-existe.pdf', 'imagen');
        $sinArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-PDF-002', 'adquisiciones/pdf-falta.pdf');

        $payload = [
            'tipo_reporte' => 'operativo',
            'proyecto' => $proyecto->id,
            'tipo' => $tipo->id,
        ];

        $respuesta = $this->actingAs($autor)->post(route('pdf.reporte.adquisiciones', 'pdf'), $payload);
        $respuesta->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $respuesta->headers->get('Content-Type'));

        $request = \Illuminate\Http\Request::create('/generar-pdf/reporte/pdf', 'POST', $payload);
        $query = Adquisicion::dataReporteAdquisiciones($request);
        $totales = Adquisicion::totalesReporteAdquisiciones($query);
        $html = view('pdf.reporte_adquisiciones', [
            'query' => $query,
            'tipo' => $tipo,
            'producto' => '',
            'proveedor' => '',
            'fechas' => '',
            'cargo' => '',
            'totalGeneral' => $totales['total_general'],
            'totalPagado' => $totales['total_pagado'],
            'totalSaldos' => $totales['total_saldos'],
            'totalCantidades' => $totales['total_cantidades'],
        ])->render();

        $this->assertStringContainsString('F-PDF-001', $html);
        $this->assertStringContainsString(route('reporte.adquisiciones.factura', $conArchivo->id), $html);
        $this->assertStringContainsString('F-PDF-002', $html);
        $this->assertStringNotContainsString(route('reporte.adquisiciones.factura', $sinArchivo->id), $html);
    }

    public function test_la_lista_de_facturas_existentes_se_pide_una_vez_por_request(): void
    {
        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('allFiles')->once()->with('adquisiciones')
            ->andReturn(['adquisiciones/a.pdf', 'adquisiciones/c.pdf']);
        $disk->shouldNotReceive('exists');
        Storage::shouldReceive('disk')->with('digitalocean')->andReturn($disk);

        $catalogo = $this->catalogo('factura.lista.proyecto');
        $etapa = $this->catalogo('factura.lista.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Factura Lista', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $conArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-L-001', 'adquisiciones/a.pdf');
        $sinArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-L-002', 'adquisiciones/b.pdf');
        $otroConArchivo = $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-L-003', 'adquisiciones/c.pdf');

        $query = Adquisicion::dataReporteAdquisiciones(new \Illuminate\Http\Request([
            'tipo_reporte' => 'operativo',
            'proyecto' => $proyecto->id,
            'tipo' => $tipo->id,
        ]));

        foreach ($query as $fila) {
            $fila['adquisicion']->urlFactura();
        }

        $this->assertSame(route('reporte.adquisiciones.factura', $conArchivo->id), $conArchivo->urlFactura());
        $this->assertNull($sinArchivo->urlFactura());
        $this->assertSame(route('reporte.adquisiciones.factura', $otroConArchivo->id), $otroConArchivo->urlFactura());
    }

    public function test_excel_conserva_el_numero_de_factura_sin_enlace(): void
    {
        Storage::fake('digitalocean');
        $catalogo = $this->catalogo('factura.excel.proyecto');
        $etapa = $this->catalogo('factura.excel.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Factura Excel', $catalogo);
        $autor = $this->usuarioConRol('Gerencial');

        $this->adquisicion($proyecto, $etapa, $tipo, $autor, null, 'F-XLS-1', 'adquisiciones/excel.pdf');
        Storage::disk('digitalocean')->put('adquisiciones/excel.pdf', 'imagen');

        $query = Adquisicion::dataReporteAdquisiciones(new \Illuminate\Http\Request([
            'tipo_reporte' => 'operativo',
            'proyecto' => $proyecto->id,
            'tipo' => $tipo->id,
        ]));
        $totales = Adquisicion::totalesReporteAdquisiciones($query);

        $export = new \App\Exports\ReportAdquisicionesExport(
            $query, $tipo, '', '', '', '',
            $totales['total_general'], $totales['total_pagado'], $totales['total_saldos'], 'reporte_adquisiciones'
        );
        $raw = \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $tmp = tempnam(sys_get_temp_dir(), 'factura-xls');
        file_put_contents($tmp, $raw);
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp)->getActiveSheet();
        @unlink($tmp);

        $this->assertSame('F-XLS-1', $sheet->getCell('H2')->getValue());
        $this->assertSame('', (string) $sheet->getCell('H2')->getHyperlink()->getUrl());
    }
}
