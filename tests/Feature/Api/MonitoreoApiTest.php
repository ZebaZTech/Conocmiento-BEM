<?php

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;

test('el log incluye el cliente móvil cuando la cabecera X-Cliente es válida', function () {
    Log::spy();

    Sanctum::actingAs(User::factory()->create());

    $this->withHeaders(['X-Cliente' => 'movil'])->getJson('/api/v1/me')->assertOk();

    Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
        return $message === 'API request'
            && ($context['route'] ?? null) === 'api.v1.me'
            && ($context['client'] ?? null) === 'movil';
    });
});

test('el log registra client null cuando la cabecera X-Cliente es inválida', function () {
    Log::spy();

    Sanctum::actingAs(User::factory()->create());

    $this->withHeaders(['X-Cliente' => 'Movil Invalido!'])->getJson('/api/v1/me')->assertOk();

    Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
        return $message === 'API request'
            && ($context['route'] ?? null) === 'api.v1.me'
            && array_key_exists('client', $context)
            && $context['client'] === null;
    });
});

test('la sonda devuelve 404 cuando la variable está apagada', function () {
    config(['services.monitoreo.sonda_activa' => false]);

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v2/diagnostico/error')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Recurso no encontrado.']);
});

test('la sonda requiere autenticación', function () {
    $this->getJson('/api/v2/diagnostico/error')->assertUnauthorized();
});

test('la sonda devuelve 500 cuando la variable está encendida y hay token válido', function () {
    config(['services.monitoreo.sonda_activa' => true]);

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v2/diagnostico/error')->assertStatus(500);
});

test('la sonda no aparece en la documentación v2', function () {
    ini_set('memory_limit', '256M');

    $document = $this->get('/docs/api/v2.json')->assertOk()->json();

    expect(array_keys($document['paths']))->toEqualCanonicalizing([
        '/v2/tareas',
        '/v2/tareas/{task}',
        '/v2/resumen',
        '/v2/reportes/tareas.xlsx',
        '/v2/reportes/tareas.pdf',
        '/v2/reportes/resumen.xlsx',
    ]);
});
