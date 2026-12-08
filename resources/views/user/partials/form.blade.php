<div class="form-group row">
    <div class="col-md-2">
        <label class="col-form-label">Nombres <i class="fa-regular fa-asterisk fa-2xs"></i></label>
    </div>

    <div class="col-md-10">
        {{ Form::text('nombres', old('nombres', $user->nombre), ['class' => 'form-control text-capitalize', 'placeholder' => 'Ingrese nombres']) }}
        {!! $errors->first('nombres', '<span class="help-block text-quicksand text-danger">:message</span>') !!}

    </div>
</div>

<div class="form-group row">
    <div class="col-md-2">
        <label class="col-form-label">Usuario <i class="fa-regular fa-asterisk fa-2xs"></i></label>
    </div>

    <div class="col-md-10">
        {{ Form::text('usuario', old('usuario', $user->usuario), ['class' => 'form-control not_blank_space', 'placeholder' => 'Ingrese nombre del usuario', 'id' => 'username']) }}
        {!! $errors->first('usuario', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>

</div>

<div class="row">
    <div class="col-md-2">
        <label class="col-form-label">Contraseña <i class="fa-regular fa-asterisk fa-2xs"></i></label>
    </div>

    <div class="col-md-5 form-group">
        {{ Form::password('password', ['class' => 'form-control', 'placeholder' => $user->id ? 'Actualizar contraseña' : 'Ingresar contraseña']) }}
        {!! $errors->first('password', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>

    <div class="col-md-5 form-group">
        {{ Form::password('confirm_password', ['class' => 'form-control', 'placeholder' => 'Confirmar contraseña']) }}
        {!! $errors->first('confirm_password', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>

</div>

<div class="row">
    <div class=" col-md-2">
        <label class="col-form-label">Contacto</label>
    </div>

    <div class="form-group col-md-3">
        {{ Form::text('telefono', old('telefono'), ['class' => 'form-control solo-numeros', 'placeholder' => 'Ingrese teléfono', 'maxlength' => '10']) }}
        {!! $errors->first('telefono', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>
    <div class="form-group col-md-7">
        {{ Form::text('email', old('email'), ['class' => 'form-control', 'placeholder' => 'Ingrese correo electrónico']) }}
        {!! $errors->first('email', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>
</div>

<div class="row">
    <div class=" col-md-2">
        <label class="col-form-label">Perfil <i class="fa-regular fa-asterisk fa-2xs"></i></label>
    </div>

    <div class="form-group col-md-6">
        {{ Form::select('perfil', $roles, old('perfil', $user->roles->pluck('id')->first()), ['class' => 'show-tick show-menu-arrow form-control  border ', 'data-style' => '', 'id' => 'perfil_usuario', 'data-rol-cliente' => $rol_cliente_id, 'title' => 'Seleccione perfil de usuario']) }}
        {!! $errors->first('perfil', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>
    <div class="form-group col-md-4">
        {{ Form::select('activo', ['1' => 'Activo', '0' => 'Inactivo'], old('activo', $user->activo), ['class' => 'show-tick show-menu-arrow form-control border ', 'data-style' => '', 'title' => 'Seleccione estado']) }}
        {!! $errors->first('activo', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>
</div>

@php
    // El bloque de acceso a proyectos sólo aplica al perfil Cliente.
    $accesos = old('accesos', $accesos ?? []);
    $accesos = collect($accesos)->filter(function ($acceso) {
        return is_array($acceso);
    })->values()->all();
    if (count($accesos) === 0) {
        $accesos = [['proyecto_id' => '', 'subproyecto' => '']];
    }
    $perfil_seleccionado = old('perfil', $user->roles->pluck('id')->first());
    $mostrar_acceso_cliente = (string) $perfil_seleccionado === (string) $rol_cliente_id;
    // Form::select no tiene placeholder: la opción vacía va en la lista.
    $opciones_proyectos = ['' => 'Seleccione proyecto'] + $proyectos->all();
@endphp

<div class="row{{ $mostrar_acceso_cliente ? '' : ' d-none' }}" id="bloque-acceso-cliente"
    {{-- URL relativa: la absoluta usa APP_URL y rompe el ajax en otro host o puerto. --}}
    data-url-subproyectos="{{ route('sistema.users.subproyectos', ['proyecto' => '__PROYECTO__'], false) }}">
    <div class="col-md-2">
        <label class="col-form-label">Acceso a proyectos <i class="fa-regular fa-asterisk fa-2xs"></i></label>
    </div>

    <div class="col-md-10">
        <p class="text-muted mb-2">El perfil Cliente sólo verá los proyectos indicados. Si no eligís subproyecto,
            accede al proyecto completo.</p>
        <style>
            /* select2 mide el ancho al inicializar y deja un px fijo: dentro de la tabla no
               llena la celda y los dos selects quedan de anchos distintos. */
            #tabla-acceso-cliente .select2-container {
                width: 100% !important;
            }
        </style>
        <div class="table-responsive">
            <table class="table table-sm" id="tabla-acceso-cliente">
                <thead>
                    <tr>
                        <th style="width: 45%">Proyecto</th>
                        <th style="width: 45%">Subproyecto (opcional)</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($accesos as $i => $acceso)
                        <tr>
                            <td>
                                {{ Form::select("accesos[$i][proyecto_id]", $opciones_proyectos, $acceso['proyecto_id'] ?? '', ['class' => 'form-control select-proyecto-cliente']) }}
                            </td>
                            <td>
                                {{ Form::select("accesos[$i][subproyecto]", ['' => 'Proyecto completo'] + ($subproyectos_por_proyecto[$acceso['proyecto_id'] ?? ''] ?? []), $acceso['subproyecto'] ?? '', ['class' => 'form-control select-subproyecto-cliente']) }}
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-danger btn-sm btn-quitar-acceso" title="Quitar">
                                    <i class="fa-light fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <button type="button" class="btn btn-dark btn-sm" id="btn-agregar-acceso">
            <i class="fa-light fa-plus"></i> Agregar proyecto
        </button>
        {!! $errors->first('accesos', '<span class="help-block text-quicksand text-danger">:message</span>') !!}
    </div>
</div>

<template id="plantilla-acceso-cliente">
    <tr>
        <td>
            {{ Form::select('accesos[__INDEX__][proyecto_id]', $opciones_proyectos, '', ['class' => 'form-control select-proyecto-cliente']) }}
        </td>
        <td>
            {{ Form::select('accesos[__INDEX__][subproyecto]', ['' => 'Proyecto completo'], '', ['class' => 'form-control select-subproyecto-cliente']) }}
        </td>
        <td class="text-center">
            <button type="button" class="btn btn-danger btn-sm btn-quitar-acceso" title="Quitar">
                <i class="fa-light fa-trash"></i>
            </button>
        </td>
    </tr>
</template>
