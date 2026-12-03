<?php

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

function colombiaDepartmentData(): array
{
    return [
        [
            'id' => 1,
            'name' => 'Antioquia',
            'description' => 'Departamento de Antioquia',
            'population' => 6400000,
            'surface' => 63612,
            'phonePrefix' => '604',
            'cityCapitalId' => 1,
        ],
        [
            'id' => 2,
            'name' => 'Cundinamarca',
            'description' => 'Departamento de Cundinamarca',
            'population' => 2900000,
            'surface' => 24210,
            'phonePrefix' => '601',
            'cityCapitalId' => 2,
        ],
        [
            'id' => 3,
            'name' => 'Valle del Cauca',
            'description' => 'Departamento del Valle del Cauca',
            'population' => 4500000,
            'surface' => 22140,
            'phonePrefix' => '602',
            'cityCapitalId' => 3,
        ],
    ];
}

function colombiaCityData(): array
{
    return [
        [
            'id' => 1,
            'name' => 'Medellin',
            'description' => 'Capital de Antioquia',
            'population' => 2500000,
            'surface' => 380,
            'postalCode' => '050001',
            'departmentId' => 1,
        ],
        [
            'id' => 2,
            'name' => 'Bello',
            'description' => 'Municipio de Antioquia',
            'population' => 500000,
            'surface' => 142,
            'postalCode' => '051001',
            'departmentId' => 1,
        ],
        [
            'id' => 3,
            'name' => 'Envigado',
            'description' => 'Municipio de Antioquia',
            'population' => 230000,
            'surface' => 50,
            'postalCode' => '055421',
            'departmentId' => 1,
        ],
    ];
}

beforeEach(function () {
    Cache::flush();
});

test('los endpoints de colombia requieren autenticacion', function () {
    Http::fake();

    $this->getJson('/api/v1/colombia/departamentos')->assertUnauthorized();
    $this->getJson('/api/v1/colombia/departamentos/1')->assertUnauthorized();
    $this->getJson('/api/v1/colombia/departamentos/1/ciudades')->assertUnauthorized();
});

test('el listado de departamentos es paginado y devuelve meta', function () {
    Sanctum::actingAs(User::factory()->create());

    Http::fake([
        'https://api-colombia.com/api/v1/Department' => Http::response(colombiaDepartmentData()),
    ]);

    $this->getJson('/api/v1/colombia/departamentos?per_page=2')
        ->assertOk()
        ->assertJsonStructure([
            'data',
            'links',
            'meta' => ['current_page', 'from', 'last_page', 'per_page', 'to', 'total'],
        ])
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Antioquia')
        ->assertJsonPath('data.0.phone_prefix', '604')
        ->assertJsonPath('data.0.capital_city_id', 1);
});

test('el listado de departamentos filtra por nombre sin distinguir mayusculas', function () {
    Sanctum::actingAs(User::factory()->create());

    Http::fake([
        'https://api-colombia.com/api/v1/Department' => Http::response(colombiaDepartmentData()),
    ]);

    $this->getJson('/api/v1/colombia/departamentos?q=ANTIOQUIA')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Antioquia');
});

test('un per_page invalido en departamentos devuelve 422 con error por campo', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/colombia/departamentos?per_page=51')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

test('se puede ver el detalle de un departamento', function () {
    Sanctum::actingAs(User::factory()->create());

    Http::fake([
        'https://api-colombia.com/api/v1/Department/1' => Http::response(colombiaDepartmentData()[0]),
    ]);

    $this->getJson('/api/v1/colombia/departamentos/1')
        ->assertOk()
        ->assertJsonPath('data.id', 1)
        ->assertJsonPath('data.name', 'Antioquia')
        ->assertJsonPath('data.phone_prefix', '604')
        ->assertJsonPath('data.capital_city_id', 1)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.remember_token')
        ->assertJsonMissingPath('data.user_id');
});

test('un departamento inexistente en la api externa devuelve 404', function () {
    Sanctum::actingAs(User::factory()->create());

    Http::fake([
        'https://api-colombia.com/api/v1/Department/999' => Http::response([], 404),
    ]);

    $this->getJson('/api/v1/colombia/departamentos/999')
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso no encontrado.');
});

test('el listado de ciudades de un departamento es paginado', function () {
    Sanctum::actingAs(User::factory()->create());

    Http::fake([
        'https://api-colombia.com/api/v1/Department/1/cities' => Http::response(colombiaCityData()),
    ]);

    $this->getJson('/api/v1/colombia/departamentos/1/ciudades?per_page=2')
        ->assertOk()
        ->assertJsonStructure([
            'data',
            'links',
            'meta' => ['current_page', 'from', 'last_page', 'per_page', 'to', 'total'],
        ])
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Medellin')
        ->assertJsonPath('data.0.postal_code', '050001')
        ->assertJsonPath('data.0.department_id', 1)
        ->assertJsonMissingPath('data.0.password')
        ->assertJsonMissingPath('data.0.remember_token')
        ->assertJsonMissingPath('data.0.user_id');
});

test('el listado de ciudades filtra por nombre sin distinguir mayusculas', function () {
    Sanctum::actingAs(User::factory()->create());

    Http::fake([
        'https://api-colombia.com/api/v1/Department/1/cities' => Http::response(colombiaCityData()),
    ]);

    $this->getJson('/api/v1/colombia/departamentos/1/ciudades?q=BELLO')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Bello');
});

test('un per_page invalido en ciudades devuelve 422 con error por campo', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/colombia/departamentos/1/ciudades?per_page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

test('las peticiones de departamentos se cachean', function () {
    Sanctum::actingAs(User::factory()->create());

    Http::fake([
        'https://api-colombia.com/api/v1/Department' => Http::response(colombiaDepartmentData()),
    ]);

    $this->getJson('/api/v1/colombia/departamentos')->assertOk();
    $this->getJson('/api/v1/colombia/departamentos')->assertOk();

    Http::assertSentCount(1);
});

test('un fallo 500 de la api externa devuelve 503 y no se cachea', function () {
    Sanctum::actingAs(User::factory()->create());

    $fail = true;

    Http::fake(function () use (&$fail) {
        if ($fail) {
            return Http::response([], 500);
        }

        return Http::response(colombiaDepartmentData());
    });

    $this->getJson('/api/v1/colombia/departamentos')
        ->assertStatus(503)
        ->assertJsonPath('message', 'El servicio de API Colombia no está disponible. Intenta de nuevo más tarde.');

    expect(Cache::has('api_colombia.departamentos'))->toBeFalse();

    $fail = false;

    $this->getJson('/api/v1/colombia/departamentos')
        ->assertOk()
        ->assertJsonPath('meta.total', 3);
});

test('una conexion fallida con la api externa devuelve 503 y no se cachea', function () {
    Sanctum::actingAs(User::factory()->create());

    $fail = true;

    Http::fake(function () use (&$fail) {
        if ($fail) {
            throw new ConnectionException('servicio caido');
        }

        return Http::response(colombiaDepartmentData());
    });

    $this->getJson('/api/v1/colombia/departamentos')
        ->assertStatus(503)
        ->assertJsonPath('message', 'El servicio de API Colombia no está disponible. Intenta de nuevo más tarde.')
        ->assertDontSee('servicio caido');

    expect(Cache::has('api_colombia.departamentos'))->toBeFalse();

    $fail = false;

    $this->getJson('/api/v1/colombia/departamentos')
        ->assertOk()
        ->assertJsonPath('meta.total', 3);
});
