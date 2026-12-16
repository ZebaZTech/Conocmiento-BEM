<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoriaController;
use App\Http\Controllers\Api\V1\ColombiaController;
use App\Http\Controllers\Api\V1\ResumenController;
use App\Http\Controllers\Api\V1\SesionEnfoqueController;
use App\Http\Controllers\Api\V1\TareaController;
use App\Http\Controllers\Api\V2\DiagnosticoController;
use App\Http\Controllers\Api\V2\ReporteController;
use App\Http\Controllers\Api\V2\ResumenController as ResumenControllerV2;
use App\Http\Controllers\Api\V2\TareaController as TareaControllerV2;
use App\Http\Middleware\LogApiRequests;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware([LogApiRequests::class, 'throttle:api'])->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.logout');
        Route::get('/me', [AuthController::class, 'me'])->name('api.v1.me');

        Route::patch('/tareas/{task}/completar', [TareaController::class, 'complete'])
            ->name('api.v1.tareas.completar');
        Route::apiResource('tareas', TareaController::class)
            ->parameters(['tareas' => 'task'])
            ->names('api.v1.tareas');

        Route::apiResource('categorias', CategoriaController::class)
            ->parameters(['categorias' => 'category'])
            ->names('api.v1.categorias');

        Route::apiResource('sesiones-enfoque', SesionEnfoqueController::class)
            ->parameters(['sesiones-enfoque' => 'focusSession'])
            ->names('api.v1.sesiones-enfoque');

        Route::get('/resumen', ResumenController::class)->name('api.v1.resumen');

        Route::get('/colombia/departamentos', [ColombiaController::class, 'departamentos'])
            ->name('api.v1.colombia.departamentos.index');
        Route::get('/colombia/departamentos/{id}/ciudades', [ColombiaController::class, 'ciudades'])
            ->whereNumber('id')
            ->name('api.v1.colombia.departamentos.ciudades');
        Route::get('/colombia/departamentos/{id}', [ColombiaController::class, 'departamento'])
            ->whereNumber('id')
            ->name('api.v1.colombia.departamentos.show');
    });
});

Route::prefix('v2')->middleware([LogApiRequests::class, 'throttle:api'])->group(function () {
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/tareas', [TareaControllerV2::class, 'index'])->name('api.v2.tareas.index');
        Route::get('/tareas/{task}', [TareaControllerV2::class, 'show'])->name('api.v2.tareas.show');
        Route::get('/resumen', ResumenControllerV2::class)->name('api.v2.resumen');
        Route::get('/reportes/tareas.xlsx', [ReporteController::class, 'tareasXlsx'])->name('api.v2.reportes.tareas.xlsx');
        Route::get('/reportes/tareas.pdf', [ReporteController::class, 'tareasPdf'])->name('api.v2.reportes.tareas.pdf');
        Route::get('/reportes/resumen.xlsx', [ReporteController::class, 'resumenXlsx'])->name('api.v2.reportes.resumen.xlsx');
        Route::get('/diagnostico/error', DiagnosticoController::class)->name('api.v2.diagnostico.error');
    });
});
