@extends('layouts.app')

@section('title', $title_page)

@section('content')
    @include('partials.header_page')
    <section>
        <div class="container d-flex align-items-center justify-content-center full-height">
            <div class="row">
                @can('reporteria.adquisiciones.ver')
                    <div class="max-auto">
                        <a href="{{ route('reporte.adquisiciones') }}" class="nodo">
                            <img src="{{ asset('images/icons/adquisicion.png') }}" alt="">
                            <span>Adquisiciones</span>
                        </a>
                    </div>
                @endcan

                @can('reporteria.gasolina.ver')
                    <div class="max-auto">
                        <a href="{{ route('reporte.gasolina.camioneta') }}" class="nodo">
                            <img src="{{ asset('images/svg/gasolina.svg') }}" alt="">
                            <span>Gasolina camioneta</span>
                        </a>
                    </div>
                @endcan

                @can('reporteria.solicitudes.ver')
                    <div class="max-auto">
                        <a href="{{ route('reporte.eventualidades') }}" class="nodo">
                            <img src="{{ asset('images/svg/reporte.svg') }}" alt="">
                            <span>Solicitudes & resposiciones</span>
                        </a>
                    </div>
                @endcan

                @can('reporteria.caja.ver')
                    <div class="max-auto">
                        <a href="{{ route('reporte.caja') }}" class="nodo">
                            <img src="{{ asset('images/svg/flujo-de-dinero.svg') }}" alt="">
                            <span>Caja</span>
                        </a>
                    </div>
                @endcan


            </div>
        </div>
    </section>
@endsection
