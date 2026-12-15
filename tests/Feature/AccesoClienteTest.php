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
 * Acceso de CLIENTES externos (T9, S1-S8).
 *
 * El perfil `Cliente` es de sólo lectura y acotado a los proyectos de su
 * pivote `usuario_proyectos`: sólo ve Reportería (Adquisiciones) y el
 * Cronograma Valorado (sin el bloque de totales).
 */
class AccesoClienteTest extends TestCase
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
        return $base.'_'.(++self::$seq);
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

    private function admin(): User
    {
        $tag = $this->tag('admin_cliente');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole(Role::findByName('Administrador'));

        return $user;
    }

    private function operativo(): User
    {
        $tag = $this->tag('operativo_cliente');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole(Role::findByName('Operativo'));

        return $user;
    }

    private function gerencial(): User
    {
        $tag = $this->tag('gerencial_cliente');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole(Role::findByName('Gerencial'));

        return $user;
    }

    private function cliente(Proyecto $asignado, string $subproyecto = ''): User
    {
        $tag = $this->tag('cliente_ext');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole(Role::findByName('Cliente'));
        $user->proyectos()->attach($asignado->id, ['subproyecto' => $subproyecto]);

        return $user;
    }

    private function adquisicionSubproyecto(Proyecto $proyecto, CatalogoDato $etapa, CatalogoDato $tipo, string $subproyecto, User $autor, string $tipoAdquisicion = 'operativo'): Adquisicion
    {
        return Adquisicion::create([
            'fecha' => '2025-01-06',
            'numero' => 'SUB-'.$this->tag('n'),
            'proyecto_id' => $proyecto->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $tipo->id,
            'usuario_id' => $autor->id,
            'estado' => 'Completado',
            'tipo_adquisicion' => $tipoAdquisicion,
            'subproyecto' => $subproyecto,
        ]);
    }

    private function listaParams(CatalogoDato $catalogo): array
    {
        return ['tipo' => 'proyectos-propios', 'tipo_id' => $catalogo->id];
    }

    // ============================================================
    // a. Listado de proyectos filtrado y sin "Agregar Proyecto".
    // ============================================================

    public function test_cliente_solo_ve_sus_proyectos_asignados_y_sin_boton_agregar(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.propios');
        $asignado = $this->proyecto('Proyecto Alfa Asignado', $catalogo);
        $ajeno = $this->proyecto('Proyecto Beta Ajeno', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->get(route('proyecto.list', $this->listaParams($catalogo)));

        $response->assertOk();
        $response->assertSee($asignado->nombre_proyecto);
        $response->assertDontSee($ajeno->nombre_proyecto);
        $response->assertDontSee('Agregar');

        $otro = $this->actingAs($this->operativo())->get(route('proyecto.list', $this->listaParams($catalogo)));

        $otro->assertOk();
        $otro->assertSee($asignado->nombre_proyecto);
        $otro->assertSee($ajeno->nombre_proyecto);
        $otro->assertSee('Agregar');
    }

    // ============================================================
    // b. Menú del proyecto: sólo Cronograma para el Cliente.
    // ============================================================

    public function test_menu_proyecto_cliente_solo_muestra_cronograma(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.menu');
        $asignado = $this->proyecto('Proyecto Menu Asignado', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->get(route('proyecto.view', [
            'tipo' => 'proyectos-propios',
            'tipo_id' => $catalogo->id,
            'proyecto' => $asignado->id,
        ]));

        $response->assertOk();
        $response->assertSee('Cronograma');
        $response->assertDontSee('Información');
        $response->assertDontSee('Adquisiciones');
        $response->assertDontSee('Presupuesto');
    }

    // ============================================================
    // c. Cronograma: 200 en el propio, 403 en el ajeno.
    // ============================================================

    public function test_cronograma_index_propio_200_y_ajeno_403(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.crono');
        $asignado = $this->proyecto('Proyecto Crono Asignado', $catalogo);
        $ajeno = $this->proyecto('Proyecto Crono Ajeno', $catalogo);
        $cliente = $this->cliente($asignado);

        $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.index', ['proyecto' => $asignado->id]))
            ->assertOk();

        $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.index', ['proyecto' => $ajeno->id]))
            ->assertForbidden();
    }

    // ============================================================
    // d. Bloque de totales oculto para Cliente, visible para Operativo.
    // ============================================================

    public function test_cronograma_totales_ocultos_para_cliente_y_visibles_para_operativo(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.totales');
        $asignado = $this->proyecto('Proyecto Totales', $catalogo);
        $cliente = $this->cliente($asignado);

        $respuestaCliente = $this->actingAs($cliente)
            ->get(route('proyecto.cronograma.index', ['proyecto' => $asignado->id]));

        $respuestaCliente->assertOk();
        $respuestaCliente->assertDontSee('contemplado');
        $respuestaCliente->assertDontSee('ejecutado');

        $respuestaOperativo = $this->actingAs($this->operativo())
            ->get(route('proyecto.cronograma.index', ['proyecto' => $asignado->id]));

        $respuestaOperativo->assertOk();
        $respuestaOperativo->assertSee('contemplado');
        $respuestaOperativo->assertSee('ejecutado');
    }

    // ============================================================
    // e. El Cliente no puede mutar: 403 en cronograma y proyecto.
    // ============================================================

    public function test_cliente_no_puede_mutar_cronograma_ni_proyecto(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.escritura');
        $asignado = $this->proyecto('Proyecto Solo Lectura', $catalogo);
        $cliente = $this->cliente($asignado);

        $this->actingAs($cliente)->post(route('proyecto.cronograma.store.actividad.dias.semana', [
            'proyecto' => $asignado->id,
            'semana' => 1,
            'rubro' => 1,
        ]), ['observacion' => 'intento de escritura'])->assertForbidden();

        $this->actingAs($cliente)->put(route('proyecto.update', [
            'tipo' => 'proyectos-propios',
            'tipo_id' => $catalogo->id,
            'proyecto' => $asignado->id,
        ]), ['nombre_proyecto' => 'Nombre Hackeado'])->assertForbidden();
    }

    // ============================================================
    // f. Alta Cliente sin accesos falla; con accesos persiste el pivote.
    // ============================================================

    public function test_crear_usuario_cliente_sin_accesos_falla_y_con_accesos_persiste_pivote(): void
    {
        $actor = $this->admin();
        $catalogo = $this->catalogo('acceso.cliente.alta');
        $asignado = $this->proyecto('Proyecto Alta Cliente', $catalogo);
        $perfilCliente = Role::findByName('Cliente');

        $base = [
            'nombres' => 'Cliente Externo',
            'password' => 'secreta123',
            'confirm_password' => 'secreta123',
            'perfil' => $perfilCliente->id,
            'activo' => '1',
            'email' => 'sin_accesos@example.test',
            'telefono' => '0999999999',
        ];

        $sinAccesos = $base + ['usuario' => $this->tag('cliente_sin_accesos')];
        $this->actingAs($actor)->post(route('sistema.users.store'), $sinAccesos)
            ->assertSessionHasErrors('accesos');
        $this->assertDatabaseMissing('usuarios', ['usuario' => $sinAccesos['usuario']]);
        $this->assertEquals(0, DB::table('usuario_proyectos')->count());

        $conAccesos = $base + [
            'usuario' => $this->tag('cliente_con_accesos'),
            'email' => 'con_accesos@example.test',
            'accesos' => [['proyecto_id' => $asignado->id, 'subproyecto' => '']],
        ];
        $this->actingAs($actor)->post(route('sistema.users.store'), $conAccesos)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $nuevo = User::where('usuario', $conAccesos['usuario'])->first();
        $this->assertNotNull($nuevo);
        $this->assertDatabaseHas('usuario_proyectos', [
            'usuario_id' => $nuevo->id,
            'proyecto_id' => $asignado->id,
            'subproyecto' => '',
        ]);
        $this->assertEquals(1, DB::table('usuario_proyectos')->where('usuario_id', $nuevo->id)->count());
    }

    // ============================================================
    // g. Cambiar a otro perfil borra las asignaciones.
    // ============================================================

    public function test_actualizar_usuario_de_cliente_a_operativo_limpia_pivote(): void
    {
        $actor = $this->admin();
        $catalogo = $this->catalogo('acceso.cliente.baja');
        $asignado = $this->proyecto('Proyecto Baja Acceso', $catalogo);
        $objetivo = $this->cliente($asignado);
        $this->assertDatabaseHas('usuario_proyectos', [
            'usuario_id' => $objetivo->id,
            'proyecto_id' => $asignado->id,
        ]);

        $this->actingAs($actor)->put(route('sistema.users.update', $objetivo), [
            'nombres' => $objetivo->nombre,
            'usuario' => $objetivo->usuario,
            'perfil' => Role::findByName('Operativo')->id,
            'activo' => '1',
            'email' => $objetivo->correo,
            'telefono' => '0987654321',
        ])->assertRedirect();

        $this->assertDatabaseMissing('usuario_proyectos', ['usuario_id' => $objetivo->id]);
    }

    // ============================================================
    // h. El Cliente no puede abrir el formulario de crear proyecto.
    // ============================================================

    public function test_cliente_no_puede_ver_formulario_crear_proyecto(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.create');
        $asignado = $this->proyecto('Proyecto Create Denegado', $catalogo);
        $cliente = $this->cliente($asignado);

        $this->actingAs($cliente)->get(route('proyecto.create', $this->listaParams($catalogo)))
            ->assertForbidden();
    }

    // ============================================================
    // i. Inicio: Operativo + Rerportes para Cliente; sin resto.
    // ============================================================

    public function test_home_cliente_muestra_operativo_y_rerportes_y_oculta_el_resto(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.home');
        $asignado = $this->proyecto('Proyecto Home', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->get(route('home'));

        $response->assertOk();
        $response->assertSee('Operativo');
        $response->assertSee('Rerportes');
        $response->assertDontSee('<span>Marketing</span>', false);
        $response->assertDontSee('<span>Administrativo</span>', false);
        $response->assertDontSee('<span>Agenda</span>', false);
        $response->assertDontSee('<span>Proformas</span>', false);
        $response->assertDontSee('<span>Sistema</span>', false);
    }

    public function test_home_operativo_no_muestra_rerportes(): void
    {
        $response = $this->actingAs($this->operativo())->get(route('home'));

        $response->assertOk();
        $response->assertSee('Operativo');
        $response->assertDontSee('Rerportes');
    }

    // ============================================================
    // j. Reporte de adquisiciones acotado al Cliente (S9: global propio).
    // ============================================================

    public function test_reporte_adquisiciones_global_con_proyecto_propio_como_cliente_200_con_totales(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repglobal');
        $asignado = $this->proyecto('Proyecto Reporte Global', $catalogo);
        $clienteCompleto = $this->cliente($asignado);

        $respuestaCompleto = $this->actingAs($clienteCompleto)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'global',
            'proyecto' => $asignado->id,
        ]);

        $respuestaCompleto->assertOk();
        $respuestaCompleto->assertJsonPath('success', true);
        $totalesCompleto = $respuestaCompleto->json('totales');
        $this->assertIsArray($totalesCompleto, 'El global propio debe traer totales.');
        foreach (['por_etapa', 'total_productos', 'subtotal', 'costos_indirectos', 'total_general', 'porcentaje'] as $clave) {
            $this->assertArrayHasKey($clave, $totalesCompleto, "Falta la clave de totales: {$clave}.");
        }

        $proyectoSub = $this->proyecto('Proyecto Reporte Global Sub', $catalogo);
        $clienteSub = $this->cliente($proyectoSub, 'X');

        $respuestaSub = $this->actingAs($clienteSub)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'global',
            'proyecto' => $proyectoSub->id,
            'subproyecto' => 'X',
        ]);

        $respuestaSub->assertOk();
        $respuestaSub->assertJsonPath('success', true);
        $totalesSub = $respuestaSub->json('totales');
        $this->assertIsArray($totalesSub, 'El global con subproyecto propio debe traer totales.');
        foreach (['por_etapa', 'total_productos', 'subtotal', 'costos_indirectos', 'total_general', 'porcentaje'] as $clave) {
            $this->assertArrayHasKey($clave, $totalesSub, "Falta la clave de totales: {$clave}.");
        }
    }

    public function test_reporte_adquisiciones_global_con_proyecto_ajeno_como_cliente_da_403(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repglobal.ajeno');
        $asignado = $this->proyecto('Proyecto Reporte Global Propio', $catalogo);
        $ajeno = $this->proyecto('Proyecto Reporte Global Ajeno', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'global',
            'proyecto' => $ajeno->id,
        ]);

        $response->assertForbidden();
        $response->assertJsonPath('success', false);
    }

    public function test_reporte_adquisiciones_global_sin_proyecto_como_cliente_da_403(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repglobal.sin');
        $asignado = $this->proyecto('Proyecto Reporte Global Sin Proyecto', $catalogo);
        $cliente = $this->cliente($asignado);

        foreach ([
            ['tipo_reporte' => 'global', 'proyecto' => 0],
            ['tipo_reporte' => 'global'],
        ] as $payload) {
            $response = $this->actingAs($cliente)->post('/reportes/visulizar-reporte-adquisiciones', $payload);

            $response->assertForbidden();
            $response->assertJsonPath('success', false);
            $this->assertStringContainsString(
                'proyectos',
                (string) $response->json('mensaje'),
                'Sin proyecto debe pedirle uno de sus proyectos asignados.'
            );
        }
    }

    public function test_reporte_adquisiciones_comparativo_como_cliente_da_403(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repcomparativo');
        $asignado = $this->proyecto('Proyecto Reporte Comparativo', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'comparativo',
            'proyecto' => $asignado->id,
        ]);

        $response->assertForbidden();
        $response->assertJsonPath('success', false);
        $this->assertStringContainsString(
            'comparativo',
            strtolower((string) $response->json('mensaje')),
            'El comparativo debe rechazarse con su mensaje propio.'
        );
    }

    public function test_reporte_adquisiciones_proyecto_no_asignado_como_cliente_da_403(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repajeno');
        $asignado = $this->proyecto('Proyecto Reporte Propio', $catalogo);
        $ajeno = $this->proyecto('Proyecto Reporte Ajeno', $catalogo);
        $cliente = $this->cliente($asignado);

        $this->actingAs($cliente)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'operativo',
            'proyecto' => $ajeno->id,
        ])->assertForbidden();
    }

    public function test_pagina_reporte_adquisiciones_como_cliente_no_ofrece_general(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.reppage');
        $asignado = $this->proyecto('Proyecto Pagina Reporte', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->get(route('reporte.adquisiciones'));

        $response->assertOk();
        $response->assertSee($asignado->nombre_proyecto);
        $response->assertDontSee('GENERAL');
    }

    // ============================================================
    // k. Índice de reportes: sólo Adquisiciones para el Cliente.
    // ============================================================

    public function test_indice_reportes_como_cliente_solo_muestra_adquisiciones(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repindex');
        $asignado = $this->proyecto('Proyecto Indice Reporte', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->get(route('reporte.index'));

        $response->assertOk();
        $response->assertSee('Adquisiciones');
        $response->assertDontSee('Gasolina');
        $response->assertDontSee('Solicitudes');
        $response->assertDontSee('<span>Caja</span>', false);
    }

    // ============================================================
    // Blindaje portal-clientes §4: Excel, filtros y bloques internos.
    // ============================================================

    public function test_excel_solo_interno_cliente_403_y_gerencial_pasa(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.excel');
        $asignado = $this->proyecto('Proyecto Excel Asignado', $catalogo);
        $tipo = $this->catalogo('servicios');
        $cliente = $this->cliente($asignado);

        // Alcance valido para el pivote (proyecto completo): el 403 del
        // Cliente solo puede venir de la regla del Excel, no del alcance.
        $payload = [
            'tipo_reporte' => 'operativo',
            'proyecto' => $asignado->id,
            'tipo' => $tipo->id,
        ];

        $this->actingAs($cliente)
            ->post(route('pdf.reporte.adquisiciones', 'excel'), $payload)
            ->assertForbidden();

        $respuestaGerencial = $this->actingAs($this->gerencial())
            ->post(route('pdf.reporte.adquisiciones', 'excel'), $payload);

        $this->assertNotSame(403, $respuestaGerencial->getStatusCode());
    }

    public function test_datos_filtro_cliente_y_gerencial_reciben_las_listas(): void
    {
        $categoriaProveedor = $this->catalogo('meteriales.herramientas');
        DB::table('proveedores')->insert([
            'categoria_proveedor_id' => $categoriaProveedor->id,
            'documento' => '80012345',
            'razon_social' => 'Proveedor de prueba',
            'direccion' => 'Calle de prueba',
        ]);
        $categoriaArticulo = $this->catalogo('tipo.adquisiciones.bienes');
        DB::table('articulos')->insert([
            'categoria_id' => $categoriaArticulo->id,
            'descripcion' => 'Articulo de prueba',
            'activo' => true,
        ]);

        $catalogo = $this->catalogo('acceso.cliente.filtro');
        $asignado = $this->proyecto('Proyecto Filtro Datos', $catalogo);
        $cliente = $this->cliente($asignado);
        $url = '/reportes/datos-filtro-reporte-adquisiciones?tipo=materiales_y_herramientas';

        $respuestaCliente = $this->actingAs($cliente)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get($url);

        $respuestaCliente->assertOk()->assertJson(['success' => true]);
        $respuestaCliente->assertJsonPath('result.subproyecto', null);
        $this->assertNotEmpty($respuestaCliente->json('result.proveedores'));
        $this->assertNotEmpty($respuestaCliente->json('result.productos'));
        $respuestaCliente->assertJsonPath('result.cargos', null);

        $respuestaGerencial = $this->actingAs($this->gerencial())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get($url);

        $respuestaGerencial->assertOk()->assertJson(['success' => true]);
        $this->assertNotEmpty($respuestaGerencial->json('result.proveedores'));
        $this->assertNotEmpty($respuestaGerencial->json('result.productos'));
    }

    public function test_pagina_reporte_oculta_bloques_internos_al_cliente(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.bloques');
        $asignado = $this->proyecto('Proyecto Bloques Asignado', $catalogo);
        $ajeno = $this->proyecto('Proyecto Bloques Ajeno', $catalogo);
        $cliente = $this->cliente($asignado);

        $respuestaCliente = $this->actingAs($cliente)->get(route('reporte.adquisiciones'));

        $respuestaCliente->assertOk();
        $respuestaCliente->assertSee('data-action="pdf"', false);
        $respuestaCliente->assertDontSee('data-action="excel"', false);
        $respuestaCliente->assertSee('Tipo reporte');
        $respuestaCliente->assertDontSee('Proyecto 2');
        $respuestaCliente->assertSee('Proveedores');
        $respuestaCliente->assertSee('Productos');
        $respuestaCliente->assertSee('Cargos');
        $respuestaCliente->assertSee('name="proveedor"', false);
        $respuestaCliente->assertSee('name="producto"', false);
        $respuestaCliente->assertSee('name="cargo"', false);

        $htmlCliente = $respuestaCliente->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="tipo_reporte"[^>]*>(.*?)<\/select>/s', $htmlCliente, $tipoCliente),
            'La pagina del cliente debe tener el select tipo_reporte.'
        );
        $this->assertStringContainsString('value="global"', $tipoCliente[0]);
        $this->assertStringContainsString('value="administrativo"', $tipoCliente[0]);
        $this->assertStringContainsString('value="operativo"', $tipoCliente[0]);
        $this->assertStringContainsString('Administrativo', $tipoCliente[1]);
        $this->assertStringContainsString('Operativo', $tipoCliente[1]);
        $this->assertStringContainsString('Global', $tipoCliente[1]);
        $this->assertStringNotContainsString('comparativo', strtolower($tipoCliente[0]));
        $this->assertMatchesRegularExpression(
            '/<option[^>]*value="global"[^>]*selected[^>]*>/i',
            $tipoCliente[0],
            'Global debe ser la opcion seleccionada del Cliente.'
        );

        $this->assertNotFalse(
            preg_match('/<select[^>]*name="proyecto"[^>]*>(.*?)<\/select>/s', $htmlCliente, $proyectoCliente),
            'La pagina del cliente debe tener el select proyecto.'
        );
        $this->assertStringContainsString('disabled', $proyectoCliente[0]);
        $this->assertStringContainsString($asignado->nombre_proyecto, $proyectoCliente[1]);
        $this->assertStringNotContainsString($ajeno->nombre_proyecto, $proyectoCliente[1]);
        $this->assertStringNotContainsString('GENERAL', $proyectoCliente[1]);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="proyecto"[^>]*value="' . $asignado->id . '"[^>]*>/',
            $htmlCliente,
            'La pagina del cliente debe fijar el proyecto con un hidden.'
        );
        $this->assertStringContainsString('type="hidden"', $htmlCliente);

        // Con un solo subproyecto asignado, el subproyecto tambien queda fijo.
        $proyectoSub = $this->proyecto('Proyecto Bloques Sub Fijo', $catalogo);
        $clienteSub = $this->cliente($proyectoSub, 'X');
        $respuestaSub = $this->actingAs($clienteSub)->get(route('reporte.adquisiciones'));
        $respuestaSub->assertOk();
        $htmlSub = $respuestaSub->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="subproyecto"[^>]*>(.*?)<\/select>/s', $htmlSub, $subCliente),
            'La pagina del cliente debe tener el select subproyecto.'
        );
        $this->assertStringContainsString('disabled', $subCliente[0]);
        $this->assertStringContainsString('X', $subCliente[1]);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="subproyecto"[^>]*value="X"[^>]*>/',
            $htmlSub,
            'La pagina del cliente debe fijar el subproyecto con un hidden.'
        );

        $respuestaGerencial = $this->actingAs($this->gerencial())->get(route('reporte.adquisiciones'));

        $respuestaGerencial->assertOk();
        $respuestaGerencial->assertSee('data-action="excel"', false);
        $respuestaGerencial->assertSee('Tipo reporte');
        $respuestaGerencial->assertSee('Proyecto 2');

        $htmlGerencial = $respuestaGerencial->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="tipo_reporte"[^>]*>(.*?)<\/select>/s', $htmlGerencial, $tipoGerencial),
            'La pagina gerencial debe tener el select tipo_reporte.'
        );
        $this->assertStringContainsString('Administrativo', $tipoGerencial[1]);
        $this->assertStringContainsString('Operativo', $tipoGerencial[1]);
        $this->assertStringContainsString('Global', $tipoGerencial[1]);
        $this->assertStringContainsString('Comparativo', $tipoGerencial[1]);
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="proyecto"[^>]*>/', $htmlGerencial, $proyectoGerencial),
            'La pagina gerencial debe tener el select proyecto.'
        );
        $this->assertStringNotContainsString('disabled', $proyectoGerencial[0]);
    }

    public function test_pagina_reporte_cliente_multi_proyecto_select_habilitado_sin_general(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.multipage');
        $proyectoA = $this->proyecto('Proyecto Multi Pagina A', $catalogo);
        $proyectoB = $this->proyecto('Proyecto Multi Pagina B', $catalogo);
        $ajeno = $this->proyecto('Proyecto Multi Pagina Ajeno', $catalogo);
        $cliente = $this->cliente($proyectoA);
        $cliente->proyectos()->attach($proyectoB->id, ['subproyecto' => '']);

        $response = $this->actingAs($cliente->fresh())->get(route('reporte.adquisiciones'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="proyecto"[^>]*>(.*?)<\/select>/s', $html, $proyectoSelect),
            'La pagina del cliente multi-proyecto debe tener el select proyecto.'
        );
        $this->assertStringNotContainsString('disabled', $proyectoSelect[0]);
        $this->assertStringContainsString($proyectoA->nombre_proyecto, $proyectoSelect[1]);
        $this->assertStringContainsString($proyectoB->nombre_proyecto, $proyectoSelect[1]);
        $this->assertStringNotContainsString($ajeno->nombre_proyecto, $proyectoSelect[1]);
        $this->assertStringNotContainsString('GENERAL', $proyectoSelect[1]);
    }

    // ============================================================
    // S12. Subproyecto precargado para el Cliente de proyecto completo.
    // ============================================================

    public function test_pagina_reporte_cliente_proyecto_completo_precarga_subproyectos(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.subfull');
        $etapa = $this->catalogo('acceso.cliente.subfull.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Sub Full', $catalogo);
        $otro = $this->proyecto('Proyecto Sub Full Ajeno', $catalogo);
        $autor = $this->gerencial();

        $this->adquisicionSubproyecto($proyecto, $etapa, $tipo, 'BLOQUE-A', $autor);
        $this->adquisicionSubproyecto($proyecto, $etapa, $tipo, 'BLOQUE-B', $autor);
        $this->adquisicionSubproyecto($otro, $etapa, $tipo, 'AJENO-Z', $autor);

        $cliente = $this->cliente($proyecto);

        $response = $this->actingAs($cliente)->get(route('reporte.adquisiciones'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="subproyecto"[^>]*>(.*?)<\/select>/s', $html, $subSelect),
            'La pagina del cliente debe tener el select subproyecto.'
        );
        $this->assertStringContainsString('BLOQUE-A', $subSelect[1]);
        $this->assertStringContainsString('BLOQUE-B', $subSelect[1]);
        $this->assertStringNotContainsString('AJENO-Z', $subSelect[1]);
    }

    public function test_pagina_reporte_cliente_subproyectos_limitados_solo_muestra_permitidos(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.sublimit');
        $etapa = $this->catalogo('acceso.cliente.sublimit.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Sub Limitado', $catalogo);
        $autor = $this->gerencial();

        $this->adquisicionSubproyecto($proyecto, $etapa, $tipo, 'BLOQUE-A', $autor);
        $this->adquisicionSubproyecto($proyecto, $etapa, $tipo, 'BLOQUE-B', $autor);
        $this->adquisicionSubproyecto($proyecto, $etapa, $tipo, 'BLOQUE-C', $autor);

        $cliente = $this->cliente($proyecto, 'BLOQUE-A');
        $cliente->proyectos()->attach($proyecto->id, ['subproyecto' => 'BLOQUE-B']);

        $response = $this->actingAs($cliente->fresh())->get(route('reporte.adquisiciones'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="subproyecto"[^>]*>(.*?)<\/select>/s', $html, $subSelect),
            'La pagina del cliente debe tener el select subproyecto.'
        );
        $this->assertStringContainsString('BLOQUE-A', $subSelect[1]);
        $this->assertStringContainsString('BLOQUE-B', $subSelect[1]);
        $this->assertStringNotContainsString('BLOQUE-C', $subSelect[1]);
    }

    public function test_pagina_reporte_cliente_un_solo_subproyecto_queda_fijo(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.subunico');
        $proyecto = $this->proyecto('Proyecto Sub Unico Fijo', $catalogo);
        $cliente = $this->cliente($proyecto, 'UNICO-X');

        $response = $this->actingAs($cliente)->get(route('reporte.adquisiciones'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="subproyecto"[^>]*>(.*?)<\/select>/s', $html, $subSelect),
            'La pagina del cliente debe tener el select subproyecto.'
        );
        $this->assertStringContainsString('disabled', $subSelect[0]);
        $this->assertStringContainsString('UNICO-X', $subSelect[1]);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="subproyecto"[^>]*value="UNICO-X"[^>]*>/',
            $html,
            'La pagina del cliente debe fijar el subproyecto con un hidden.'
        );
    }

    public function test_pagina_reporte_gerencial_subproyecto_habilitado(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.subgerencial');
        $this->proyecto('Proyecto Sub Gerencial', $catalogo);

        $response = $this->actingAs($this->gerencial())->get(route('reporte.adquisiciones'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertNotFalse(
            preg_match('/<select[^>]*name="subproyecto"[^>]*>/', $html, $subSelect),
            'La pagina gerencial debe tener el select subproyecto.'
        );
        $this->assertStringNotContainsString('disabled', $subSelect[0]);
    }

    // ============================================================
    // S12. Variantes ofrecidas al Cliente (alcance por proyecto/subproyecto).
    // ============================================================

    public function test_reporte_adquisiciones_operativo_como_cliente_con_subproyecto_200(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repop');
        $etapa = $this->catalogo('acceso.cliente.repop.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Reporte Operativo', $catalogo);
        $autor = $this->gerencial();
        $cliente = $this->cliente($proyecto, 'OP-SUB');

        $this->adquisicionSubproyecto($proyecto, $etapa, $tipo, 'OP-SUB', $autor, 'operativo');

        $response = $this->actingAs($cliente)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'operativo',
            'proyecto' => $proyecto->id,
            'tipo' => $tipo->id,
            'subproyecto' => 'OP-SUB',
        ]);

        $this->assertNotSame(403, $response->getStatusCode());
        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_reporte_adquisiciones_administrativo_como_cliente_con_subproyecto_no_403(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repadm');
        $etapa = $this->catalogo('acceso.cliente.repadm.etapa');
        $tipo = $this->catalogo('servicios');
        $proyecto = $this->proyecto('Proyecto Reporte Administrativo', $catalogo);
        $autor = $this->gerencial();
        $cliente = $this->cliente($proyecto, 'ADM-SUB');

        $this->adquisicionSubproyecto($proyecto, $etapa, $tipo, 'ADM-SUB', $autor, 'administrativo');

        $response = $this->actingAs($cliente)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'administrativo',
            'proyecto' => $proyecto->id,
            'tipo' => $tipo->id,
            'subproyecto' => 'ADM-SUB',
        ]);

        $this->assertNotSame(403, $response->getStatusCode());
        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_reporte_adquisiciones_comparativo_como_cliente_mensaje_exacto(): void
    {
        $catalogo = $this->catalogo('acceso.cliente.repcomp.exacto');
        $asignado = $this->proyecto('Proyecto Reporte Comparativo Exacto', $catalogo);
        $cliente = $this->cliente($asignado);

        $response = $this->actingAs($cliente)->post('/reportes/visulizar-reporte-adquisiciones', [
            'tipo_reporte' => 'comparativo',
            'proyecto' => $asignado->id,
        ]);

        $response->assertForbidden();
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('mensaje', 'El reporte comparativo no está disponible para su perfil.');
    }
}
