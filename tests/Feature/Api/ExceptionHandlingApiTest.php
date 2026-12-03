<?php

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

test('authorization exception devuelve 403 con el mensaje esperado', function () {
    Route::middleware('auth:sanctum')->prefix('api/v1')->get('/exception-authorization', function () {
        throw new AuthorizationException('No autorizado interno');
    });

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/exception-authorization')
        ->assertForbidden()
        ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');
});

test('model not found exception devuelve 404 con el mensaje esperado', function () {
    Route::middleware('auth:sanctum')->prefix('api/v1')->get('/exception-model-not-found', function () {
        throw new ModelNotFoundException('No encontrado interno');
    });

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/exception-model-not-found')
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso no encontrado.');
});

test('un error inesperado devuelve 500 sin filtrar detalles', function () {
    Route::middleware('auth:sanctum')->prefix('api/v1')->get('/exception-runtime', function () {
        throw new RuntimeException('dato-secreto');
    });

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/exception-runtime')
        ->assertStatus(500)
        ->assertJsonPath('message', 'Error interno del servidor.')
        ->assertDontSee('dato-secreto');
});
