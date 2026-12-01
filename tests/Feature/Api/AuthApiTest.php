<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

test('un login correcto devuelve token y usuario sin datos sensibles', function () {
    $user = User::factory()->create(['email' => 'api-login-ok@example.com']);

    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'test-device',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'token',
                'token_type',
                'expires_at',
                'user' => ['id', 'name', 'email', 'role', 'plan', 'created_at'],
            ],
        ])
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.email', $user->email)
        ->assertJsonPath('data.user.role', 'usuario')
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('data.user.password')
        ->assertJsonMissingPath('data.user.remember_token');

    expect($response->json('data.token'))->toBeString()
        ->and($response->json('data.expires_at'))->not->toBeNull();
});

test('un login con credenciales incorrectas devuelve 422', function () {
    User::factory()->create(['email' => 'api-login-bad@example.com']);

    $this->postJson('/api/v1/login', [
        'email' => 'api-login-bad@example.com',
        'password' => 'wrong-password',
        'device_name' => 'test-device',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Las credenciales proporcionadas no son correctas.')
        ->assertJsonValidationErrors('email');
});

test('un login sin campos devuelve 422 con errores por campo', function () {
    $this->postJson('/api/v1/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password', 'device_name']);
});

test('me sin token devuelve 401 en json', function () {
    $this->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'No autenticado.');
});

test('me con token devuelve el usuario autenticado y su rol', function () {
    $user = User::factory()->admin()->create(['email' => 'api-me@example.com']);
    $token = $user->createToken('me-device')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonMissingPath('data.password');
});

test('logout revoca solo el token usado en la peticion', function () {
    $user = User::factory()->create(['email' => 'api-logout@example.com']);
    $token = $user->createToken('logout-device')->plainTextToken;
    $tokenId = explode('|', $token)[0];

    $this->withToken($token)
        ->postJson('/api/v1/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Sesión cerrada correctamente.');

    expect(PersonalAccessToken::find($tokenId))->toBeNull();

    Auth::forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'No autenticado.');
});

test('el sexto login consecutivo devuelve 429', function () {
    $email = 'api-rate-limit@example.com';
    User::factory()->create(['email' => $email]);

    $payload = [
        'email' => $email,
        'password' => 'password',
        'device_name' => 'rate-device',
    ];

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/login', $payload)->assertOk();
    }

    $this->postJson('/api/v1/login', $payload)
        ->assertStatus(429)
        ->assertJsonPath('message', 'Demasiadas peticiones. Inténtalo de nuevo en unos segundos.');
});

test('una ruta inexistente bajo api v1 devuelve 404 en json', function () {
    $this->getJson('/api/v1/ruta-inexistente')
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso no encontrado.');
});

test('la expiracion de sanctum esta configurada', function () {
    expect(config('sanctum.expiration'))->toBe(1440);
});
