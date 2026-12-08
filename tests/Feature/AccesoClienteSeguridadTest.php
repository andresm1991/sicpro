<?php

namespace Tests\Feature;

use App\Models\Adquisicion;
use App\Models\Articulo;
use App\Models\CatalogoDato;
use App\Models\CategoriaPresupuesto;
use App\Models\Contratista;
use App\Models\ManoObra;
use App\Models\Marketing\Contrato;
use App\Models\PagoOrdenTrabajoContratista;
use App\Models\PresupuestoProyecto;
use App\Models\ProgramaArquitectonico;
use App\Models\ProformaAdecentamiento;
use App\Models\Proyecto;
use App\Models\ResumenPagoSemanal;
use App\Models\RubroPresupuesto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Agujeros reproducidos por el verificador independiente para el perfil
 * externo `Cliente` (deny-ONLY: cada prueba también demuestra que el rol
 * interno conserva su acceso con un non-403).
 *
 * H1 toma de cuenta ajena · H2 módulos · H3 secciones del proyecto ·
 * H4 AJAX de presupuesto · H5 PDFs de documentos · H6 formulario sin rol.
 */
class AccesoClienteSeguridadTest extends TestCase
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
        $id = DB::table('proyectos')->insertGetId([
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
        $tag = $this->tag(strtolower($rol).'_seg');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole($rol);

        return $user;
    }

    private function cliente(Proyecto $asignado): User
    {
        $cliente = $this->usuarioConRol('Cliente');
        $cliente->proyectos()->attach($asignado->id, ['subproyecto' => '']);

        return $cliente;
    }

    // ============================================================
    // H1. Un Cliente no puede cambiar la clave de otro usuario.
    // ============================================================

    public function test_h1_cliente_no_actualiza_perfil_ajeno_pero_si_el_propio(): void
    {
        $catalogo = $this->catalogo('seg.h1');
        $proyecto = $this->proyecto('Proyecto H1', $catalogo);
        $victima = $this->usuarioConRol('Operativo');
        $atacante = $this->cliente($proyecto);

        // Intento de toma de cuenta sobre la víctima.
        $this->actingAs($atacante)->put(route('perfil.update', $victima), [
            'password' => 'nueva-clave-123',
            'password_confirmation' => 'nueva-clave-123',
        ])->assertForbidden();

        // La clave de la víctima no cambió.
        $this->assertTrue(Hash::check('admin', $victima->fresh()->clave));
        $this->assertFalse(Hash::check('nueva-clave-123', $victima->fresh()->clave));

        // El autoservicio sigue funcionando para el Cliente.
        $this->actingAs($atacante)->put(route('perfil.update', $atacante), [
            'password' => 'clave-propia-123',
            'password_confirmation' => 'clave-propia-123',
        ])->assertStatus(302);
        $this->assertTrue(Hash::check('clave-propia-123', $atacante->fresh()->clave));

        // Y para un rol interno (Gerencial).
        $gerencial = $this->usuarioConRol('Gerencial');
        $this->actingAs($gerencial)->put(route('perfil.update', $gerencial), [
            'password' => 'clave-gerencial-1',
            'password_confirmation' => 'clave-gerencial-1',
        ])->assertStatus(302);
        $this->assertTrue(Hash::check('clave-gerencial-1', $gerencial->fresh()->clave));
    }

    // ============================================================
    // H2. El Cliente no entra a los módulos internos.
    // ============================================================

    public function test_h2_cliente_bloqueado_en_modulos_internos_y_gerencial_pasa(): void
    {
        $catalogo = $this->catalogo('seg.h2');
        $proyecto = $this->proyecto('Proyecto H2', $catalogo);
        $cliente = $this->cliente($proyecto);
        $gerencial = $this->usuarioConRol('Gerencial');

        $urls = [
            '/gerencia/reporte/balance',
            '/administrativo/prestamos',
            '/agenda',
            '/solicitudes',
            '/jp-limpieza/proyectos',
            '/proformas/seguimiento',
        ];

        foreach ($urls as $url) {
            $this->actingAs($cliente)->get($url)->assertForbidden("Cliente debe recibir 403 en {$url}");
            $this->assertNotSame(
                403,
                $this->actingAs($gerencial)->get($url)->getStatusCode(),
                "Gerencial conserva acceso (non-403) en {$url}"
            );
        }
    }

    // ============================================================
    // H3. Del proyecto, el Cliente sólo ve el Cronograma Valorado.
    // ============================================================

    public function test_h3_cliente_solo_cronograma_en_su_proyecto_y_gerencial_pasa(): void
    {
        $catalogo = $this->catalogo('seg.h3');
        $proyecto = $this->proyecto('Proyecto H3', $catalogo);
        $cliente = $this->cliente($proyecto);
        $gerencial = $this->usuarioConRol('Gerencial');

        $params = ['tipo' => 'proyectos-propios', 'tipo_id' => $catalogo->id, 'proyecto' => $proyecto->id];

        $informacion = route('proyecto.informacion.general', $params);
        $adquisiciones = route('proyecto.adquisiciones.menu', $params);
        $presupuesto = route('proyecto.presupuesto.index', ['proyecto' => $proyecto->id]);
        $cronograma = route('proyecto.cronograma.index', ['proyecto' => $proyecto->id]);

        $this->actingAs($cliente)->get($informacion)->assertForbidden();
        $this->actingAs($cliente)->get($adquisiciones)->assertForbidden();
        $this->actingAs($cliente)->get($presupuesto)->assertForbidden();

        // Lo único suyo sigue en 200.
        $this->actingAs($cliente)->get($cronograma)->assertOk();

        // El rol interno conserva cada sección (non-403).
        $this->assertNotSame(403, $this->actingAs($gerencial)->get($informacion)->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->get($adquisiciones)->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->get($presupuesto)->getStatusCode());
        $this->actingAs($gerencial)->get($cronograma)->assertOk();
    }

    // ============================================================
    // H4. El AJAX de presupuesto es interno (ni leer ni mutar).
    // ============================================================

    public function test_h4_cliente_bloqueado_en_ajax_de_presupuesto_sin_mutar_nada(): void
    {
        $catalogo = $this->catalogo('seg.h4');
        $proyecto = $this->proyecto('Proyecto H4', $catalogo);
        $cliente = $this->cliente($proyecto);
        $gerencial = $this->usuarioConRol('Gerencial');

        $categoria = CategoriaPresupuesto::create(['nombre' => 'Cat H4', 'activo' => 1]);
        $rubro = RubroPresupuesto::create([
            'categoria_presupuesto_id' => $categoria->id,
            'nombre' => 'Rubro H4',
            'unidad_medida_id' => $catalogo->id,
            'valor_unitario' => 10,
            'activo' => 1,
            'etapa_id' => $catalogo->id,
        ]);
        $partida = PresupuestoProyecto::create([
            'proyecto_id' => $proyecto->id,
            'rubro_presupuesto_id' => $rubro->id,
            'cantidad' => 2,
            'valor_unitario' => 10,
            'etapa_id' => $catalogo->id,
        ]);
        $costoAntes = $proyecto->costo_indirecto;

        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->actingAs($cliente)->withHeaders($ajax)
            ->get('/rubros-presupuesto', ['categoria' => $categoria->id])->assertForbidden();
        $this->actingAs($cliente)->withHeaders($ajax)
            ->put("/actualizar-costo-indirecto/{$proyecto->id}", ['porcentaje' => 15])->assertForbidden();
        $this->actingAs($cliente)->withHeaders($ajax)
            ->delete("/eliminar-rubro-presupesto/{$partida->id}")->assertForbidden();
        $this->actingAs($cliente)->withHeaders($ajax)
            ->delete("/eliminar-categoria-presupesto/{$categoria->id}", ['proyecto' => $proyecto->id])->assertForbidden();
        $this->actingAs($cliente)->withHeaders($ajax)
            ->get('/filtrar-rubros-presupuesto', ['proyecto' => $proyecto->id, 'filtro' => 'H4'])->assertForbidden();

        // Nada se mutó: el verificador había logrado cambiar la base.
        $this->assertEquals($costoAntes, $proyecto->fresh()->costo_indirecto);
        $this->assertDatabaseHas('presupuesto_proyecto', ['id' => $partida->id]);
        $this->assertDatabaseHas('rubros_presupuesto', ['id' => $rubro->id]);
        $this->assertDatabaseHas('categorias_presupuesto', ['id' => $categoria->id]);

        // El rol interno conserva cada endpoint (non-403, con ids inexistentes
        // para no mutar nada al probar).
        $this->assertNotSame(403, $this->actingAs($gerencial)->withHeaders($ajax)->get('/rubros-presupuesto', ['categoria' => 999999])->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->withHeaders($ajax)->put('/actualizar-costo-indirecto/999999', ['porcentaje' => 15])->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->withHeaders($ajax)->delete('/eliminar-rubro-presupesto/999999')->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->withHeaders($ajax)->delete('/eliminar-categoria-presupesto/999999')->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->withHeaders($ajax)->get('/filtrar-rubros-presupuesto')->getStatusCode());
    }

    // ============================================================
    // H5. Los PDFs de documentos por id secuencial son internos.
    // ============================================================

    public function test_h5_cliente_bloqueado_en_pdfs_de_documentos_y_gerencial_pasa(): void
    {
        $catalogo = $this->catalogo('seg.h5');
        $etapa = $this->catalogo('seg.h5.etapa');
        $proyecto = $this->proyecto('Proyecto H5', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');
        $administrativo = $this->usuarioConRol('Administrativo');
        $cliente = $this->cliente($proyecto);

        $adquisicion = Adquisicion::create([
            'fecha' => '2025-01-06',
            'numero' => 'H5-'.$this->tag('n'),
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $etapa->id,
            'usuario_id' => $gerencial->id,
            'estado' => 'En Proceso',
            'tipo_adquisicion' => 'operativo',
        ]);
        $manoObra = ManoObra::create([
            'semana' => 1,
            'fecha_inicio' => '2025-01-06',
            'fecha_fin' => '2025-01-11',
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $etapa->id,
            'usuario_id' => $gerencial->id,
            'subproyecto' => '',
        ]);
        $proveedor = \App\Models\Proveedor::create([
            'categoria_proveedor_id' => $etapa->id,
            'documento' => '1799000001',
            'razon_social' => 'Proveedor H5',
        ]);
        $articulo = Articulo::create([
            'categoria_id' => $etapa->id,
            'codigo' => 'ART-H5',
            'descripcion' => 'Articulo H5',
            'valor_unitario' => 10,
            'iva' => 0,
            'activo' => true,
        ]);
        $orden = Contratista::create([
            'fecha' => '2025-01-06',
            'plazo_semanas' => 4,
            'proveedor_id' => $proveedor->id,
            'articulo_id' => $articulo->id,
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $etapa->id,
            'usuario_id' => $gerencial->id,
            'estado_id' => $etapa->id,
            'numero_casas' => 1,
        ]);
        $pago = PagoOrdenTrabajoContratista::create([
            'fecha' => '2025-01-10',
            'contratista_id' => $orden->id,
            'tipo_pago' => 'AVANCE',
            'forma_pago' => 'EFECTIVO',
            'valor' => 100,
            'detalle' => 'Pago H5',
        ]);
        $resumen = ResumenPagoSemanal::create([
            'fecha' => '2025-01-06',
            'total' => 0,
            'estado_id' => $etapa->id,
        ]);
        $clienteVenta = \App\Models\Cliente::create(['nombre' => 'Cliente H5 '.$this->tag('cv')]);
        $proforma = ProformaAdecentamiento::create([
            'numero' => 'PF-H5-'.$this->tag('pf'),
            'fecha' => '2025-01-06',
            'cliente_id' => $clienteVenta->id,
            'estado_id' => $etapa->id,
            'subtotal' => 100,
            'descuento' => 0,
            'iva' => 15,
            'total' => 115,
        ]);
        $programa = ProgramaArquitectonico::create(['nombre' => 'Programa H5', 'estilo' => 'moderno']);
        $comprador = \App\Models\Marketing\ClienteVenta::create(['nombre' => 'Comprador H5 '.$this->tag('co')]);
        $proceso = \App\Models\Marketing\ProcesoVenta::create([
            'proyecto_id' => $proyecto->id,
            'unidad' => 1,
            'valor_venta' => 100000,
            'cliente_id' => $comprador->id,
            'valor_reserva' => 5000,
        ]);
        $contrato = Contrato::create([
            'proceso_venta_id' => $proceso->id,
            'titulo' => 'CT-H5',
            'contenido' => '<p>Contenido H5</p>',
        ]);

        // S10: recepcion, planificacion.mano.obra y orden.trabajo.contratista
        // ya no llevan `no.cliente`: el Cliente abre los de su proyecto /
        // subproyecto (guard en GenerarPdfController::autorizarDocumento).
        // Esos tres se cubren en AccesoClientePdfTest; aquí siguen 403 sólo
        // los documentos que continúan internos.
        $rutasCliente403 = [
            route('pdf.adquisicion', $adquisicion->id),
            route('pdf.pago.orden.trabajo', $pago->id),
            route('pdf.resumen.pago.semanal', $resumen->id),
            route('pdf.proformas', ['tipo' => 'adecentamientos', 'id' => $proforma->id]),
            route('pdf.programa.arquitectonico', $programa->id),
            route('marketing.seguimiento.ventas.contrato.preview', $contrato->id),
            route('pdf.export.tareas'),
            route('pdf.export.presupuesto', $proyecto->id),
            // S11: los PDFs del cronograma son del proyecto asignado y el Cliente
            // los abre (acceso.proyecto sin no.cliente); se pinnean en
            // AccesoClientePdfTest, ya no son 403 aquí.
            route('pdf.proformas', ['tipo' => 'planos', 'id' => 999999]),
            '/generar-pdf/reporte-caja/excel',
            '/exportar-reporte/pdf',
            '/gerencia/reporte/exportar/balance_proyecto',
        ];

        foreach ($rutasCliente403 as $url) {
            $metodo = str_starts_with($url, '/exportar-reporte') || str_starts_with($url, '/generar-pdf/reporte-caja') || str_starts_with($url, '/gerencia/')
                ? 'post'
                : 'get';
            // El export de JP despacha por tipo_reporte: sin tipo cae al back()
            // query-free; con tipo valido el Cliente recibe 403 en el controlador.
            $datos = $url === '/exportar-reporte/pdf' ? ['tipo_reporte' => 'operativo'] : [];
            $this->actingAs($cliente)->{$metodo}($url, $datos)->assertForbidden("Cliente debe recibir 403 en {$url}");
        }

        // El rol interno conserva los documentos (non-403).
        $this->assertNotSame(403, $this->actingAs($gerencial)->get(route('pdf.export.tareas'))->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->get(route('pdf.export.presupuesto', $proyecto->id))->getStatusCode());
        $this->assertNotSame(403, $this->actingAs($gerencial)->get(route('pdf.export.cronograma', $proyecto->id))->getStatusCode());
        // Sin recepción completada el controlador redirige: 302 también es non-403.
        $this->assertNotSame(403, $this->actingAs($gerencial)->get(route('pdf.recepcion', $adquisicion->id))->getStatusCode());
        // Proforma inexistente: el controlador redirige con error (302, non-403).
        $this->assertNotSame(403, $this->actingAs($gerencial)->get(route('pdf.proformas', ['tipo' => 'planos', 'id' => 999999]))->getStatusCode());

        // El dueño de caja conserva su reporte (página y PDF).
        $this->actingAs($administrativo)->get(route('reporte.caja'))->assertOk();
        $this->assertNotSame(403, $this->actingAs($administrativo)->post(route('pdf.reporte.caja', 'pdf'))->getStatusCode());
        $this->actingAs($cliente)->get(route('reporte.caja'))->assertForbidden();
        $this->actingAs($cliente)->post(route('pdf.reporte.caja', 'pdf'))->assertForbidden();
    }

    // ============================================================
    // H5 (JP). Los PDFs de JP Limpieza también son internos.
    // ============================================================

    public function test_h5_jp_cliente_bloqueado_en_pdfs_jp_limpieza(): void
    {
        if (! str_ends_with((string) config('database.connections.mysql_jp_limpieza.database'), '_testing')) {
            $this->markTestSkipped('mysql_jp_limpieza no apunta a una base de testing.');
        }

        $catalogo = $this->catalogo('seg.h5jp');
        $proyecto = $this->proyecto('Proyecto H5JP', $catalogo);
        $gerencial = $this->usuarioConRol('Gerencial');
        $cliente = $this->cliente($proyecto);

        $proyectoJp = \App\Models\JPLimpieza\Proyecto::create([
            'nombre_proyecto' => 'Proyecto JP H5',
            'entidad' => 'Entidad JP H5',
            'metros_contratado' => 100,
            'precio_por_metro' => 10,
            'tiempo_contratado' => 12,
            'fecha_inicio' => '2025-01-06',
            'fecha_finalizacion' => '2025-03-31',
        ]);
        $manoJp = \App\Models\JPLimpieza\ManoObra::create([
            'proyecto_id' => $proyectoJp->id,
            'fecha_desde' => '2025-01-06',
            'fecha_hasta' => '2025-01-11',
            'tipo' => 'jornal',
        ]);
        $adqJp = \App\Models\JPLimpieza\Adquisicion::create([
            'fecha' => '2025-01-06',
            'numero' => 'JP-H5-'.$this->tag('n'),
            'proyecto_id' => $proyectoJp->id,
        ]);

        $gets = [
            route('pdf.jp.limpieza.presupuesto', $proyectoJp->id),
            route('pdf.jp.limpieza.mano.obra', $manoJp->id),
            route('pdf.jp.limpieza.adquisicion', $adqJp->id),
        ];
        foreach ($gets as $url) {
            $this->actingAs($cliente)->get($url)->assertForbidden("Cliente debe recibir 403 en {$url}");
        }
        $this->actingAs($cliente)->post(route('pdf.reporte.jp.limpieza.caja', 'pdf'))->assertForbidden();

        // El rol interno conserva el módulo JP (non-403).
        $this->assertNotSame(403, $this->actingAs($gerencial)->get('/jp-limpieza/proyectos')->getStatusCode());
    }

    // ============================================================
    // H6. El formulario de usuarios no revienta sin el rol Cliente.
    // ============================================================

    public function test_h6_formulario_usuario_sin_rol_cliente_y_con_rol(): void
    {
        $gerencial = $this->usuarioConRol('Gerencial');

        // Con el rol sembrado, la pantalla abre (comportamiento actual).
        $this->actingAs($gerencial)->get(route('sistema.users.create'))->assertOk();

        // Sin el rol, antes: 500 por RoleDoesNotExist; ahora: 200 sin bloque.
        Role::findByName('Cliente')->delete();
        $this->actingAs($gerencial)->get(route('sistema.users.create'))->assertOk();
    }
}
