<?php

ini_set('memory_limit', '256M');

test('la documentacion v2 es publica y solo describe rutas v2', function () {
    $this->get('/docs/api/v2')
        ->assertOk()
        ->assertSee('Focus Work API v2');

    $document = $this->get('/docs/api/v2.json')->assertOk()->json();

    expect($document)->toHaveKeys(['openapi', 'info', 'paths', 'components'])
        ->and($document['info']['title'])->toBe('Focus Work API v2')
        ->and($document['info']['version'])->toBe('2.0.0')
        ->and($document['openapi'])->toStartWith('3.');

    expect(array_keys($document['paths']))->toEqualCanonicalizing([
        '/v2/tareas',
        '/v2/tareas/{task}',
        '/v2/resumen',
        '/v2/reportes/tareas.xlsx',
        '/v2/reportes/tareas.pdf',
        '/v2/reportes/resumen.xlsx',
    ]);

    foreach (array_keys($document['paths']) as $path) {
        expect($path)->toStartWith('/v2/');
    }

    $v1 = $this->get('/docs/api.json')->assertOk()->json();

    foreach (array_keys($v1['paths']) as $path) {
        expect($path)->not->toStartWith('/v2/');
    }
});

test('la documentacion v2 documenta seguridad, parametros y errores en espanol', function () {
    $document = $this->get('/docs/api/v2.json')->assertOk()->json();

    foreach ($document['paths'] as $operations) {
        foreach ($operations as $operation) {
            expect($operation['security'][0] ?? [])->toHaveKey('bearerAuth')
                ->and($operation['responses']['401']['description'] ?? null)
                ->toBe('No autenticado. Envía un token Bearer válido.')
                ->and($operation['responses']['429']['description'] ?? null)
                ->toBe('Demasiadas peticiones. Inténtalo de nuevo en unos segundos.');
        }
    }

    expect(data_get($document, ['paths', '/v2/tareas', 'get', 'responses', '422', 'description']))
        ->toBe('Los datos enviados no son válidos.')
        ->and(data_get($document, ['paths', '/v2/tareas/{task}', 'get', 'responses', '403', 'description']))
        ->toBe('No tienes permiso para realizar esta acción.')
        ->and(data_get($document, ['paths', '/v2/tareas/{task}', 'get', 'responses', '404', 'description']))
        ->toBe('Recurso no encontrado.');

    expect(collect($document['tags'])->pluck('name')->all())
        ->toEqualCanonicalizing(['Tareas', 'Resumen', 'Reportes']);

    expect(data_get($document, ['paths', '/v2/reportes/tareas.xlsx', 'get', 'responses', '422', 'description']))
        ->toBe('Los datos enviados no son válidos.')
        ->and(data_get($document, ['paths', '/v2/reportes/tareas.xlsx', 'get', 'responses', '200', 'content', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'schema']))
        ->toMatchArray(['type' => 'string', 'format' => 'binary'])
        ->and(data_get($document, ['paths', '/v2/reportes/tareas.pdf', 'get', 'responses', '422', 'description']))
        ->toBe('Los datos enviados no son válidos.')
        ->and(data_get($document, ['paths', '/v2/reportes/tareas.pdf', 'get', 'responses', '200', 'content', 'application/pdf', 'schema']))
        ->toMatchArray(['type' => 'string', 'format' => 'binary'])
        ->and(data_get($document, ['paths', '/v2/reportes/resumen.xlsx', 'get', 'responses', '200', 'content', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'schema']))
        ->toMatchArray(['type' => 'string', 'format' => 'binary']);

    $reportParameters = collect(data_get($document, ['paths', '/v2/reportes/tareas.xlsx', 'get', 'parameters']))
        ->pluck('name')
        ->all();

    expect($reportParameters)->toEqualCanonicalizing([
        'estado',
        'categoria_id',
        'q',
        'desde',
        'hasta',
        'orden',
        'direccion',
    ]);

    $taskParameters = collect(data_get($document, ['paths', '/v2/tareas', 'get', 'parameters']))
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

    $json = json_encode($document, JSON_UNESCAPED_UNICODE);

    expect(preg_match('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', $json))->toBe(0);
});
