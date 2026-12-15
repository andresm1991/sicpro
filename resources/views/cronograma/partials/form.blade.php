<div class="row">
    @php
        $esCliente = auth()->user()->esCliente();
    @endphp
    <div class="col-12">
        @include('partials.alerts')
    </div>


    <div class="table-responsive">
        <table class="table table-bordered table-hover">
            <thead class="thead-dark">
                <tr>
                    <th scope="col">Rubro</th>

                    @foreach ($diasSemana as $dia)
                        <th>{{ ucfirst($dia) }}</th>
                    @endforeach
                    <th scope="col">Observaciones</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tablaDatos as $rubro => $dias)
                    <tr>
                        <td>{{ $rubro }}</td>
                        @foreach ($diasSemana as $dia)
                            <td class="{{ ($dias[$dia]['id'] ?? null) ? 'bg-success' : '' }}"></td>
                            @unless ($esCliente)
                                {!! Form::hidden("dias[$dia]['id']", $dias[$dia]['id'] ?? 'null') !!}
                            @endunless
                        @endforeach
                        <td class="aling-middle">
                            @php
                                $observacionesRubro = [];
                                foreach ($diasSemana as $dia) {
                                    $observacion = $dias[$dia]['observacion'] ?? '';
                                    if ($observacion !== '' && $observacion !== null) {
                                        $observacionesRubro[] = ucfirst($dia) . ': ' . $observacion;
                                    }
                                }
                            @endphp
                            {{ implode(' | ', $observacionesRubro) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

</div>
