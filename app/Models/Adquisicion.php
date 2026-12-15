<?php

namespace App\Models;

use App\Support\RangoFechas;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Adquisicion extends Model
{
    use HasFactory;
    protected $table = 'adquisiciones';
    protected $fillable = [
        'fecha',
        'numero',
        'proyecto_id',
        'etapa_id',
        'tipo_etapa_id',
        'tipo_costo_id',
        'usuario_id',
        'estado',
        'tipo_adquisicion',
        'factura',
        'nro_proforma',
        'archivo',
        'subproyecto',
    ];

    /** Producto que usa el reporte de kilometraje de la camioneta. */
    public const PRODUCTO_GASOLINA_CAMIONETA = 'gasolina para camioneta';

    public function proyecto()
    {
        return $this->belongsTo(Proyecto::class, 'proyecto_id');
    }

    public function etapa()
    {
        return $this->belongsTo(CatalogoDato::class, 'etapa_id');
    }

    public function tipo_etapa()
    {
        return $this->belongsTo(CatalogoDato::class, 'tipo_etapa_id');
    }

    public function tipo_costo()
    {
        return $this->belongsTo(CatalogoDato::class, 'tipo_costo_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function adquisiciones_detalle()
    {
        return $this->hasMany(AdquisicionDetalle::class);
    }

    public function orden_recepcion()
    {
        return $this->hasOne(OrdenRecepcion::class, 'adquisicion_id');
    }

    /**
     * Existing factura files under adquisiciones/, listed once per request.
     *
     * @var array<string, true>|null
     */
    private static ?array $facturaExistentes = null;

    /**
     * Identity of the request/disk the cached list was built from.
     */
    private static ?string $facturaExistentesHuella = null;

    /**
     * Clear the per-request factura cache (mainly for tests).
     */
    public static function resetFacturaCache(): void
    {
        static::$facturaExistentes = null;
        static::$facturaExistentesHuella = null;
    }

    /**
     * Set of existing factura files, listed with a single allFiles call.
     *
     * The huella couples the current request with the current disk instance,
     * so Storage::fake('digitalocean') in tests (new disk, fresh app) never
     * reuses a stale list from a previous request.
     *
     * @return array<string, true>
     */
    private static function facturaExistentes(): array
    {
        $huella = null;

        try {
            $huella = spl_object_hash(app('request')).'|'.spl_object_hash(Storage::disk('digitalocean'));
        } catch (\Throwable) {
            $huella = null;
        }

        if (static::$facturaExistentes === null || static::$facturaExistentesHuella !== $huella) {
            static::$facturaExistentes = array_fill_keys(Storage::disk('digitalocean')->allFiles('adquisiciones'), true);
            static::$facturaExistentesHuella = $huella;
        }

        return static::$facturaExistentes;
    }

    /**
     * URL to the uploaded invoice image, only when the file exists.
     */
    public function urlFactura(): ?string
    {
        if (empty($this->archivo)) {
            return null;
        }

        if (! isset(static::facturaExistentes()[$this->archivo])) {
            return null;
        }

        return route('reporte.adquisiciones.factura', $this->id);
    }


    /**
     * Reporte de adquisiciones general.
     *
     * @param \Illuminate\Http\Request $request
     * @param bool $gasolina
     * @return \Illuminate\Support\Collection
     */
    public static function dataReporteAdquisiciones($request, bool $gasolina = false): \Illuminate\Support\Collection
    {
        // Fresh list per request: every S15 caller (preview, modal, PDF)
        // goes through here before any urlFactura() call.
        static::resetFacturaCache();

        $query = self::with([
            'proyecto',
            'etapa',
            'tipo_etapa',
            'orden_recepcion.forma_pago',
            'orden_recepcion.proveedor'
        ]);

        // Aplicar filtros utilizando un método auxiliar
        self::applyDataReporteFilters($query, $request, $gasolina);
        //dd($query->toSql(), $query->getBindings());

        // Ordenar
        self::applyDataReporteOrdering($query, $request->input('ordenado'), $gasolina);

        // Mapear y calcular totales
        return $query->get()->map(function ($adquisicion) use ($request) {
            $productoId = $request->input('producto');
            $detalles = $productoId
                ? $adquisicion->adquisiciones_detalle->where('articulo_id', $productoId)
                : $adquisicion->adquisiciones_detalle;

            $cantidad = $detalles->sum('cantidad_solicitada');
            $total = $detalles->sum(function ($detalle) {
                return calcularTotalProducto($detalle->cantidad_solicitada, $detalle->valor, $detalle->iva);
            });
            $necesidad = $detalles->pluck('necesidad')->unique()->implode(', ');

            return [
                'adquisicion' => $adquisicion,
                'cantidad' => $cantidad,
                'total' => '$ ' . number_format($total, 4),
                'necesidad' => $necesidad,
            ];
        });
    }

    /**
     * Detalle de gasolina de la camioneta dentro de una adquisicion.
     *
     * Un pedido puede traer varias lineas, asi que no alcanza con tomar la
     * primera: hay que ubicar la de gasolina con kilometraje.
     */
    public function detalleGasolinaCamioneta(): ?AdquisicionDetalle
    {
        return $this->adquisiciones_detalle->first(fn($detalle) => $detalle->kilometraje > 0
            && ($detalle->producto->descripcion ?? null) === self::PRODUCTO_GASOLINA_CAMIONETA);
    }

    /**
     * Reporte de gasolina camioneta: kilometros recorridos y rendimiento.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Support\Collection
     */
    public static function reporteGasolinaCamioneta($request): \Illuminate\Support\Collection
    {
        $result = new \Illuminate\Support\Collection();
        $fecha_inicio = '';
        $km_anterior = 0;

        foreach (self::dataReporteAdquisiciones($request, true) as $index => $item) {
            $detalle = $item['adquisicion']->detalleGasolinaCamioneta();

            if (!$detalle) {
                continue;
            }

            $galones = (float) $detalle->cantidad_solicitada;
            $km_carga = (float) $detalle->kilometraje;
            $km_recorrido = $km_anterior > 0 ? $km_carga - $km_anterior : 0;
            // Sin galones no hay rendimiento: se informa 0 en lugar de dividir por cero.
            $km_galon = $galones > 0 ? $km_recorrido / $galones : 0;

            $valor = (float) ($detalle->valor ?? 0);
            if ($valor > 0) {
                $valor = calcularTotalProducto($galones, $valor, $detalle->iva ?? 0);
            }

            $result->add([
                'fecha' => Carbon::createFromFormat('Y-m-d', $item['adquisicion']->fecha)->format('d-m-Y'),
                'dias' => $index > 0 ? diasEntreFechas($fecha_inicio, $item['adquisicion']->fecha) : '',
                'km_carga' => $km_carga,
                'km_anterior' => $km_anterior,
                'km_recorrido' => $km_recorrido,
                'km_galon' => $km_galon,
                'valor' => '$ ' . number_format($valor, 4),
                'galones' => $galones,
            ]);

            $fecha_inicio = $item['adquisicion']->fecha;
            $km_anterior = $km_carga;
        }

        return $result;
    }

    /**
     * Aplica los filtros a la query de dataReporteAdquisiciones.
     */
    private static function applyDataReporteFilters(Builder $query, $request, bool $gasolina): void
    {
        $query->when($request->filled('proyecto'), fn($q) => $q->where('proyecto_id', $request->input('proyecto')));
        $query->when($request->input('estado'), function ($q, $estado) {
            $q->whereIn('estado', ($estado == 'pendientes') ? ['En Proceso', 'Finalizado'] : ['Completado']);
        });
        $query->when($request->input('etapa'), fn($q) => $q->where('etapa_id', $request->input('etapa')));
        $query->when($request->input('tipo'), fn($q) => $q->where('tipo_etapa_id', $request->input('tipo')));
        $query->when($request->input('costo'), fn($q) => $q->where('tipo_costo_id', $request->input('costo')));
        $query->when($request->input('subproyecto'), fn($q) => $q->where('subproyecto', $request->input('subproyecto')));
        if ($request->input('tipo_reporte') != 'global') {
            $query->when($request->input('tipo_reporte'), fn($q) => $q->where('tipo_adquisicion', $request->input('tipo_reporte')));
        }

        $query->when($request->input('necesidad'), function ($q, $necesidad) {
            $q->whereHas('adquisiciones_detalle', fn($ad) => $ad->where('necesidad', $necesidad))
                ->with(['adquisiciones_detalle' => fn($ad) => $ad->select('adquisicion_id', 'cantidad_solicitada', 'articulo_id')->where('necesidad', $necesidad)]);
        });

        $query->when($request->input('producto'), function ($q, $producto) {
            // Filtramos las adquisiciones que TIENEN un detalle que cumple la siguiente condición.
            $q->whereHas('adquisiciones_detalle', function ($ad) use ($producto) {
                // Verificamos si el input 'producto' es un número (ID) o un string (nombre).
                if (is_numeric($producto)) {
                    // Si es numérico, filtramos directamente por la columna articulo_id en la tabla de detalles.
                    $ad->where('articulo_id', $producto);
                } else {
                    // Si es un string, necesitamos buscar en la tabla de artículos relacionada.
                    // Esto requiere un "whereHas" anidado: filtramos los detalles que TIENEN un producto
                    // cuyo nombre coincide con la búsqueda.
                    // ASUNCIÓN 1: La relación en el modelo AdquisicionDetalle se llama 'producto'.
                    $ad->whereHas('producto', function ($p) use ($producto) {
                        // ASUNCIÓN 2: La columna con el nombre/descripción del artículo se llama 'descripcion'.
                        // Usamos LIKE para permitir búsquedas parciales.
                        $p->where('descripcion', 'LIKE', '%' . $producto . '%');
                    });
                }
            });
        });

        $query->when($request->input('proveedor'), function ($q, $proveedor) {
            $q->whereHas('orden_recepcion', fn($or) => $or->where('proveedor_id', $proveedor));
        });

        $query->when($request->input('fechas'), function ($q, $fechas) {
            [$fechaInicio, $fechaFin] = RangoFechas::parse($fechas);
            $q->whereBetween('fecha', [$fechaInicio, $fechaFin]);
        });

        $query->when($request->input('forma_pago'), function ($q, $formaPago) {
            $q->whereHas('orden_recepcion', fn($or) => $or->where('forma_pago_id', $formaPago));
        });

        if ($gasolina) {
            // El reporte de gasolina necesita saber cual detalle es el de
            // combustible: se carga restringido en lugar de tomar la primera
            // linea del pedido.
            $soloGasolina = fn($q) => $q
                ->where('kilometraje', '>', 0)
                ->whereHas('producto', fn($p) => $p->where('descripcion', self::PRODUCTO_GASOLINA_CAMIONETA));

            $query->whereHas('adquisiciones_detalle', $soloGasolina)
                ->with(['adquisiciones_detalle' => function ($q) use ($soloGasolina) {
                    $soloGasolina($q);
                    $q->with('producto');
                }]);
        }
    }

    /**
     * Aplica el ordenamiento a la query de dataReporteAdquisiciones.
     */
    private static function applyDataReporteOrdering(Builder $query, ?string $ordenado, bool $gasolina): void
    {
        switch ($ordenado) {
            case 'secuencial':
                $query->orderBy('numero', 'asc');
                break;
            case 'fecha':
                $query->orderBy('fecha', 'asc');
                break;
            case 'alfabetico':
                $query->orderBy('tipo_adquisicion', 'asc');
                break;
            default:
                if ($gasolina) {
                    $query->orderBy(
                        AdquisicionDetalle::select('kilometraje')
                            ->whereColumn('adquisicion_id', 'adquisiciones.id')
                            ->orderBy('kilometraje', 'asc')
                            ->limit(1),
                        'asc'
                    );
                }
                break;
        }
    }

    /**
     * Reporte comparativo de adquisiciones entre dos proyectos.
     * Esta será nuestra nueva función principal.
     */
    public static function reporteComparativoAdquisiciones($request)
    {
        $proyectoId1 = $request->input('proyecto');
        $proyectoId2 = $request->input('proyecto_2');

        if (!$proyectoId1 || !$proyectoId2) {
            // Opcional: puedes lanzar una excepción o devolver un error.
            return ['error' => 'Se requieren dos proyectos para la comparación.'];
        } elseif ($proyectoId1 == $proyectoId2) {
            // Si ambos proyectos son iguales, devolvemos un error o un mensaje adecuado.
            return ['error' => 'Los proyectos seleccionados son iguales. Por favor, elige dos proyectos diferentes.'];
        }

        // 1. Preparamos los filtros comunes (fechas, estado, etc.), ignorando el proyecto por ahora.
        $commonFilters = self::prepareFilters($request);
        unset($commonFilters['proyecto'], $commonFilters['proyectoModel'], $commonFilters['proyectoNombre']);

        // 2. Generamos los datos para cada proyecto por separado
        $datosProyecto1 = self::generarDatosParaUnProyecto($proyectoId1, $commonFilters);
        $datosProyecto2 = self::generarDatosParaUnProyecto($proyectoId2, $commonFilters);

        // 3. Combinamos los resultados en una única estructura comparativa
        $datosCombinados = self::combinarDatosProyectos($datosProyecto1['data'], $datosProyecto2['data']);
        // 4. Devolvemos todo en un formato listo para la vista
        return [
            'proyecto1' => [
                'id' => $proyectoId1,
                'nombre' => $datosProyecto1['proyecto'],
            ],
            'proyecto2' => [
                'id' => $proyectoId2,
                'nombre' => $datosProyecto2['proyecto'],
            ],
            'subproyecto' => $datosProyecto1['subproyecto'], // Asumimos que el subproyecto es el mismo filtro para ambos
            'data_comparativa' => $datosCombinados,
        ];
    }

    /**
     * Reporte global
     */

    public static function reporteGlobalAdquisiciones($request)
    {
        // Obtenemos los filtros comunes del request
        $filters = self::prepareFilters($request);

        // Si no hay proyecto, no hacemos nada
        if (!$filters['proyectoModel']) {
            return ['data' => [], 'subproyecto' => null, 'proyecto' => null];
        }

        // Llamamos a nuestra nueva función refactorizada
        return self::generarDatosParaUnProyecto($filters['proyecto'], $filters);
    }

    /**
     * Totales monetarios del reporte global de adquisiciones.
     *
     * El subtotal se calcula siempre del lado del servidor a partir de los
     * datos consultados, y el porcentaje de costos indirectos se aplica sobre
     * ese subtotal. El total general nunca proviene del navegador.
     *
     * La base de cada categoria es la misma que usa el Reporte Balance de
     * Gerencia: los contratistas aportan lo PAGADO (no el valor contratado) y
     * la mano de obra aporta el campo 'pagado' de sus filas. Asi el Total
     * General del reporte cuadra con los gastos del balance.
     *
     * @param  array  $data        Resultado de reporteGlobalAdquisiciones()
     * @param  float  $porcentaje  Costos indirectos como % del total final
     * @return array<string, float>
     */
    public static function totalesReporteGlobal(array $data, float $porcentaje = 0): array
    {
        // La fórmula divide por (1 - porcentaje/100): se acota para que un 100
        // no provoque una división por cero.
        $porcentaje = max(0.0, min($porcentaje, 99.99));

        $porEtapa = [];
        $subtotal = 0.0;
        $totalProductos = 0.0;

        foreach ($data['data'] ?? [] as $etapa => $categorias) {
            $contratistas = collect($categorias['contratista'] ?? []);
            $manoObra = collect($categorias['mano_obra'] ?? []);
            $materiales = collect($categorias['materiales_herramientas'] ?? []);
            $servicios = collect($categorias['servicios'] ?? []);

            $fila = [
                'contratistas' => (float) $contratistas->sum('total_contratado'),
                'pagos' => (float) $contratistas->sum('pagos'),
                'saldos' => (float) $contratistas->sum('saldo'),
                'mano_obra' => (float) $manoObra->sum('pagado'),
                'materiales' => (float) $materiales->sum('total'),
                'servicios' => (float) $servicios->sum('total'),
            ];

            // La etapa suma la misma base que el pie del PDF y el Reporte
            // Balance: lo pagado a contratistas, lo pagado de mano de obra y el
            // total de materiales y servicios. Lo contratado y el saldo se
            // muestran pero no son gasto todavia.
            $fila['total'] = $fila['pagos'] + $fila['mano_obra'] + $fila['materiales'] + $fila['servicios'];

            $totalProductos += (float) $materiales->sum('cantidad_total')
                + (float) $servicios->sum('cantidad_total');

            $subtotal += $fila['total'];
            $porEtapa[$etapa] = $fila;
        }

        $totalGeneral = $porcentaje > 0
            ? (float) calcularProcentaje($subtotal, $porcentaje, 4)
            : $subtotal;

        // El desglose viaja con el pie: la vista PDF y el preview lo muestran
        // en vez de recorrer las filas por su cuenta.
        return [
            'por_etapa' => $porEtapa,
            'total_productos' => $totalProductos,
            'subtotal' => $subtotal,
            'costos_indirectos' => $totalGeneral - $subtotal,
            'total_general' => $totalGeneral,
            'porcentaje' => $porcentaje,
        ];
    }

    /**
     * Totales del pie del reporte de adquisiciones (materiales, servicios,
     * contratistas y mano de obra).
     *
     * Es la unica fuente del reporte: el PDF y el Excel la llaman desde
     * GenerarPdfController, y el preview recibe el resultado en su JSON. Antes
     * cada camino sumaba por su cuenta (PHP en el PDF, el navegador en el
     * preview), asi que una correccion en uno solo dejaba los dos numeros
     * distintos y nadie se enteraba.
     *
     * Los modelos devuelven los importes ya formateados ('$ 1,234.0000'), por
     * eso se limpian antes de convertir. Una clave ausente cuenta como cero:
     * las filas de materiales y mano de obra no traen 'total_pagado' ni 'saldo'.
     *
     * @param  iterable  $reporte  Filas de dataReporteAdquisiciones(),
     *                             filtroContratista() o filtroManoObra()
     * @return array<string, float>
     */
    public static function totalesReporteAdquisiciones(iterable $reporte): array
    {
        $totales = [
            'total_general' => 0.0,
            'total_pagado' => 0.0,
            'total_saldos' => 0.0,
            'total_cantidades' => 0.0,
        ];

        foreach ($reporte as $fila) {
            $totales['total_general'] += self::importeDeReporte($fila['total'] ?? 0);
            $totales['total_pagado'] += self::importeDeReporte($fila['total_pagado'] ?? 0);
            $totales['total_saldos'] += self::importeDeReporte($fila['saldo'] ?? 0);
            $totales['total_cantidades'] += (float) ($fila['cantidad'] ?? 0);
        }

        return $totales;
    }

    /**
     * Convierte un importe del reporte a float: acepta numeros y los formatos
     * que ya vienen formateados por los modelos ('$ 1,234.0000').
     */
    private static function importeDeReporte(mixed $valor): float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        return (float) str_replace(['$', ',', ' '], '', (string) $valor);
    }

    /**
     * NUEVA FUNCIÓN REFACTORIZADA
     * Genera todos los datos del reporte para UN SOLO proyecto.
     *
     * @param int $proyectoId El ID del proyecto a procesar.
     * @param array $filters Un array con todos los filtros aplicados (fecha, estado, etc.).
     * @return array Los datos estructurados para el proyecto.
     */
    private static function generarDatosParaUnProyecto(int $proyectoId, array $filters): array
    {
        $proyectoModel = Proyecto::find($proyectoId);
        if (!$proyectoModel) {
            return ['data' => [], 'subproyecto' => $filters['subproyecto'], 'proyecto' => 'Proyecto no encontrado'];
        }

        // Preparamos los filtros específicos para esta ejecución
        $filters['proyecto'] = $proyectoId; // ¡Importante! Aseguramos el ID del proyecto.
        $filters['proyectoModel'] = $proyectoModel;
        $filters['proyectoNombre'] = $proyectoModel->nombre_proyecto;

        $resultado = [];

        // Creamos una variable para saber si el filtro de producto está activo.
        $productoFilterActive = !empty($filters['producto']);

        // 1. Obtener datos de Contratistas y Mano de Obra SÓLO si NO estamos filtrando por producto.
        if (!$productoFilterActive) {
            if (in_array($filters['tipo_slug'], [null, 'contratista'])) {
                $contratistas = self::getContratistasData($filters);
                self::mergeResults($resultado, $contratistas, 'contratista');
            }
            if (in_array($filters['tipo_slug'], [null, 'mano.obra'])) {
                $respuestaManoObra = self::getManoDeObraData($filters);

                // Extraemos las filas para que mergeResults reciba un ARRAY y no falle
                $filasManoObra = $respuestaManoObra['rows'];

                // Hacemos el merge solo con las filas
                self::mergeResults($resultado, $filasManoObra, 'mano_obra');
            }
        }

        // 2. Obtener datos de Adquisiciones. Esto siempre se intenta, ya que es la única
        // sección que puede responder al filtro de producto. La lógica interna de la
        // función getAdquisicionesData ya se encarga de aplicar el filtro si existe.
        if (in_array($filters['tipo_slug'], [null, 'meteriales.herramientas', 'servicios'])) {
            $adquisiciones = self::getAdquisicionesData($filters);
            self::mergeResults($resultado, $adquisiciones, 'adquisiciones');
        }

        // 3. Ordenar el resultado final
        $resultado = self::sortFinalResult($resultado);

        return [
            'proyecto_id' => $filters['proyecto'],
            'proyecto' => $filters['proyectoNombre'],
            'subproyecto' => $filters['subproyecto'],
            'data' => $resultado
        ];
    }

    /**
     * Función auxiliar para fusionar los resultados de cada categoría en el array principal.
     */
    private static function mergeResults(array &$resultado, array $dataToMerge, string $category)
    {
        foreach ($dataToMerge as $etapaNombre => $items) {
            // Inicializa la estructura de la etapa si no existe
            if (!isset($resultado[$etapaNombre])) {
                $resultado[$etapaNombre] = [
                    'contratista' => [],
                    'mano_obra' => [],
                    'materiales_herramientas' => [],
                    'servicios' => [],
                ];
            }

            if ($category === 'adquisiciones') {
                // Las adquisiciones se dividen en dos subcategorías
                $resultado[$etapaNombre]['materiales_herramientas'] = array_merge($resultado[$etapaNombre]['materiales_herramientas'], $items['meteriales.herramientas'] ?? []);
                $resultado[$etapaNombre]['servicios'] = array_merge($resultado[$etapaNombre]['servicios'], $items['servicios'] ?? []);
            } else {
                $resultado[$etapaNombre][$category] = array_merge($resultado[$etapaNombre][$category], $items);
            }
        }
    }

    /**
     * Prepara y centraliza todos los filtros del request.
     */
    private static function prepareFilters($request): array
    {
        $proyectoId = $request->input('proyecto');
        $proyectoModel = $proyectoId ? Proyecto::find($proyectoId) : null;
        $tipoId = $request->input('tipo');

        return [
            'ordenado' => $request->input('ordenado'),
            'fechas' => $request->input('fechas'),
            'estado' => $request->input('estado'),
            'proyecto' => $proyectoId,
            'proyectoModel' => $proyectoModel,
            'proyectoNombre' => $proyectoModel->nombre_proyecto ?? 'Sin proyecto',
            'etapa' => $request->input('etapa'),
            'tipo' => $tipoId,
            'tipo_slug' => $tipoId ? CatalogoDato::find($tipoId)->slug : null,
            'tipo_costo' => $request->input('costo'), // ID del catalogo tipo.costos (72 directos / 73 indirectos)
            'proveedor' => $request->input('proveedor'),
            'producto' => $request->input('producto'),
            'necesidad' => $request->input('necesidad'),
            'forma_pago' => $request->input('forma_pago'),
            'subproyecto' => $request->input('subproyecto'),
        ];
    }

    /**
     * Rango de fechas del reporte ya normalizado, o null si no vino filtro.
     *
     * @return array{0:string,1:string}|null
     */
    private static function rangoFechas(array $filters): ?array
    {
        return !empty($filters['fechas']) ? RangoFechas::parse($filters['fechas']) : null;
    }

    /**
     * Pagos de orden de trabajo efectivamente pagados.
     *
     * Con filtro de fechas se acotan al rango (por fecha de pago), igual que la
     * consulta del Reporte Balance de Gerencia; sin filtro son todos.
     */
    private static function pagosContratista($contratista, ?array $rango)
    {
        $pagos = $contratista->pagosOrdenTrabajoContratista->where('pagado', true);

        if ($rango === null) {
            return $pagos;
        }

        [$inicio, $fin] = $rango;

        return $pagos->filter(function ($pago) use ($inicio, $fin) {
            $fecha = Carbon::parse($pago->fecha)->toDateString();

            return $fecha >= $inicio && $fecha <= $fin;
        });
    }

    /**
     * Obtiene y procesa los datos de Contratistas, agrupados por etapa.
     * La lógica de cálculo es compleja, por lo que agrupamos en PHP después de filtrar en la DB.
     */
    private static function getContratistasData(array $filters): array
    {
        $query = \App\Models\Contratista::query()
            ->select('contratistas.*', 'etapa_catalogo.descripcion as etapa_nombre')
            ->join('catalogo_datos as etapa_catalogo', 'contratistas.etapa_id', '=', 'etapa_catalogo.id')
            ->with(['proveedor:id,razon_social', 'articulo:id,descripcion', 'detalle_contratistas', 'pagosOrdenTrabajoContratista'])
            ->where('contratistas.proyecto_id', $filters['proyecto']);

        self::applyCommonFilters($query, $filters, ['subproyecto', 'proveedor', 'etapa'], 'contratistas');

        $contratistas = $query->get();

        $rango = self::rangoFechas($filters);

        // CAMBIO: Se reemplaza el groupBy por una función de callback para evitar la ambigüedad con SQL.
        // Esto asegura que la agrupación se realice en la colección de PHP.
        return $contratistas->groupBy('etapa_nombre')
            ->map(function ($contratistasPorEtapa) use ($rango) {
                return $contratistasPorEtapa->groupBy(function ($item) {
                    return ($item->proveedor->razon_social ?? 'Sin proveedor') . '|' . ($item->articulo->descripcion ?? 'Sin categoría');
                })
                    // Con rango de fechas solo interesan los contratistas con algun
                    // pago dentro del rango, igual que la consulta del balance.
                    ->filter(fn($group) => $rango === null
                        || $group->contains(fn($c) => self::pagosContratista($c, $rango)->isNotEmpty()))
                    ->map(function ($group) use ($rango) {
                        $first = $group->first();
                        $totalContratado = $group->sum(function ($c) {
                            return $c->detalle_contratistas->sum(fn($d) => ($d->cantidad ?? 0) * ($d->valor_unitario ?? 0)) * ($c->numero_casas ?? 1);
                        });
                        $pagos = $group->sum(fn($c) => self::pagosContratista($c, $rango)->sum('valor'));
                        // El saldo es la deuda real del contrato, no un valor del rango:
                        // si no, achicar el rango haria "crecer" lo que falta pagar.
                        $pagosTotales = $rango === null
                            ? $pagos
                            : $group->sum(fn($c) => self::pagosContratista($c, null)->sum('valor'));

                        return [
                            'proveedor' => $first->proveedor->razon_social ?? 'Sin proveedor',
                            'categoria' => $first->articulo->descripcion ?? 'Sin categoría',
                            'cantidad' => $group->sum('numero_casas'),
                            'total_contratado' => $totalContratado,
                            'pagos' => $pagos,
                            'saldo' => $totalContratado - $pagosTotales,
                        ];
                    })->values()->all();
            })
            // Una etapa sin filas no se informa: sin esto la pantalla mostraria
            // una etapa vacia en lugar de "Sin resultados".
            ->filter(fn($filas) => !empty($filas))
            ->all();
    }

    /**
     * Obtiene y procesa los datos de Mano de Obra, agrupados por etapa.
     */
    private static function getManoDeObraData(array $filters): array
    {
        $query = ManoObra::query()
            ->select(
                'mano_obra.id', // Agrupamos por ID para sumar correctamente los detalles
                'etapa_catalogo.descripcion as etapa_nombre',
                'mano_obra.fecha_inicio',
                'mano_obra.fecha_fin',
                // Calculamos el pagado (valor + adicional - descuento)
                DB::raw('SUM(COALESCE(dmo.valor, 0) + COALESCE(dmo.adicional, 0) - COALESCE(dmo.descuento, 0)) as pagado')
            )
            ->join('catalogo_datos as etapa_catalogo', 'mano_obra.etapa_id', '=', 'etapa_catalogo.id')
            ->join('detalle_mano_obra as dmo', 'mano_obra.id', '=', 'dmo.mano_obra_id')
            ->where('mano_obra.proyecto_id', $filters['proyecto'])
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('pagos_mano_obra')
                    ->whereColumn('pagos_mano_obra.mano_obra_id', 'mano_obra.id');
            });

        // El proveedor de mano de obra vive en el detalle, no en la cabecera.
        self::applyCommonFilters($query, $filters, ['subproyecto', 'proveedor', 'etapa'], 'mano_obra', ['proveedor' => 'dmo.proveedor_id']);

        // Con filtro de fechas se listan los periodos que solapan el rango (no
        // solo los que arrancan dentro), igual que el Reporte Balance de Gerencia.
        $rango = self::rangoFechas($filters);
        if ($rango !== null) {
            [$inicio, $fin] = $rango;

            $query->where('mano_obra.fecha_inicio', '<=', $fin)
                ->where('mano_obra.fecha_fin', '>=', $inicio);
        }

        // Agrupamos por ID y los campos seleccionados (necesario en SQL estricto)
        $query->groupBy(
            'mano_obra.id',
            'etapa_catalogo.descripcion',
            'mano_obra.fecha_inicio',
            'mano_obra.fecha_fin'
        );

        $resultados = $query->get();

        // 1. Calcular el Total General
        $totalGeneral = $resultados->sum('pagado');

        // 2. Formatear los datos: [fecha_inicio, fecha_fin, pagado] agrupados por etapa
        $filasFormateadas = $resultados->groupBy('etapa_nombre')->map(function ($items) {
            return $items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'periodo' => dateFormatHumansManoObra($item->fecha_inicio, $item->fecha_fin),
                    'pagado' => $item->pagado
                ];
            })->values()->all();
        })->all();

        // RETORNAMOS DOS COSAS SEPARADAS
        return [
            'rows' => $filasFormateadas, // Array para mergeResults
            'total' => $totalGeneral     // Float para el total general
        ];
    }

    /**
     * Obtiene y procesa los datos de Adquisiciones, agrupados por etapa y tipo de adquisición.
     */
    private static function getAdquisicionesData(array $filters): array
    {
        $query = \App\Models\AdquisicionDetalle::query()
            ->select(
                DB::raw("COALESCE(etapa_catalogo.descripcion, 'Sin etapa') as etapa_nombre"),
                DB::raw("COALESCE(tipo_etapa_catalogo.slug, 'meteriales.herramientas') as tipo_etapa_slug"),
                'adquisiciones_detalle.articulo_id',
                'articulos.descripcion as articulo_nombre',
                DB::raw("COALESCE(unidad_medida_catalogo.descripcion, 'Sin unidad') as unidad_medida_nombre"),
                DB::raw('SUM(adquisiciones_detalle.cantidad_solicitada) as cantidad_total'),
                DB::raw('SUM( (adquisiciones_detalle.cantidad_solicitada * adquisiciones_detalle.valor) * (1 + adquisiciones_detalle.iva/100) ) as total_con_iva')
            )
            ->join('adquisiciones', 'adquisiciones_detalle.adquisicion_id', '=', 'adquisiciones.id')
            ->leftJoin('orden_recepciones', 'adquisiciones.id', '=', 'orden_recepciones.adquisicion_id')
            ->leftJoin('catalogo_datos as etapa_catalogo', 'adquisiciones.etapa_id', '=', 'etapa_catalogo.id')
            ->join('articulos', 'adquisiciones_detalle.articulo_id', '=', 'articulos.id')
            ->leftJoin('catalogo_datos as unidad_medida_catalogo', 'adquisiciones_detalle.unidad_medida_id', '=', 'unidad_medida_catalogo.id')
            ->leftJoin('catalogo_datos as tipo_etapa_catalogo', 'adquisiciones.tipo_etapa_id', '=', 'tipo_etapa_catalogo.id')
            ->where('adquisiciones.proyecto_id', $filters['proyecto']);

        $columnOverrides = ['proveedor' => 'orden_recepciones.proveedor_id'];
        // Aplicar filtros
        self::applyCommonFilters($query, $filters, ['subproyecto', 'proveedor', 'estado', 'fechas', 'etapa'], 'adquisiciones', $columnOverrides);

        // Si no se especifica un estado en el filtro, forzamos 'Completado'
        // para ser consistentes con dataReporteBalance en Proyecto.php
        if (empty($filters['estado'])) {
            $query->where('adquisiciones.estado', 'Completado');
        }

        $query->when($filters['producto'], function ($q, $productoValue) {
            if (is_numeric($productoValue)) {
                // Si el valor es numérico, se asume que es un ID y se busca por 'articulo_id'
                $q->where('adquisiciones_detalle.articulo_id', $productoValue);
            } else {
                // Si el valor es un string, se realiza una búsqueda 'LIKE' en la descripción del artículo
                $q->where('articulos.descripcion', 'like', '%' . $productoValue . '%');
            }
        });

        $query->when($filters['necesidad'], fn($q) => $q->where('adquisiciones_detalle.necesidad', $filters['necesidad']));
        $query->when($filters['tipo_costo'], fn($q) => $q->where('adquisiciones.tipo_costo_id', $filters['tipo_costo']));
        $query->when($filters['tipo_slug'], function ($q, $slug) {
            if (in_array($slug, ['meteriales.herramientas', 'servicios'])) {
                $q->where('tipo_etapa_catalogo.slug', $slug);
            }
        });

        // --- INICIO DE LA CORRECCIÓN ---
        // Se añade 'adquisiciones_detalle.unidad_medida_id' al GROUP BY.
        // Esto asegura que si un artículo tiene dos unidades de medida diferentes,
        // se traten como dos filas distintas en el resultado.
        $query->groupBy(
            DB::raw("COALESCE(etapa_catalogo.descripcion, 'Sin etapa')"),
            DB::raw("COALESCE(tipo_etapa_catalogo.slug, 'meteriales.herramientas')"),
            'adquisiciones_detalle.articulo_id',
            'articulos.descripcion',
            'adquisiciones_detalle.unidad_medida_id',
            DB::raw("COALESCE(unidad_medida_catalogo.descripcion, 'Sin unidad')")
        );
        // --- FIN DE LA CORRECCIÓN ---

        $detalles = $query->get();

        // El resto de la función para formatear los resultados no necesita cambios.
        return $detalles->groupBy('etapa_nombre')->map(function ($itemsPorEtapa) {
            return $itemsPorEtapa->groupBy('tipo_etapa_slug')->map(function ($itemsPorTipo) {
                return $itemsPorTipo->map(function ($item) {
                    return [
                        'articulo_id' => $item->articulo_id,
                        'articulo' => $item->articulo_nombre,
                        'unidad_medida' => $item->unidad_medida_nombre,
                        'cantidad_total' => $item->cantidad_total,
                        'total' => (float) $item->total_con_iva,
                    ];
                })->values()->all();
            });
        })->all();
    }

    /**
     * Aplica un conjunto de filtros comunes a una consulta Eloquent.
     */
    private static function applyCommonFilters(Builder $query, array $filters, array $applicableFilters, ?string $table = null, array $columnOverrides = [])
    {
        $prefix = $table ? "{$table}." : '';

        // Filtro por ETAPA (ID del Catálogo de Datos)
        if (in_array('etapa', $applicableFilters)) {
            $query->when($filters['etapa'], fn($q) => $q->where("{$prefix}etapa_id", $filters['etapa']));
        }

        if (in_array('subproyecto', $applicableFilters)) {
            $query->when($filters['subproyecto'], fn($q) => $q->where(DB::raw("TRIM(LOWER({$prefix}subproyecto))"), trim(strtolower($filters['subproyecto']))));
        }
        if (in_array('proveedor', $applicableFilters)) {
            $query->when($filters['proveedor'], function ($q) use ($filters, $prefix, $columnOverrides) {
                // Si se especificó una columna para 'proveedor', úsala. Si no, usa la predeterminada.
                $column = $columnOverrides['proveedor'] ?? "{$prefix}proveedor_id";
                $q->where($column, $filters['proveedor']);
            });
        }
        if (in_array('estado', $applicableFilters)) {
            $query->when($filters['estado'], function ($q, $estado) use ($prefix) {
                $column = "{$prefix}estado";
                $statusValues = ($estado == 'pendientes') ? ['En Proceso', 'Finalizado'] : ['Completado'];
                $q->whereIn($column, $statusValues);
            });
        }
        if (in_array('fechas', $applicableFilters)) {
            $query->when($filters['fechas'], function ($q) use ($filters, $prefix) {
                [$fechaInicio, $fechaFin] = RangoFechas::parse($filters['fechas']);
                $q->whereBetween("{$prefix}fecha", [
                    Carbon::parse($fechaInicio)->startOfDay(),
                    Carbon::parse($fechaFin)->endOfDay(),
                ]);
            });
        }
    }

    /**
     * Ordena el array de resultados final.
     */
    private static function sortFinalResult(array $resultado): array
    {
        // 1. Ordenar los proyectos (claves principales) alfabéticamente
        ksort($resultado, SORT_STRING);

        // 2. Iterar sobre cada proyecto para ordenar sus etapas
        foreach ($resultado as &$etapas) { // Usamos '&' para modificar el array directamente

            // 2.1. Ordenar las etapas (claves secundarias) alfabéticamente
            ksort($etapas, SORT_STRING);

            // 2.2. Ordenar los CONTRATISTAS por proveedor y luego por categoría
            // Se accede directamente a la clave 'contratista' del array de la etapa.
            if (!empty($etapas['contratista'])) {
                usort($etapas['contratista'], function ($a, $b) {
                    // Primero, compara por proveedor
                    $proveedorCmp = strnatcasecmp($a['proveedor'], $b['proveedor']);
                    if ($proveedorCmp !== 0) {
                        return $proveedorCmp;
                    }
                    // Si los proveedores son iguales, compara por categoría
                    return strnatcasecmp($a['categoria'], $b['categoria']);
                });
            }

            // 2.3. Ordenar los MATERIALES por artículo
            if (!empty($etapas['materiales_herramientas'])) {
                usort($etapas['materiales_herramientas'], function ($a, $b) {
                    return strnatcasecmp($a['articulo'], $b['articulo']);
                });
            }

            // 2.4. Ordenar los SERVICIOS por artículo
            if (!empty($etapas['servicios'])) {
                usort($etapas['servicios'], function ($a, $b) {
                    return strnatcasecmp($a['articulo'], $b['articulo']);
                });
            }
        }

        // Buenas prácticas para limpiar la referencia después del bucle
        unset($etapas);

        return $resultado;
    }

    /**
     * Combina los datos de dos proyectos en una estructura comparativa.
     */
    private static function combinarDatosProyectos(array $dataProyecto1, array $dataProyecto2): array
    {
        // Obtenemos todas las claves de etapa de ambos proyectos para no omitir ninguna
        $etapasKeys = array_unique(array_merge(array_keys($dataProyecto1), array_keys($dataProyecto2)));
        sort($etapasKeys, SORT_STRING); // Aseguramos que las etapas estén ordenadas

        $resultadoFinal = [];

        foreach ($etapasKeys as $etapaNombre) {
            $etapa1 = $dataProyecto1[$etapaNombre] ?? [];
            $etapa2 = $dataProyecto2[$etapaNombre] ?? [];

            // --- INICIO DE LA MODIFICACIÓN ---

            // 1. Combinar Contratistas por CATEGORÍA y LUEGO ordenarlos
            $contratistasCombinados = self::combinarCategoria(
                $etapa1['contratista'] ?? [],
                $etapa2['contratista'] ?? [],
                // CAMBIO 1: La clave para agrupar ahora es únicamente la 'categoria'.
                // Antes era: fn($item) => $item['proveedor'] . '|' . $item['categoria']
                fn($item) => $item['categoria']
            );

            // CAMBIO 2: El ordenamiento ahora es por 'categoria', que es nuestro nuevo agrupador principal.
            // Se elimina el ordenamiento por 'proveedor' ya que no es relevante para la agrupación.
            usort($contratistasCombinados, function ($a, $b) {
                return strnatcasecmp($a['item_base']['categoria'], $b['item_base']['categoria']);
            });

            // 2. Combinar Mano de Obra
            // Las filas de mano de obra traen la clave 'pagado' (no 'total'), y la
            // vista espera UN solo total por etapa con estructura p1.total / p2.total.
            // Por eso no usamos combinarCategoria: sumamos todos los periodos pagados
            // de cada proyecto en un único registro comparativo.
            $totalManoObraP1 = array_sum(array_map(fn($item) => (float) ($item['pagado'] ?? 0), $etapa1['mano_obra'] ?? []));
            $totalManoObraP2 = array_sum(array_map(fn($item) => (float) ($item['pagado'] ?? 0), $etapa2['mano_obra'] ?? []));

            $manoObraCombinada = [];
            if ($totalManoObraP1 != 0 || $totalManoObraP2 != 0) {
                $manoObraCombinada[] = [
                    'item_base' => ['pagado' => $totalManoObraP1 + $totalManoObraP2],
                    'p1' => ['total' => $totalManoObraP1, 'pagado' => $totalManoObraP1],
                    'p2' => ['total' => $totalManoObraP2, 'pagado' => $totalManoObraP2],
                    'diff' => [
                        'cantidad' => 0,
                        'total' => $totalManoObraP1 - $totalManoObraP2,
                        'pagos' => 0,
                        'saldo' => 0,
                    ],
                ];
            }

            // 3. Combinar Materiales y LUEGO ordenarlos (sin cambios)
            $materialesCombinados = self::combinarCategoria(
                $etapa1['materiales_herramientas'] ?? [],
                $etapa2['materiales_herramientas'] ?? [],
                fn($item) => $item['articulo_id'] . '|' . $item['unidad_medida']
            );
            usort($materialesCombinados, function ($a, $b) {
                return strnatcasecmp($a['item_base']['articulo'], $b['item_base']['articulo']);
            });

            // 4. Combinar Servicios y LUEGO ordenarlos (sin cambios)
            $serviciosCombinados = self::combinarCategoria(
                $etapa1['servicios'] ?? [],
                $etapa2['servicios'] ?? [],
                fn($item) => $item['articulo_id'] . '|' . $item['unidad_medida']
            );
            usort($serviciosCombinados, function ($a, $b) {
                return strnatcasecmp($a['item_base']['articulo'], $b['item_base']['articulo']);
            });

            // Asignamos los resultados ya ordenados a la estructura final
            $resultadoFinal[$etapaNombre] = [
                'contratista' => $contratistasCombinados,
                'mano_obra' => $manoObraCombinada,
                'materiales_herramientas' => $materialesCombinados,
                'servicios' => $serviciosCombinados,
            ];

            // --- FIN DE LA MODIFICACIÓN ---
        }

        return $resultadoFinal;
    }
    /**
     * Función auxiliar para combinar los items de una categoría específica.
     */
    private static function combinarCategoria(array $items1, array $items2, callable $keyGenerator): array
    {
        $mapaCombinado = [];
        // Procesamos el primer proyecto
        foreach ($items1 as $item) {
            $key = $keyGenerator($item);
            $mapaCombinado[$key]['item_base'] = $item; // Guardamos los datos base (nombre, etc.)
            $mapaCombinado[$key]['p1'] = $item;
        }

        // Procesamos el segundo proyecto
        foreach ($items2 as $item) {
            $key = $keyGenerator($item);
            if (!isset($mapaCombinado[$key])) {
                $mapaCombinado[$key]['item_base'] = $item; // El item solo existe en el proyecto 2
            }
            $mapaCombinado[$key]['p2'] = $item;
        }

        // Calculamos las diferencias
        foreach ($mapaCombinado as $key => &$value) {
            $p1 = $value['p1'] ?? null;
            $p2 = $value['p2'] ?? null;

            // Ejemplo de cálculo de diferencias (ajusta según tus necesidades)
            $value['diff']['cantidad'] = ($p1['cantidad'] ?? $p1['cantidad_total'] ?? 0) - ($p2['cantidad'] ?? $p2['cantidad_total'] ?? 0);
            $value['diff']['total'] = ($p1['total'] ?? $p1['total_contratado'] ?? 0) - ($p2['total'] ?? $p2['total_contratado'] ?? 0);
            $value['diff']['pagos'] = ($p1['pagos'] ?? 0) - ($p2['pagos'] ?? 0);
            $value['diff']['saldo'] = ($p1['saldo'] ?? 0) - ($p2['saldo'] ?? 0);
        }

        return array_values($mapaCombinado); // Devolvemos como un array indexado
    }

    public function getSemanasAttribute()
    {
        $primerRegistro = $this->proyecto->mano_obra('created_at', 'asc')
            ->first();

        return obtenerSemanasEntreFechas($primerRegistro->fecha_inicio, $this->fecha);

        //return ceil((Carbon::parse($primerRegistro->fecha_inicio)->diffInDays(now()) + 1) / 7);
        //return semanasTranscurridas($primerRegistro->fecha_inicio);
    }
}
