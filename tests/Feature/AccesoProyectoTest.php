<?php

namespace Tests\Feature;

use App\Models\CatalogoDato;
use App\Models\ManoObra;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Contrato del middleware `acceso.proyecto`.
 *
 * Resuelve el parametro `proyecto` de la ruta a un modelo real antes de
 * consultar la policy, asi que las acciones que no type-hintean el modelo
 * (todo el grupo de adquisiciones/presupuesto/cronograma) autorizan igual
 * para los perfiles internos y siguen bloqueando al Cliente.
 */
class AccesoProyectoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\PermissionTableSeeder::class);
        $this->seed(\Database\Seeders\RoleTableSeeder::class);
    }

    private static int $seq = 0;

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

    private function gerencial(): User
    {
        $tag = $this->tag('gerencial_acceso');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole('Gerencial');

        return $user;
    }

    private function cliente(Proyecto $asignado): User
    {
        $tag = $this->tag('cliente_acceso');
        $user = User::factory()->create(['usuario' => $tag, 'correo' => $tag.'@example.test']);
        $user->assignRole('Cliente');
        $user->proyectos()->attach($asignado->id, ['subproyecto' => '']);

        return $user;
    }

    private function escenario(): array
    {
        $catalogo = $this->catalogo('acceso.proyecto.catalogo');
        $etapa = $this->catalogo('acceso.proyecto.etapa');
        $tipoEtapa = $this->catalogo('acceso.proyecto.tipo.etapa');
        $asignado = $this->proyecto('Proyecto Acceso Asignado', $catalogo);
        $ajeno = $this->proyecto('Proyecto Acceso Ajeno', $catalogo);
        $gerencial = $this->gerencial();
        $manoObra = ManoObra::create([
            'semana' => 1,
            'fecha_inicio' => '2025-01-06',
            'fecha_fin' => '2025-01-11',
            'proyecto_id' => $asignado->id,
            'etapa_id' => $etapa->id,
            'tipo_etapa_id' => $tipoEtapa->id,
            'usuario_id' => $gerencial->id,
            'subproyecto' => '',
        ]);

        return [$catalogo, $etapa, $tipoEtapa, $asignado, $ajeno, $gerencial, $manoObra];
    }

    private function storeUrl(Proyecto $proyecto, CatalogoDato $catalogo, CatalogoDato $etapa, CatalogoDato $tipoEtapa, ManoObra $manoObra): string
    {
        return route('proyecto.adquisiciones.mano.obra.store', [
            'tipo' => 'proyectos-propios',
            'tipo_id' => $catalogo->id,
            'proyecto' => $proyecto->id,
            'tipo_adquisicion' => $etapa->id,
            'tipo_etapa' => $tipoEtapa->id,
            'mano_obra' => $manoObra->id,
        ]);
    }

    public function test_gerencial_no_recibe_403_en_escritura_sin_type_hint(): void
    {
        [$catalogo, $etapa, $tipoEtapa, $asignado, , $gerencial, $manoObra] = $this->escenario();

        // ManoObraController@store solo recibe Request: pinnea que el
        // middleware resuelve el proyecto aunque no haya type-hint.
        // Con payload vacio el controlador redirige (302), nunca 403.
        $response = $this->actingAs($gerencial)->post(
            $this->storeUrl($asignado, $catalogo, $etapa, $tipoEtapa, $manoObra),
            []
        );

        $this->assertNotSame(403, $response->getStatusCode());
    }

    public function test_cliente_recibe_403_en_escritura_aunque_sea_su_proyecto(): void
    {
        [$catalogo, $etapa, $tipoEtapa, $asignado, , , $manoObra] = $this->escenario();
        $cliente = $this->cliente($asignado);

        $this->actingAs($cliente)->post(
            $this->storeUrl($asignado, $catalogo, $etapa, $tipoEtapa, $manoObra),
            []
        )->assertForbidden();
    }

    public function test_cliente_solo_abre_adquisiciones_de_su_propio_proyecto(): void
    {
        [$catalogo, $etapa, , $asignado, $ajeno] = $this->escenario();
        $cliente = $this->cliente($asignado);

        $propia = route('proyecto.adquisiciones.tipo', [
            'tipo' => 'proyectos-propios',
            'tipo_id' => $catalogo->id,
            'proyecto' => $asignado->id,
            'tipo_adquisicion' => $etapa->id,
        ]);
        $ajena = route('proyecto.adquisiciones.tipo', [
            'tipo' => 'proyectos-propios',
            'tipo_id' => $catalogo->id,
            'proyecto' => $ajeno->id,
            'tipo_adquisicion' => $etapa->id,
        ]);

        // S5: Adquisiciones ya no es del Cliente (sólo Cronograma Valorado).
        $this->actingAs($cliente)->get($propia)->assertForbidden();
        $this->actingAs($cliente)->get($ajena)->assertForbidden();
    }
}
