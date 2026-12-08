@extends('layouts.app')

@section('title', $title_page)

@section('content')
    @include('partials.header_page')
    <section>
        @include('partials.alerts')
        <div class="container">
            <div class="row align-items-center">
                @unless (auth()->user()->esCliente())
                    <div class="col-sm-12 text-center">
                        <a href="{{ route('proyecto.create', ['tipo' => $tipo, 'tipo_id' => $tipo_id]) }}"
                            class="btn btn-dark btn-h50">Agregar
                            Proyecto </a>
                    </div>
                @endunless
                @forelse ($proyectos as $proyecto)
                    <div class="content-card">
                        <div class="card neumorphism ">
                            <div class="image-container">
                                <div class="loader"></div>
                                <img src="{{ doTemporaryUrl($proyecto->portada) }}" class="card-img-top" alt="portada"
                                    onload="imageLoaded(this)">
                            </div>
                            <div class="card-body">
                                <div class="card-title">
                                    <h5 class="text-truncate text-capitalize">{{ $proyecto->nombre_proyecto }}</h5>
                                    <small
                                        class="badge {{ $proyecto->estado->slug == 'estados.proyectos.finalizado' ? 'badge-success' : ($proyecto->estado->slug == 'estados.proyectos.pendiente' ? 'badge-info' : 'badge-warning') }}">{{ $proyecto->estado->descripcion ?? 'Sin estado' }}</small>
                                </div>
                                <h6 class="card-text text-truncate-max-line-1 no-margin-bottom">
                                    Tipo proyecto:
                                    <span class="font-weight-normal">{{ $proyecto->tipo_proyecto->descripcion }}</span>
                                </h6>
                                <h6 class="card-text text-truncate-max-line-1 no-margin-bottom">Dirección:
                                    <span class="font-weight-normal">{{ $proyecto->direccion }}</span>
                                </h6>
                                <h6 class="card-text text-truncate-max-line-1 ">Fecha Finalización:
                                    <span class="font-weight-normal">{{ $proyecto->fecha_finalizacion }}</span>
                                </h6>
                                <div class="col-12 text-center">
                                    <a href="{{ route('proyecto.view', ['tipo' => $tipo, 'tipo_id' => $tipo_id, 'proyecto' => $proyecto]) }}"
                                        class="btn btn-secondary">Más información</a>
                                </div>

                            </div>
                        </div>
                    </div>
                @empty
                    <div class=" mx-auto d-flex justify-content-center align-items-center full-height">
                        <div class="row text-center">
                            <div class="col-12">
                                <h4 class="text-white ">
                                    No existen proyectos registrados.
                                </h4>
                            </div>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>
    </section>
@endsection
