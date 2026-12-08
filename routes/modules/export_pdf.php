<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GenerarPdfController;

// Documentos internos por proyecto: deny-ONLY para Cliente (`no.cliente`).
// El reporte de Adquisiciones (`reporte/{tipo_reporte}`) y los reportes con
// `permission:` propio (gasolina, solicitudes, caja) quedan como estaban:
// el Cliente conserva su PDF de adquisiciones via su permiso explícito.
Route::group(['prefix' => 'generar-pdf', 'as' => 'pdf.'], function () {
    Route::get('/adquisicion-pdf/{pedido}', [GenerarPdfController::class, 'generarPdfPedido'])->name('adquisicion')->middleware('no.cliente');
    Route::get('/recepcion-pdf/{pedido}', [GenerarPdfController::class, 'generarPdfRecepcion'])->name('recepcion');
    Route::get('/mano-obra-pdf/{mano_obra}', [GenerarPdfController::class, 'planificacionManoObraPDF'])->name('planificacion.mano.obra');
    Route::get('/orden-trabajo-contratista-pdf/{orden_trabajo}', [GenerarPdfController::class, 'ordenTrabajoContratistaPDF'])->name('orden.trabajo.contratista');
    Route::get('/exportar-presupuesto-pdf/{proyecto}', [GenerarPdfController::class, 'exportarPresupuestoPDFD'])->name('export.presupuesto')->middleware(['acceso.proyecto', 'no.cliente']);
    Route::get('/exportar-cronograma-pdf/{proyecto}', [GenerarPdfController::class, 'exportarCronogramaToPDF'])->name('export.cronograma')->middleware('acceso.proyecto');
    Route::get('/exportar-cronograma-actividades-dias-pdf/{proyecto}/{semana}', [GenerarPdfController::class, 'exportarActividadesDiasCronogramaToPDF'])->name('export.cronograma.actividades.dias')->middleware('acceso.proyecto');

    Route::get('/pago-orden-trabajo-pdf/{pago}', [GenerarPdfController::class, 'pagoOrdenTrabajoPDF'])->name('pago.orden.trabajo')->middleware('no.cliente');

    Route::get('/resumen-pago-semanal-pdf/{resumen}', [GenerarPdfController::class, 'pdfResumenPagoSemanal'])->name('resumen.pago.semanal')->middleware('no.cliente');
    Route::post('/reporte/{tipo_reporte}', [GenerarPdfController::class, 'reportAdquisiciones'])->name('reporte.adquisiciones')->middleware('permission:reporteria.adquisiciones.ver');
    Route::post('/reporte-gasolina/{tipo_reporte}', [GenerarPdfController::class, 'reportGaolinaCamioneta'])->name('reporte.gasolina.camnoneta')->middleware('permission:reporteria.gasolina.ver');
    Route::get('/exportar-tareas', [GenerarPdfController::class, 'exportarTareas'])->name('export.tareas')->middleware('no.cliente');

    Route::post('/reporte-solicitudes/{tipo_reporte}', [GenerarPdfController::class, 'reportSolicitudes'])->name('reporte.solicitudes')->middleware('permission:reporteria.solicitudes.ver');
    Route::post('/reporte-caja/{tipo_reporte}', [GenerarPdfController::class, 'reportCaja'])->name('reporte.caja')->middleware('permission:reporteria.caja.ver');


    //** PROFORMAS */
    Route::get('/proformas-pdf/{tipo}/{id}', [GenerarPdfController::class, 'proformas'])->name('proformas')->middleware('no.cliente');
    Route::get('/programa-arquitectonico-pdf/{programa}', [GenerarPdfController::class, 'programaArquitectonicoPDF'])->name('programa.arquitectonico')->middleware('no.cliente');

    //** JPLIMPIEZA */
    Route::get('/presupuesto-jplimpieza/{proyecto}', [GenerarPdfController::class, 'presupuestoJPLimpiezaPDF'])->name('jp.limpieza.presupuesto')->middleware('no.cliente');
    Route::get('/jp-limpieza/mano-obra/{mano_obra}', [GenerarPdfController::class, 'manoObraJPLimpiezaPDF'])->name('jp.limpieza.mano.obra')->middleware('no.cliente');
    Route::get('/jp-limpieza/adquisicion-pdf/{adquisicion}', [GenerarPdfController::class, 'adquisicionJPLimpiezaPDF'])->name('jp.limpieza.adquisicion')->middleware('no.cliente');
    Route::post('/jp-limpieza/reporte-caja/{tipo_reporte}', [GenerarPdfController::class, 'reportCajaJPLimpieza'])->name('reporte.jp.limpieza.caja')->middleware('no.cliente');
});

Route::post('/exportar-reporte/{tipo_reporte}', [GenerarPdfController::class, 'exportarReporteJPLimpieza'])->name('export.reporte.jp.limpieza');

Route::get('/marketing/seguimiento-ventas/contrato/{contrato}/preview', [GenerarPdfController::class, 'previewContratoReserva'])->name('marketing.seguimiento.ventas.contrato.preview')->middleware('no.cliente');

Route::post('/gerencia/reporte/exportar/{tipoReporte}', [GenerarPdfController::class, 'exportarReporteBalancePrime'])->middleware('no.cliente');
