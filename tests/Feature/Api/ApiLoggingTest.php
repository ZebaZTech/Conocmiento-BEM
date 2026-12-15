<?php

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Logtail\Monolog\LogtailHandler;
use Monolog\Processor\PsrLogMessageProcessor;
use Psr\Log\LoggerInterface;

test('una petición a la API registra un log con el contexto mínimo', function () {
    Log::spy();

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/me')->assertOk();

    Log::shouldHaveReceived('info')->withArgs(function ($message, $context) use ($user) {
        return $message === 'API request'
            && $context['method'] === 'GET'
            && $context['path'] === '/api/v1/me'
            && $context['status'] === 200
            && is_numeric($context['duration_ms'])
            && $context['user_id'] === $user->id
            && $context['route'] === 'api.v1.me';
    });
});

test('el contexto del log no contiene datos personales ni credenciales', function () {
    Log::spy();

    User::factory()->create([
        'email' => 'secret@example.com',
        'password' => bcrypt('secret-password'),
    ]);

    $this->withHeaders(['Authorization' => 'Bearer secret-token'])
        ->postJson('/api/v1/login', [
            'email' => 'secret@example.com',
            'password' => 'secret-password',
            'device_name' => 'test',
        ])
        ->assertOk();

    Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
        if ($message !== 'API request') {
            return false;
        }

        if (array_keys($context) !== ['method', 'path', 'status', 'duration_ms', 'user_id', 'route', 'client']) {
            return false;
        }

        $encodedContext = json_encode($context);

        foreach (['secret@example.com', 'secret-password', 'secret-token', 'authorization', 'email', 'password', 'token'] as $sensitiveValue) {
            if (str_contains((string) $encodedContext, $sensitiveValue)) {
                return false;
            }
        }

        return true;
    });
});

test('una respuesta 404 se registra como warning', function () {
    Log::spy();

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas/999999')->assertNotFound();

    Log::shouldHaveReceived('warning')->withArgs(function ($message, $context) {
        return $message === 'API request'
            && $context['method'] === 'GET'
            && $context['path'] === '/api/v1/tareas/999999'
            && $context['status'] === 404
            && $context['user_id'] !== null;
    });
});

test('la aplicación funciona con el token de Better Stack vacío', function () {
    expect((string) env('BETTER_STACK_SOURCE_TOKEN'))->toBe('')
        ->and(config('logging.default'))->toBe('single')
        ->and(config('logging.channels.betterstack.handler'))->toBe(LogtailHandler::class)
        ->and(config('logging.channels.betterstack.processors'))->toContain(PsrLogMessageProcessor::class);

    expect(Log::channel('betterstack'))->toBeInstanceOf(LoggerInterface::class);
});
