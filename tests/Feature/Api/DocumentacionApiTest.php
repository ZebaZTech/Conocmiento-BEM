<?php

ini_set('memory_limit', '256M');

test('la documentación de la API es pública y describe todas las rutas v1', function () {
    $this->get('/docs/api')
        ->assertOk()
        ->assertSee('Focus Work API');

    $document = $this->get('/docs/api.json')->assertOk()->json();

    expect($document)->toHaveKeys(['openapi', 'info', 'paths', 'components'])
        ->and($document['info']['title'])->toBe('Focus Work API')
        ->and($document['info']['version'])->toBe('1.0.0')
        ->and($document['openapi'])->toStartWith('3.');

    expect(array_keys($document['paths']))->toEqualCanonicalizing([
        '/v1/login',
        '/v1/logout',
        '/v1/me',
        '/v1/tareas',
        '/v1/tareas/{task}',
        '/v1/tareas/{task}/completar',
        '/v1/categorias',
        '/v1/categorias/{category}',
        '/v1/sesiones-enfoque',
        '/v1/sesiones-enfoque/{focusSession}',
        '/v1/resumen',
        '/v1/colombia/departamentos',
        '/v1/colombia/departamentos/{id}',
        '/v1/colombia/departamentos/{id}/ciudades',
    ]);

    expect(data_get($document, ['components', 'securitySchemes', 'bearerAuth']))->toMatchArray([
        'type' => 'http',
        'scheme' => 'bearer',
    ]);

    expect(data_get($document, ['paths', '/v1/login', 'post', 'security']))->toBe([]);

    foreach ($document['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            expect($operation['responses']['429']['description'] ?? null)
                ->toBe('Demasiadas peticiones. Inténtalo de nuevo en unos segundos.');

            if ($path === '/v1/login') {
                continue;
            }

            expect($operation['security'][0] ?? [])->toHaveKey('bearerAuth')
                ->and($operation['responses']['401']['description'] ?? null)
                ->toBe('No autenticado. Envía un token Bearer válido.');
        }
    }

    expect(collect($document['tags'])->pluck('name')->all())->toBe([
        'Autenticación',
        'Tareas',
        'Categorías',
        'Sesiones de enfoque',
        'Resumen',
        'Colombia',
    ]);

    $taskParameters = collect(data_get($document, ['paths', '/v1/tareas', 'get', 'parameters']))
        ->pluck('name')
        ->all();

    expect($taskParameters)->toEqualCanonicalizing([
        'estado',
        'categoria_id',
        'q',
        'desde',
        'hasta',
        'orden',
        'direccion',
        'per_page',
    ]);

    $sessionParameters = collect(data_get($document, ['paths', '/v1/sesiones-enfoque', 'get', 'parameters']))
        ->pluck('name')
        ->all();

    expect($sessionParameters)->toEqualCanonicalizing([
        'tarea_id',
        'completada',
        'desde',
        'hasta',
        'per_page',
    ]);

    expect(data_get($document, ['paths', '/v1/login', 'post', 'requestBody', 'content', 'application/json', 'examples']))
        ->toHaveKey('login')
        ->and(data_get($document, ['paths', '/v1/tareas', 'post', 'responses', '201', 'content', 'application/json', 'examples']))
        ->toHaveKey('crear-tarea')
        ->and(data_get($document, ['paths', '/v1/sesiones-enfoque', 'post', 'responses', '201', 'content', 'application/json', 'examples']))
        ->toHaveKey('crear-sesion');

    $json = json_encode($document, JSON_UNESCAPED_UNICODE);

    expect(preg_match('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', $json))->toBe(0);

    $schemas = collect($document['components']['schemas'])
        ->reject(fn ($schema, $name) => str_ends_with($name, 'Request'));

    $propertyNames = [];

    $collectProperties = function ($node) use (&$collectProperties, &$propertyNames): void {
        if (! is_array($node)) {
            return;
        }

        foreach ($node['properties'] ?? [] as $name => $property) {
            $propertyNames[] = $name;
            $collectProperties($property);
        }

        foreach (['items', 'anyOf', 'oneOf', 'allOf', 'additionalProperties'] as $key) {
            if (isset($node[$key])) {
                $collectProperties($node[$key]);
            }
        }
    };

    foreach ($schemas as $schema) {
        $collectProperties($schema);
    }

    expect($propertyNames)->not->toContain('password')
        ->not->toContain('remember_token')
        ->not->toContain('user_id');

    expect(data_get($document, ['components', 'schemas', 'TaskResource', 'properties', 'id', 'type']))->toBe('integer')
        ->and(data_get($document, ['components', 'schemas', 'UserResource', 'properties', 'id', 'type']))->toBe('integer')
        ->and(data_get($document, ['components', 'schemas', 'DepartamentoResource', 'properties', 'id', 'type']))->toContain('integer');
});
