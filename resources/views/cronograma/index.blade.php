@extends('layouts.app')

@section('title', $title_page)

@section('content')
    @include('partials.header_page')
    @include('partials.alerts')
    @php
        $solo_lectura = auth()->user()->esCliente();
    @endphp
    <section class="content" style="padding-bottom: 20px; margin:15px;">
        <div class="">
            <div class="card">
                <ul class="list-group list-group-flush">
                    <li class="list-group-item">
                        <h4 class="mt-2 font-weight-bold">Cronograma</h4>
                    </li>
                </ul>
                <div class="card-body ">
                    <div class="row">
                        <div class="col-md-4 col-12">
                            <div class="form-group">
                                <div class="d-flex">
                                    @unless (auth()->user()->esCliente())
                                        <a href="javascript:void(0);" class="btn btn-dark btn-sm mr-2" data-toggle="modal"
                                            data-backdrop="static" data-keyboard="false" data-target="#modalRubroCronograma">
                                            <i class="fa-light fa-plus"></i> Agregar Actividad
                                        </a>
                                    @endunless
                                    <a href="{{ route('pdf.export.cronograma', $proyecto->id) }}"
                                        class="btn btn-secondary btn-sm mr-2" target="_blank">
                                        <i class="fa-light fa-file-export"></i> Exportar a PDF
                                    </a>
                                </div>
                            </div>
                        </div>

                        {{--  <div class="col-md-8 col-12 ">
                            <div class="form-group form-search form-icon col-md-10 col-12 float-right  p-0">
                                <i class="fal fa-search fa-lg form-control-icon"></i>
                                <input type="text" name="rubros_search" data-proyecto_id="{{ $proyecto->id }}"
                                    class="form-control form-control-round" placeholder="Buscar rubro....">
                            </div>
                        </div> --}}
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" id="table-rubros-cronograma">
                            <thead>
                                <tr>
                                    <th scope="col">Nro.</th>
                                    <th scope="col">Actividades </th>
                                    @for ($i = 1; $i <= $plazo_semanas; $i++)
                                        <th class="text-center {{ $proyecto->semanas_transcurridas == $i ? 'pintar-semana-en-curso' : '' }}"
                                            data-semana={{ $i }}>
                                            @unless (auth()->user()->esCliente())
                                                <a
                                                    href="{{ route('proyecto.cronograma.actividades.semana', ['proyecto' => $proyecto, 'semana' => $i]) }}">{{ $i }}</a>
                                            @else
                                                {{ $i }}
                                            @endunless
                                        </th>
                                    @endfor
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $nro = 1;
                                @endphp
                                @forelse ($cronograma as $index => $rubro)
                                    <tr id="{{ $index }}">
                                        <td class="aling-middle">{{ $nro }}</td>
                                        <td class="aling-middle{{ $solo_lectura ? '' : ' editar-actividad' }}" id="{{ $rubro['rubro_cronograma_id'] }}"
                                            style="cursor: {{ $solo_lectura ? 'default' : 'pointer' }};">
                                            {{ $rubro['rubro_cronograma_nombre'] }}
                                        </td>
                                        @for ($i = 1; $i <= $plazo_semanas; $i++)
                                            @php
                                                $tiene_dias = isset($rubro['semanas'][$i]);
                                                $contenido_popover = '';
                                                if ($solo_lectura && $tiene_dias) {
                                                    $observacionesSemana = $rubro['observaciones'][$i] ?? [];
                                                    $conObservaciones = collect($observacionesSemana)
                                                        ->filter(fn ($obs) => $obs !== '')
                                                        ->isNotEmpty();
                                                    if ($conObservaciones) {
                                                        $lineasPopover = [];
                                                        foreach ($rubro['semanas'][$i] as $dia) {
                                                            $obs = $observacionesSemana[$dia] ?? '';
                                                            $lineasPopover[] = e($dia) . ($obs !== '' ? ': ' . e($obs) : '');
                                                        }
                                                        $contenido_popover = implode('<br>', $lineasPopover);
                                                    } else {
                                                        $contenido_popover = e(implode(', ', $rubro['semanas'][$i]));
                                                    }
                                                }
                                            @endphp
                                            <td class="aling-middle text-center{{ $solo_lectura ? '' : ' editar-rubro' }} {{ $tiene_dias ? 'pintado_pendiente' : '' }}"
                                                data-dias="{{ $tiene_dias ? implode(', ', $rubro['semanas'][$i]) : '' }}"
                                                data-rubro="{{ $tiene_dias ? $rubro['rubro_cronograma_id'] : '' }}"
                                                data-semana="{{ $tiene_dias ? $i : '' }}"
                                                @if ($solo_lectura && $tiene_dias)
                                                    {{-- Sólo lectura para el Cliente: al hacer clic ve los días de esa semana. --}}
                                                    data-toggle="popover" data-trigger="focus" data-placement="top"
                                                    tabindex="0" role="button"
                                                    title="Semana {{ $i }}"
                                                    data-content="{!! $contenido_popover !!}"
                                                @endif
                                                style="cursor:{{ $solo_lectura ? ($tiene_dias ? 'pointer' : 'default') : 'pointer' }};">
                                                @if ($tiene_dias)
                                                    {{ $nro }}
                                                @else
                                                    -
                                                @endif
                                            </td>
                                        @endfor
                                    </tr>
                                    @php
                                        $nro += 1;
                                    @endphp
                                @empty
                                    <tr>
                                        <td colspan="{{ $plazo_semanas + 2 }}" class="text-center">No existen datos para
                                            mostrar.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @unless (auth()->user()->esCliente())
                            <tfoot>
                                <table class="table table-bordered ">
                                    <tr>
                                        <th>presupuesto</th>
                                        <th class="text-center">etapa ESTRUCTURAl</th>
                                        <th class="text-center">Etapa OBRA GRIS</th>
                                        <th class="text-center">ETAPA DE ACABADOS</th>
                                        <th class="text-center">TOTALES</th>
                                    </tr>

                                    <tr>
                                        <th>contemplado</th>
                                        <td class="text-center">
                                            $ {{ number_format($total_estructural, 4) }}
                                        </td>
                                        <td class="text-center">
                                            $ {{ number_format($total_obra_gris, 4) }}
                                        </td>
                                        <td class="text-center">
                                            $ {{ number_format($total_acabados, 4) }}
                                        </td>
                                        <td class="text-center">
                                            $
                                            {{ number_format($total, 4) }}
                                        </td>
                                    </tr>
                                    {{-- totales adquisisicones, mano de obra, contratista --}}
                                    <tr>
                                        <th>ejecutado</th>
                                        <td class="aling-middle text-center">
                                            $ {{ number_format($totales_estructural['total_general'], 4) }}
                                        </td>
                                        <td class="aling-middle text-center">
                                            $ {{ number_format($totales_obra_gris['total_general'], 4) }}
                                        </td>
                                        <td class="aling-middle text-center">
                                            $ {{ number_format($totales_acabados['total_general'], 4) }}
                                        </td>
                                        <td class="aling-middle text-center">
                                            $
                                            {{ number_format($totales_acabados['total_general'] + $totales_obra_gris['total_general'] + $totales_estructural['total_general'], 4) }}
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>PENDIENTE DE ejeCUCIÓN</th>
                                        <td colspan="5" class="text-center">
                                            $
                                            {{ number_format($total - ($totales_acabados['total_general'] + $totales_obra_gris['total_general'] + $totales_estructural['total_general']), 4) }}
                                        </td>
                                    </tr>

                                </table>
                            </tfoot>
                            @endunless
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@unless ($solo_lectura)
    {{-- El perfil Cliente es de sólo lectura: no se incluye el modal de alta de actividades. --}}
    @include('modals.rubro_cronograma_modal', [
        'plazo_semanas',
        $plazo_semanas,
        'rubros_cronograma',
        $rubros_cronograma,
    ])
@endunless

@section('scripts')
    <script src="{{ asset_version('js/cronograma_scripts.js') }}" type="module"></script>
@endsection
