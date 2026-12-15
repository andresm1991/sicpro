<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ReporteriaController;

Route::group(['prefix' => 'reportes', 'as' => 'reporte.'], function () {
    Route::get('/', [ReporteriaController::class, 'index'])->name('index')->middleware('permission:reporteria.ver');

    // Adquisiciones
    Route::group(['middleware' => 'permission:reporteria.adquisiciones.ver'], function () {
        Route::get('/adquisiciones', [ReporteriaController::class, 'reporteAdquisiciones'])->name('adquisiciones');
        Route::get('/datos-filtro-reporte-adquisiciones', [ReporteriaController::class, 'filtroReportesAdquisiciones']);
        Route::get('/filtro-reporte-adquisiciones/subproyectos/{proyecto}/{tipo}', [ReporteriaController::class, 'filtroSubProyectosAdquisiciones']);
        Route::post('/visulizar-reporte-adquisiciones', [ReporteriaController::class, 'visualizarReporteAdquisiciones']);
        Route::post('obtener_detalle', [ReporteriaController::class, 'obtenerDetalle']);
        Route::get('/adquisiciones/{adquisicion}/factura', [ReporteriaController::class, 'facturaAdquisicion'])->name('adquisiciones.factura');
    });

    // Gasolina camioneta
    Route::group(['middleware' => 'permission:reporteria.gasolina.ver'], function () {
        Route::get('/gasolina-camioneta', [ReporteriaController::class, 'reporteGasolinaCamioneta'])->name('gasolina.camioneta');
        Route::post('/visulizar-reporte-gasolina', [ReporteriaController::class, 'visualizarReporteGasolinaCamioneta']);
    });

    // Solicitudes y reposiciones
    Route::group(['middleware' => 'permission:reporteria.solicitudes.ver'], function () {
        Route::get('/eventualidades', [ReporteriaController::class, 'reporteAusenciasReposiciones'])->name('eventualidades');
        Route::post('/visulizar-reporte-solicitudes', [ReporteriaController::class, 'visualizarSolicitudes']);
    });

    // Caja
    Route::group(['middleware' => 'permission:reporteria.caja.ver'], function () {
        Route::get('/flujo-de-efectivo', [ReporteriaController::class, 'reporteCaja'])->name('caja');
        Route::post('/visulizar-reporte-caja', [ReporteriaController::class, 'visualizarReporteCaja']);
        Route::post('/guardar-revision-caja', [ReporteriaController::class, 'guardarRevisionCaja']);
    });
});
