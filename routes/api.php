<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoriaController;
use App\Http\Controllers\Api\V1\ColombiaController;
use App\Http\Controllers\Api\V1\ResumenController;
use App\Http\Controllers\Api\V1\SesionEnfoqueController;
use App\Http\Controllers\Api\V1\TareaController;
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
