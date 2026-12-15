<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\CatalogoDato;
use App\Models\Contratista;
use App\Models\DetalleContratista;
use App\Models\PagoOrdenTrabajoContratista;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Buscador de Administrativo > Contratistas: las filas que devuelve el ajax
 * tienen que conservar las mismas columnas que la tabla de cada pestaña
 * (proyecto y, en Pendientes, subproyecto incluidos).
 */
class BuscarOrdenTrabajoColumnasTest extends TestCase
{
    use RefreshDatabase;

    private Proyecto $proyecto;

    private Articulo $articulo;

    private Proveedor $proveedor;

    private int $contextoUserId;

    private CatalogoDato $etapa;

    private CatalogoDato $tipoEtapa;

    private CatalogoDato $unidadMedida;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\PermissionTableSeeder::class);
        $this->seed(\Database\Seeders\RoleTableSeeder::class);

        $catalogo = CatalogoDato::create(['descripcion' => 'Catalogo buscador', 'slug' => 'catalogo-buscador-contratistas', 'activo' => true]);
        $this->etapa = CatalogoDato::create(['descripcion' => 'Etapa buscador', 'slug' => 'etapa-buscador-contratistas', 'activo' => true]);
        $this->tipoEtapa = CatalogoDato::create(['descripcion' => 'Tipo etapa buscador', 'slug' => 'tipo-etapa-buscador-contratistas', 'activo' => true]);
        $this->unidadMedida = CatalogoDato::create(['descripcion' => 'Unidad buscador', 'slug' => 'unidad-buscador-contratistas', 'activo' => true]);
        $categoriaArticulo = CatalogoDato::create(['descripcion' => 'Categoria articulo buscador', 'slug' => 'categoria-articulo-buscador-contratistas', 'activo' => true]);
        $categoriaProveedor = CatalogoDato::create(['descripcion' => 'Categoria proveedor buscador', 'slug' => 'categoria-proveedor-buscador-contratistas', 'activo' => true]);

        $estadoContratista = new CatalogoDato(['descripcion' => 'Estado contratista buscador', 'slug' => 'estado-contratista-buscador', 'activo' => true]);
        $estadoContratista->id = 38;
        $estadoContratista->save();

        $this->contextoUserId = User::factory()->create(['usuario' => 'contexto_buscador', 'correo' => 'contexto-buscador@example.test'])->id;

        $this->proyecto = Proyecto::create([
            'catalogo_proyecto_id' => $catalogo->id,
            'nombre_proyecto' => 'Proyecto Buscador Alfa',
            'nombre_propietario' => 'Propietario buscador',
            'telefono' => '0999999999',
            'correo' => 'buscador@example.test',
            'tipo_proyecto_id' => $catalogo->id,
            'portada' => 'portada.jpg',
            'estado_id' => $catalogo->id,
        ]);

        $this->articulo = Articulo::create([
            'categoria_id' => $categoriaArticulo->id,
            'codigo' => 'ART-BUSCADOR',
            'descripcion' => 'Rubro Buscador',
            'valor_unitario' => 100,
            'activo' => true,
        ]);

        $this->proveedor = Proveedor::create([
            'categoria_proveedor_id' => $categoriaProveedor->id,
            'documento' => '0999999999111',
            'razon_social' => 'Contratista Buscador SA',
            'direccion' => 'Direccion buscador',
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['usuario' => 'admin_buscador_'.uniqid(), 'correo' => uniqid().'@example.test']);
        $user->assignRole('Administrador');

        return $user;
    }

    private function orden(?string $subproyecto, float $cantidad = 10): Contratista
    {
        $orden = Contratista::create([
            'fecha' => '2026-10-01',
            'plazo_semanas' => 4,
            'proveedor_id' => $this->proveedor->id,
            'articulo_id' => $this->articulo->id,
            'proyecto_id' => $this->proyecto->id,
            'etapa_id' => $this->etapa->id,
            'tipo_etapa_id' => $this->tipoEtapa->id,
            'usuario_id' => $this->contextoUserId,
            'estado_id' => 38,
            'numero_casas' => 1,
            'subproyecto' => $subproyecto,
        ]);

        DetalleContratista::create([
            'contratista_id' => $orden->id,
            'articulo_id' => $this->articulo->id,
            'cantidad' => $cantidad,
            'unidad_medida_id' => $this->unidadMedida->id,
            'valor_unitario' => 100,
            'costo_indirecto' => 0,
        ]);

        return $orden;
    }

    /** @return list<string> filas <tr> del HTML devuelto */
    private function filas(string $html): array
    {
        preg_match_all('/<tr[^>]*>(.*?)<\/tr>/s', $html, $m);

        return $m[1];
    }

    private function celdas(string $fila): array
    {
        preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $fila, $m);

        return array_map(fn ($c) => trim(strip_tags($c)), $m[1]);
    }

    public function test_busqueda_en_pendientes_conserva_proyecto_y_subproyecto(): void
    {
        $orden = $this->orden('Subproyecto Buscador Uno');

        $response = $this->actingAs($this->admin())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/administrativo/buscar-orden-trabajo?' . http_build_query([
                'buscar' => 'Contratista Buscador',
                'tipo' => 'proceso',
            ]));

        $response->assertOk();
        $filas = $this->filas($response->getContent());
        $this->assertCount(1, $filas);

        $celdas = $this->celdas($filas[0]);
        $this->assertCount(9, $celdas, 'La tabla de Pendientes tiene 9 columnas');
        $this->assertSame('Proyecto Buscador Alfa', $celdas[1]);
        $this->assertSame('Subproyecto Buscador Uno', $celdas[2]);
        $this->assertStringContainsString('Contratista Buscador SA', $celdas[3]);
        $this->assertStringContainsString('Rubro Buscador', $celdas[4]);
        $this->assertSame('$ ' . number_format(1000, 4), $celdas[5]);
        $this->assertSame('$ ' . number_format(0, 4), $celdas[6]);
        $this->assertSame('$ ' . number_format(1000, 4), $celdas[7]);
        $this->assertStringContainsString('id="' . $orden->id . '"', $response->getContent());
    }

    public function test_busqueda_en_pendientes_sin_subproyecto_muestra_guiones(): void
    {
        $this->orden(null);

        $response = $this->actingAs($this->admin())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/administrativo/buscar-orden-trabajo?' . http_build_query([
                'buscar' => 'Contratista Buscador',
                'tipo' => 'proceso',
            ]));

        $celdas = $this->celdas($this->filas($response->getContent())[0]);
        $this->assertSame('---', $celdas[2]);
    }

    public function test_busqueda_en_completas_conserva_proyecto_y_columnas_de_su_tabla(): void
    {
        $orden = $this->orden(null);
        PagoOrdenTrabajoContratista::create([
            'fecha' => '2026-10-10',
            'contratista_id' => $orden->id,
            'tipo_pago' => 'AVANCE',
            'forma_pago' => 'EFECTIVO',
            'valor' => 1000,
            'detalle' => 'Pago total',
            'pagado' => true,
        ]);

        $response = $this->actingAs($this->admin())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/administrativo/buscar-orden-trabajo?' . http_build_query([
                'buscar' => 'Contratista Buscador',
                'tipo' => 'pagado',
            ]));

        $response->assertOk();
        $filas = $this->filas($response->getContent());
        $this->assertCount(1, $filas);

        $celdas = $this->celdas($filas[0]);
        $this->assertCount(8, $celdas, 'La tabla de Completas tiene 8 columnas');
        $this->assertSame('Proyecto Buscador Alfa', $celdas[1]);
        $this->assertStringContainsString('Contratista Buscador SA', $celdas[2]);
        $this->assertStringContainsString('Rubro Buscador', $celdas[3]);
    }
}
