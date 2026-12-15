<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\ManoObra;
use App\Models\Proyecto;
use App\Models\Proveedor;
use App\Models\Adquisicion;
use App\Models\AdquisicionDetalle;
use App\Models\Contratista;
use App\Models\CatalogoDato;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\DiccionarioPalabra;
use App\Models\MovimientoCaja;
use App\Models\ReposicionTiempo;
use App\Models\RevisionCaja;
use App\Models\Solicitud;
use App\Models\User;
use Carbon\Carbon;
use App\Http\Controllers\Concerns\GuardaRevisionCaja;
use App\Support\ReporteAdquisicionesCliente;

class ReporteriaController extends Controller
{
    use GuardaRevisionCaja;

    protected function modeloRevisionCaja(): string
    {
        return RevisionCaja::class;
    }

    public function index(Request $request)
    {
        $title_page = 'Reportes';
        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Reportes', 'url' => '']
        ];

        return view('reportes.index', compact('title_page', 'breadcrumbs'));
    }

    public function reporteAdquisiciones()
    {
        $title_page = 'Reportes Adquisiciones';
        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Reportes', 'url' => route('reporte.index')],
            ['name' => 'Adquisiciones', 'url' => ''],
        ];

        $proyectos = Proyecto::orderBy('nombre_proyecto', 'asc');

        // El perfil Cliente sólo ve sus proyectos y no tiene el agregado GENERAL.
        $es_cliente = auth()->user()->esCliente();
        if ($es_cliente) {
            $proyectos->whereIn('id', auth()->user()->proyectosPermitidos());
        }

        $proyectos = $proyectos->pluck('nombre_proyecto', 'id')->prepend('', '')->toArray();
        if (! $es_cliente) {
            $proyectos['0'] = 'GENERAL'; // Añadir el nuevo elemento al final
        }
        $proyectos = collect($proyectos); // Convertir nuevamente a colección si es necesario

        // Si el cliente tiene un solo proyecto (y un solo subproyecto), no elige: se fija.
        $proyecto_fijo = null;
        $subproyecto_fijo = null;
        $subproyectos_select = [];
        if ($es_cliente) {
            $permitidos = auth()->user()->proyectosPermitidos();

            if (count($permitidos) === 1) {
                $proyecto_fijo = [
                    'id' => $permitidos[0],
                    'nombre' => Proyecto::whereKey($permitidos[0])->value('nombre_proyecto'),
                ];

                $completo = auth()->user()->tieneAccesoProyectoCompleto($permitidos[0]);

                if (! $completo) {
                    $subproyectos = auth()->user()->subproyectosPermitidos($permitidos[0]);
                    $subproyecto_fijo = count($subproyectos) === 1 ? $subproyectos[0] : null;
                }

                // El proyecto llega como hidden: el ajax de subproyectos no se dispara,
                // así que las opciones se cargan ya en el servidor.
                $subproyectos_select = $completo
                    ? Proyecto::whereKey($permitidos[0])->first()->subproyectos_unicos->except([''])->all()
                    : array_combine(
                        auth()->user()->subproyectosPermitidos($permitidos[0]),
                        auth()->user()->subproyectosPermitidos($permitidos[0])
                    );
            }
        }

        //$proyectos = Proyecto::pluck('nombre_proyecto', 'id')->prepend('', '');
        $etapas = CatalogoDato::getChildrenCatalogo('menu.adquisiciones')->pluck('descripcion', 'id')->prepend('', '');
        $tipoAdquisiciones = CatalogoDato::getChildrenCatalogo('proveedor')->where('slug', '!=', 'profecionales')->pluck('descripcion', 'id')->prepend('', '');
        $necesidades = DiccionarioPalabra::pluck('palabra', 'palabra')->prepend('', '');
        $tipoCostos = getTipoCostosProyecto();

        return view('reportes.adquisiciones', compact('title_page', 'breadcrumbs', 'proyectos', 'etapas', 'tipoAdquisiciones', 'necesidades', 'tipoCostos', 'proyecto_fijo', 'subproyecto_fijo', 'subproyectos_select'));
    }

    public function filtroReportesAdquisiciones(Request $request)
    {
        if ($request->ajax()) {
            $tipo = $request->input('tipo');
            $result = ['subproyecto' => null, 'proveedores' => null, 'productos' => null, 'cargos' => null];

            $tipo_proveedor = $tipo == 'materiales_y_herramientas' ? 'meteriales.herramientas' : ($tipo == 'servicios' ? 'servicios' : ($tipo == 'contratistas' ? 'contratista' : ($tipo == 'mano_de_obra' ? 'mano.obra' : '')));

            /// Obtener los proveedores segun la categoria
            $proveedoresCollection = Proveedor::whereHas('categoria_proveedor', function ($query) use ($tipo_proveedor) {
                $query->where('slug', $tipo_proveedor);
            })
                ->get(['id', 'razon_social', 'nombres', 'apellidos']);
            $proveedores = $proveedoresCollection->sortBy('nombre_proveedor')->values();

            if ($tipo == 'materiales_y_herramientas' || $tipo == 'servicios' || $tipo == 'contratistas') {
                $result['proveedores'] = $proveedores;
                if ($tipo != 'contratistas') {
                    $productos = Articulo::where('activo', true)->whereHas('categoria_articulo', function ($query) use ($tipo) {
                        $query->where('slug', $tipo == 'materiales_y_herramientas' ? 'tipo.adquisiciones.bienes' : 'tipo.adquisiciones.servicios');
                    })->orderby('descripcion', 'asc')->get(['id', 'descripcion']);
                    $result['productos'] = $productos;
                }
            } elseif ($tipo == 'mano_de_obra') {
                $cargos = Articulo::where('activo', true)->whereHas('categoria_articulo', function ($query) {
                    $query->where('slug', 'tipo.adquisiciones.servicios');
                })->orderBy('descripcion', 'asc')->get(['id', 'descripcion']);
                $result['cargos'] = $cargos;
            }

            return response()->json([
                'success' => true,
                'result' => $result,
            ]);
        }
    }

    public function filtroSubProyectosAdquisiciones(Request $request)
    {
        if ($request->ajax()) {
            $proyectoId = $request->proyecto;
            $user = auth()->user();

            // Un cliente externo no puede espiar los subproyectos de otro proyecto.
            if ($user->esCliente() && ! in_array((int) $proyectoId, $user->proyectosPermitidos(), true)) {
                return response()->json([
                    'success' => true,
                    'subproyectos' => collect()->prepend('', ''),
                ]);
            }
            // El JS manda los dos ids en el path (subproyectos/{proyecto}/{tipo}) y
            // input() no ve los parametros de ruta: con input('tipo') la rama por
            // tipo nunca corria y el desplegable ignoraba el tipo elegido.
            $tipoId = $request->route('tipo');
            $result = [];
            if ($tipoId) {
                $tipo = CatalogoDato::find($tipoId);

                if (!$tipo) {
                    return response()->json([
                        'success' => false,
                        'mensaje' => 'El tipo de adquisición seleccionado no es válido.',
                    ]);
                }

                if ($tipo->slug == 'contratista') {
                    // Los contratistas se buscan por proyecto_id: proveedor_id es el
                    // proveedor de la orden y nunca coincide con un id de proyecto.
                    $subproyecto = Contratista::where('proyecto_id', $proyectoId)->where('subproyecto', '!=', null)
                        ->pluck('subproyecto', 'subproyecto')->prepend('', '');
                } elseif ($tipo->slug == 'mano.obra') {
                    $subproyecto = ManoObra::where('proyecto_id', $proyectoId)->where('subproyecto', '!=', null)
                        ->pluck('subproyecto', 'subproyecto')->prepend('', '');
                } else {
                    $subproyecto = Adquisicion::where('proyecto_id', $proyectoId)
                        ->where('tipo_etapa_id', $tipo->id)->where('subproyecto', '!=', null)
                        ->pluck('subproyecto', 'subproyecto')->prepend('', '');
                }
            } else {
                $proyecto = Proyecto::with(['adquisiciones', 'mano_obra', 'contratista'])->find($proyectoId);

                if (!$proyecto) {
                    return response()->json([
                        'success' => true,
                        'subproyectos' => collect()->prepend('', ''),
                    ]);
                }

                $subproyectos = collect();

                // Adquisiciones
                $subproyectos = $subproyectos->merge(
                    $proyecto->adquisiciones->whereNotNull('subproyecto')->pluck('subproyecto')
                );

                // Mano de Obra
                $subproyectos = $subproyectos->merge(
                    $proyecto->mano_obra->whereNotNull('subproyecto')->pluck('subproyecto')
                );

                // Contratistas
                $subproyectos = $subproyectos->merge(
                    $proyecto->contratista->whereNotNull('subproyecto')->pluck('subproyecto')
                );

                // Eliminar duplicados y reindexar
                $subproyectos = $subproyectos->unique()->values();

                // Si quieres un pluck tipo ['subproyecto' => 'subproyecto']
                $subproyecto = $subproyectos->mapWithKeys(function ($item) {
                    return [$item => $item];
                })->prepend('', '');
            }

            // El perfil Cliente sólo elige entre los subproyectos que tiene asignados.
            if ($user->esCliente() && ! $user->tieneAccesoProyectoCompleto((int) $proyectoId)) {
                $permitidos = $user->subproyectosPermitidos((int) $proyectoId);
                $subproyecto = collect($subproyecto)
                    ->filter(function ($etiqueta, $valor) use ($permitidos) {
                        return in_array($valor, $permitidos, true);
                    })
                    ->prepend('', '');
            }

            return response()->json([
                'success' => true,
                'subproyectos' => $subproyecto,
            ]);
        }
    }
    /**
     * Método para visualizar el reporte de adquisiciones
     * @return \Illuminate\Http\Response
     */
    public function visualizarReporteAdquisiciones(Request $request)
    {
        $user = auth()->user();
        ReporteAdquisicionesCliente::normalizar($user, $request);

        if ($motivo = ReporteAdquisicionesCliente::motivoDeRechazo($user, $request)) {
            return response()->json([
                'success' => false,
                'mensaje' => $motivo,
            ], 403);
        }

        try {
            $tipo = $request->input('tipo');
            $tipo_reporte = $request->input('tipo_reporte');
            $totales = null;

            if ($tipo_reporte == 'global') {
                $query = Adquisicion::reporteGlobalAdquisiciones($request);

                // El desglose por etapa y el pie salen del servidor: el preview
                // los muestra y deja de recorrer las filas por su cuenta.
                $totales = Adquisicion::totalesReporteGlobal(
                    $query,
                    (float) $request->input('costos_indirectos', 0)
                );

                return response()->json([
                    'success' => true,
                    'result' => $query,
                    'totales' => $totales,
                ]);
            } elseif ($tipo_reporte == 'comparativo') {
                $query = Adquisicion::reporteComparativoAdquisiciones($request);
                if (isset($query['error'])) {
                    return response()->json([
                        'success' => false,
                        'mensaje' => 'Error al generar el reporte: ' . $query['error'],
                    ]);
                }
            } else {
                $tipoAdquisisicon = CatalogoDato::find($tipo);

                if (!$tipoAdquisisicon) {
                    return response()->json([
                        'success' => false,
                        'mensaje' => 'El tipo de adquisición seleccionado no es válido.',
                    ]);
                }

                if ($tipoAdquisisicon->slug == 'meteriales.herramientas' || $tipoAdquisisicon->slug == 'servicios') {
                    $query = Adquisicion::dataReporteAdquisiciones($request);
                    $query = $query->map(function ($item) {
                        $item['factura_url'] = $item['adquisicion']->urlFactura();

                        return $item;
                    });
                } elseif ($tipoAdquisisicon->slug == 'contratista') {
                    $query = Contratista::filtroContratista($request);
                } else {
                    $query = ManoObra::filtroManoObra($request);
                }

                // Una sola fuente: el PDF y el Excel leen esta misma funcion,
                // asi que el preview no vuelve a sumar en el navegador.
                $totales = Adquisicion::totalesReporteAdquisiciones($query);
            }

            $respuesta = [
                'success' => true,
                'result' => $query,
            ];

            if ($totales !== null) {
                $respuesta['totales'] = $totales;
            }

            return response()->json($respuesta);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error al generar el reporte: ' . $th->getMessage(),
                'error' => $th->getLine(),
            ]);
        }
    }

    /**
     * Método para visualizar el reporte de adquisiciones de gasolina camioneta
     * @return \Illuminate\Http\Response
     */
    public function reporteGasolinaCamioneta()
    {
        $title_page = 'Reporte Gasolina Camioneta';
        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Reportes', 'url' => route('reporte.index')],
            ['name' => 'Gasolina Camioneta', 'url' => ''],
        ];

        $proyectos = Proyecto::orderBy('nombre_proyecto', 'asc')->pluck('nombre_proyecto', 'id')->prepend('', '');
        $proyectos = $proyectos->toArray(); // Convertir a array
        $proyectos['0'] = 'GENERAL'; // Añadir el nuevo elemento al final
        $proyectos = collect($proyectos); // Convertir nuevamente a colección si es necesario

        $necesidades = DiccionarioPalabra::pluck('palabra', 'palabra')->prepend('', '');

        return view('reportes.gasolina_camioneta', compact('title_page', 'breadcrumbs', 'proyectos', 'necesidades'));
    }

    public function visualizarReporteGasolinaCamioneta(Request $request)
    {
        try {

            $result = Adquisicion::reporteGasolinaCamioneta($request);
            // return $result;
            return response()->json([
                'success' => true,
                'result' => $result,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error al generar el reporte: ' . $th->getMessage(),
                'error' => $th->getLine(),
            ]);
        }
    }


    public function reporteAusenciasReposiciones()
    {
        $title_page = 'Reporte Solicitudes';
        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Reportes', 'url' => route('reporte.index')],
            ['name' => 'solicitudes', 'url' => ''],
        ];

        $tipo_solicitudes = CatalogoDato::getChildrenCatalogo('tipo.solicitudes')->pluck('descripcion', 'id')->prepend('', '');
        $tipo_solicitudes = $tipo_solicitudes->toArray(); // Convertir a array
        $tipo_solicitudes['reposiciones_global'] = 'reposiciones global';
        $tipo_solicitudes['reposiciones_detallado'] = 'reposiciones detallado';
        $tipo_solicitudes = collect($tipo_solicitudes); // Convertir nuevamente a colección si es necesario
        $estados = CatalogoDato::getChildrenCatalogo('estados.solicitud')->pluck('descripcion', 'id')->prepend('', '');

        return view('reportes.eventaulidad_reposicion', compact('title_page', 'breadcrumbs', 'tipo_solicitudes', 'estados'));
    }

    public function visualizarSolicitudes(Request $request)
    {
        try {
            $tipo_solicitud = $request->input('tipo_solicitud');
            if ($tipo_solicitud != 'reposiciones_global' && $tipo_solicitud != 'reposiciones_detallado') {
                $query = Solicitud::dataReporteSolicitudes($request);
            } else {
                $query = ReposicionTiempo::getTotalReposiciones($request);
            }
            // return $result;
            return response()->json([
                'success' => true,
                'result' => $query,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error al generar el reporte: ' . $th->getMessage(),
                'error' => $th->getLine(),
            ]);
        }
    }

    //** Reporte de caja (Flujo de efectivo) */
    public function reporteCaja()
    {
        $title_page = 'Reporte Caja';
        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Reportes', 'url' => route('reporte.index')],
            ['name' => 'Caja', 'url' => ''],
        ];

        $ultima_revision_caja = RevisionCaja::latest()->first();


        return view('reportes.caja', compact('title_page', 'breadcrumbs', 'ultima_revision_caja'));
    }

    public function visualizarReporteCaja(Request $request)
    {
        try {
            $query = MovimientoCaja::dataReporteCaja($request);
            // return $result;
            return response()->json([
                'success' => true,
                'result' => $query,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error al generar el reporte: ' . $th->getMessage(),
                'error' => $th->getLine(),
            ]);
        }
    }

    /**
     * Obtener el detalle de materiales, servicios, contratistas cuando se hace clic en un elemento.
     * petición AJAX.
     */
    public function obtenerDetalle(Request $request)
    {
        $user = auth()->user();
        ReporteAdquisicionesCliente::normalizar($user, $request);

        if (! ReporteAdquisicionesCliente::permite($user, $request)) {
            return response()->json([
                'success' => false,
                'mensaje' => 'El detalle solicitado está fuera de los proyectos asignados al usuario.',
            ], 403);
        }

        try {
            $tipo_detalle = $request->input('tipo_detalle');

            $query = [];
            $html = '';
            switch ($tipo_detalle) {
                case 'contratista':
                    $query = Contratista::filtroContratista($request);
                    $html = $this->htmlContratista($query);
                    break;
                // Agregar más casos según sea necesario
                case 'materiales':
                    $query = Adquisicion::dataReporteAdquisiciones($request);
                    $html = $this->htmladquisiciones($query);
                    break;
                case 'servicios':
                    $query = Adquisicion::dataReporteAdquisiciones($request);
                    $html = $this->htmladquisiciones($query);
                    break;
            }

            return response()->json([
                'success' => true,
                'result' => $html,
                'data' => $query,
            ]);
        } catch (\Throwable $th) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error al obtener el detalle: ' . $th->getMessage(),
                'error' => $th->getLine(),
            ]);
        }
    }

    private function htmlContratista($query)
    {
        $html = '<div class="table-responsive">';
        $html .= '<table class="table table-bordered table-striped table-sm">';
        $html .= '<thead><tr><th>Orden Nro.</th><th>Subproyecto</th><th>Etapa</th><th>Tipo</th><th>Valor contratado</th><th>Avances</th><th>Saldo</th></tr></thead>';
        $html .= '<tbody>';
        foreach ($query as $item) {
            $html .= '<tr>';
            $html .= '<td class="align-middle"><a href="' . route('pdf.orden.trabajo.contratista', $item['contratista']->id) . '" class="text-dark" target="_blank">' . numeroOrden($item['contratista'], false) . '</a></td>';
            $html .= '<td class="align-middle">' . ($item['contratista']->subproyecto ?? '') . '</td>';
            $html .= '<td class="align-middle">' . ($item['contratista']->etapa->descripcion ?? '') . '</td>';
            $html .= '<td class="align-middle">' . ($item['contratista']->tipo_etapa->descripcion ?? '') . '</td>';
            $html .= '<td class="align-middle">$ ' . number_format($item['contratista']->total_contratistas, 2) . '</td>';
            $html .= '<td class="align-middle">$ ' . number_format($item['contratista']->pagos_contratistas, 2) . '</td>';
            $html .= '<td class="align-middle">$ ' . number_format($item['contratista']->total_contratistas - $item['contratista']->pagos_contratistas, 2) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';

        return $html;
    }

    private function htmladquisiciones($query)
    {
        $html = '<div class="table-responsive">';
        $html .= '<table class="table table-bordered table-striped table-sm">';
        $html .= '<thead><tr><th>Orden Nro.</th><th>Fecha Pedido</th><th>Subproyecto</th><th>Etapa</th><th>Tipo</th><th>Estado</th><th>Factura</th></tr></thead>';
        $html .= '<tbody>';
        foreach ($query as $item) {
            $adquisicion = $item['adquisicion'];
            $html .= '<tr>';
            $html .= '<td class="align-middle"><a href="' . route('pdf.recepcion', $adquisicion->id) . '" class="text-dark" target="_blank">' . numeroOrden($adquisicion, false) . '</a></td>';
            $html .= '<td class="align-middle">' . (date('d-m-Y', strtotime($adquisicion->fecha)) ?? '') . '</td>';
            $html .= '<td class="align-middle">' . ($adquisicion->subproyecto ?? '') . '</td>';
            $html .= '<td class="align-middle">' . ($adquisicion->etapa->descripcion ?? '') . '</td>';
            $html .= '<td class="align-middle">' . ($adquisicion->tipo_etapa->descripcion ?? '') . '</td>';
            $html .= '<td class="align-middle">' . ($adquisicion->estado ?? '') . '</td>';
            $html .= '<td class="align-middle">' . $this->celdaFactura($adquisicion) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';

        return $html;
    }

    /**
     * Numero de factura de la adquisicion y enlace a la imagen cargada, solo
     * cuando el archivo existe en el servidor.
     */
    private function celdaFactura(Adquisicion $adquisicion): string
    {
        $url = $adquisicion->urlFactura();

        if ($url === null) {
            return e($adquisicion->factura ?? '');
        }

        $numero = e($adquisicion->factura ?? '');
        $texto = $numero !== '' ? $numero : 'Ver factura';

        return '<a href="' . $url . '" class="text-dark font-weight-bold" target="_blank">' . $texto . '</a>';
    }

    /**
     * Redirige a la URL firmada de la factura cargada en la adquisicion.
     */
    public function facturaAdquisicion(Request $request)
    {
        $adquisicion = Adquisicion::find($request->route('adquisicion'));

        if (! $adquisicion || empty($adquisicion->archivo)) {
            abort(404, 'La adquisición no tiene una factura cargada.');
        }

        if (! ReporteAdquisicionesCliente::permiteAdquisicion(auth()->user(), $adquisicion)) {
            abort(403, 'La factura solicitada está fuera de los proyectos asignados al usuario.');
        }

        if (! Storage::disk('digitalocean')->exists($adquisicion->archivo)) {
            abort(404, 'La factura no existe en el servidor.');
        }

        return redirect()->away(doTemporaryUrl($adquisicion->archivo));
    }
}
