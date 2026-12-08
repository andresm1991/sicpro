$(function () {
    /**
    * Eliminar usuario
    * @param user id
    * return JSON
   */
    $(document).on('click', '.delete-user', function () {
        var csrf = $('meta[name="csrf-token"]').attr('content');
        var $this = $(this);
        var id = $(this).attr('id');

        Swal.fire({
            title: '¿Esta Seguro?',
            text: "Una vez se elimina el registro no podrá recuperarlo.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Si, deseo Eliminarlo',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.value) {
                $.ajax({
                    url: 'usuarios/eliminar/' + id,
                    headers: { 'X-CSRF-TOKEN': csrf },
                    type: 'DELETE',
                    dataType: 'json',
                })
                    .done(function (data) {
                        if (data.success) {
                            Toast.fire({
                                icon: 'success',
                                title: data.message,
                            });

                            $("#" + id).remove();

                            if ($('tbody').children().length == 0) {
                                $('tbody').html('<tr>' +
                                    '<td colspan = "6" class="text-center text-danger"><strong>No se encontraron datos para mostrar.</strong></td>' +
                                    '</tr>');
                            }
                        } else {
                            Swal.fire(
                                'Error!',
                                data.message,
                                'error'
                            )
                        }

                    })
                    .fail(function () {
                        Swal.fire(
                            'Error Inesperado!',
                            'No se pudo realizar la acción de eliminado, comuníquese con el administrador del sistema.',
                            'error'
                        )
                    });
            }
        })
    });

    /**
     * Buscar Usuario
     * @param String
     * return JSON
    */
    $('input:text[name=users_search]').on('keyup', function () {
        var csrf = $('meta[name="csrf-token"]').attr('content');
        var $value = $(this).val();

        $.ajax({
            url: 'usuarios/buscar',
            headers: { 'X-CSRF-TOKEN': csrf },
            type: 'GET',
            data: { 'text': $value },
            beforeSend: function () {
            },
            success: function (data) {
                $('tbody').html(data);
            }
        }).fail(function (jqXHR, textStatus, errorThrown) {
            var errors = JSON.parse(jqXHR.responseText);
            console.log(errors)
        });
    });

    /**
     * Acceso a proyectos del perfil Cliente.
     * El bloque sólo se muestra cuando el perfil elegido es Cliente y cada
     * fila asigna un proyecto con un subproyecto opcional.
     */
    var bloqueAcceso = document.getElementById('bloque-acceso-cliente');
    if (!bloqueAcceso) {
        return;
    }

    var perfilUsuario = document.getElementById('perfil_usuario');
    var tablaAcceso = document.getElementById('tabla-acceso-cliente').querySelector('tbody');
    var plantillaAcceso = document.getElementById('plantilla-acceso-cliente');
    var indiceAcceso = tablaAcceso.querySelectorAll('tr').length;

    var alternarBloqueAcceso = function () {
        // El select de perfil lo controla select2: hay que leer el valor con jQuery,
        // porque select2 dispara `change` por jQuery y no por el evento nativo.
        var valor = perfilUsuario ? String($(perfilUsuario).val() || '') : '';
        var esCliente = valor !== '' && valor === String(perfilUsuario.getAttribute('data-rol-cliente'));
        bloqueAcceso.classList.toggle('d-none', !esCliente);
    };

    var refrescarSelect2 = function (select, seleccionado) {
        if (window.jQuery && $(select).hasClass('select2-hidden-accessible')) {
            $(select).val(seleccionado || '').trigger('change.select2');
        }
    };

    var cargarSubproyectos = function (fila, proyectoId, seleccionado) {
        var select = fila.querySelector('.select-subproyecto-cliente');
        if (!select) {
            return;
        }

        select.innerHTML = '<option value="">Proyecto completo</option>';
        refrescarSelect2(select, '');

        if (!proyectoId) {
            return;
        }

        $.get(bloqueAcceso.dataset.urlSubproyectos.replace('__PROYECTO__', proyectoId), function (data) {
            if (!data || !data.subproyectos) {
                return;
            }

            Object.keys(data.subproyectos).forEach(function (valor) {
                var opcion = document.createElement('option');
                opcion.value = valor;
                opcion.textContent = data.subproyectos[valor];
                select.appendChild(opcion);
            });

            refrescarSelect2(select, seleccionado);
        });
    };

    if (perfilUsuario) {
        $(perfilUsuario).on('change select2:select', alternarBloqueAcceso);
        $(document).on('changed.bs.select', '#perfil_usuario', alternarBloqueAcceso);
        alternarBloqueAcceso();
    }

    // Los selects de las filas se crean y se clonan: se escucha por delegación.
    $(document).on('change', '#tabla-acceso-cliente .select-proyecto-cliente', function () {
        cargarSubproyectos($(this).closest('tr')[0], $(this).val(), '');
    });

    tablaAcceso.addEventListener('click', function (evento) {
        var boton = evento.target.closest('.btn-quitar-acceso');
        if (!boton) {
            return;
        }

        var filas = tablaAcceso.querySelectorAll('tr');
        if (filas.length === 1) {
            $(filas[0].querySelector('.select-proyecto-cliente')).val('').trigger('change.select2');
            filas[0].querySelector('.select-subproyecto-cliente').innerHTML = '<option value="">Proyecto completo</option>';
            refrescarSelect2(filas[0].querySelector('.select-subproyecto-cliente'), '');
            return;
        }

        boton.closest('tr').remove();
    });

    var agregarAcceso = document.getElementById('btn-agregar-acceso');
    if (agregarAcceso) {
        agregarAcceso.addEventListener('click', function () {
            var contenedor = document.createElement('tbody');
            contenedor.innerHTML = plantillaAcceso.innerHTML.replace(/__INDEX__/g, indiceAcceso++).trim();
            var fila = contenedor.querySelector('tr');
            tablaAcceso.appendChild(fila);

            // La plantilla vive en un <template>, así que el init global de
            // `$("select").select2()` no la tocó: se inicializa al insertarla.
            if (window.jQuery && $.fn.select2) {
                $(fila).find('select').select2({ width: '100%' });
            }
        });
    }
});