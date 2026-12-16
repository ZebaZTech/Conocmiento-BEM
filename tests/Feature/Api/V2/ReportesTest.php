<?php

use App\Models\Category;
use App\Models\FocusSession;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use OpenSpout\Reader\XLSX\Reader;

ini_set('memory_limit', '256M');

function leerXlsx(string $contenido): array
{
    $path = tempnam(sys_get_temp_dir(), 'focuswork_test_');
    file_put_contents($path, $contenido);

    $reader = new Reader;
    $reader->open($path);

    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
        }
    }

    $reader->close();
    unlink($path);

    return $rows;
}

test('el reporte xlsx de tareas requiere autenticacion', function () {
    $this->get('/api/v2/reportes/tareas.xlsx')->assertUnauthorized();
});

test('el reporte xlsx de tareas descarga las tareas del usuario', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Estudio', 'color' => '#123456']);
    $task = Task::factory()->for($user)->create([
        'category_id' => $category->id,
        'title' => 'Tarea reporte',
        'notes' => 'Notas del reporte',
        'status' => 'en_progreso',
        'estimated_cycles' => 4,
    ]);

    FocusSession::factory()->for($user)->for($task)->create(['completed' => true]);
    FocusSession::factory()->for($user)->for($task)->create(['completed' => false]);

    Sanctum::actingAs($user);

    $response = $this->get('/api/v2/reportes/tareas.xlsx');

    $response->assertOk()
        ->assertDownload('tareas.xlsx')
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $rows = leerXlsx($response->streamedContent());

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toBe([
            'ID',
            'Título',
            'Estado',
            'Categoría',
            'Notas',
            'Ciclos completados',
            'Creada',
            'Actualizada',
        ])
        ->and($rows[1])->toBe([
            $task->id,
            'Tarea reporte',
            'en_progreso',
            'Estudio',
            'Notas del reporte',
            1,
            $task->created_at->format('Y-m-d H:i'),
            $task->updated_at->format('Y-m-d H:i'),
        ]);
});

test('el reporte xlsx respeta los filtros del listado', function () {
    $user = User::factory()->create();
    $categoria = Category::factory()->create();
    $otraCategoria = Category::factory()->create();

    $coincide = Task::factory()->for($user)->create([
        'category_id' => $categoria->id,
        'title' => 'Laravel avanzado',
        'notes' => 'Curso de Laravel',
        'status' => 'hecha',
    ]);
    $coincide->forceFill(['created_at' => now()->subDay()])->save();

    $estadoDistinto = Task::factory()->for($user)->create([
        'category_id' => $categoria->id,
        'title' => 'Laravel pendiente',
        'notes' => 'Curso de Laravel',
        'status' => 'pendiente',
    ]);
    $estadoDistinto->forceFill(['created_at' => now()->subDay()])->save();

    $categoriaDistinta = Task::factory()->for($user)->create([
        'category_id' => $otraCategoria->id,
        'title' => 'Laravel avanzado',
        'notes' => 'Curso de Laravel',
        'status' => 'hecha',
    ]);
    $categoriaDistinta->forceFill(['created_at' => now()->subDay()])->save();

    $antigua = Task::factory()->for($user)->create([
        'category_id' => $categoria->id,
        'title' => 'Laravel antiguo',
        'notes' => 'Curso de Laravel',
        'status' => 'hecha',
    ]);
    $antigua->forceFill(['created_at' => now()->subDays(5)])->save();

    Sanctum::actingAs($user);

    $response = $this->get('/api/v2/reportes/tareas.xlsx?'.http_build_query([
        'estado' => 'hecha',
        'categoria_id' => $categoria->id,
        'q' => 'Laravel',
        'desde' => now()->subDays(2)->toDateString(),
        'hasta' => now()->toDateString(),
        'orden' => 'title',
        'direccion' => 'asc',
    ]));

    $response->assertOk();

    $rows = leerXlsx($response->streamedContent());
    $titulos = array_column(array_slice($rows, 1), 1);

    expect($titulos)->toBe(['Laravel avanzado']);
});

test('el reporte xlsx no incluye tareas de otros usuarios', function () {
    $user = User::factory()->create();
    $otro = User::factory()->create();

    Task::factory()->for($user)->create(['title' => 'Tarea propia']);
    Task::factory()->for($otro)->create(['title' => 'Tarea ajena']);

    Sanctum::actingAs($user);

    $response = $this->get('/api/v2/reportes/tareas.xlsx');

    $response->assertOk();

    $rows = leerXlsx($response->streamedContent());
    $titulos = array_column(array_slice($rows, 1), 1);

    expect($titulos)->toBe(['Tarea propia']);
});

test('el reporte xlsx rechaza un rango de fechas invalido', function () {
    $user = User::factory()->create();

    Sanctum::actingAs($user);

    $this->get('/api/v2/reportes/tareas.xlsx?desde=2026-12-31&hasta=2026-01-01')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('hasta');
});

test('el reporte xlsx respeta el limite de filas', function () {
    config(['reportes.max_filas_xlsx' => 2]);

    $user = User::factory()->create();
    Task::factory()->count(3)->for($user)->create();

    Sanctum::actingAs($user);

    $this->get('/api/v2/reportes/tareas.xlsx')
        ->assertStatus(422)
        ->assertJsonPath('message', 'El reporte supera el límite de 2 filas. Ajusta los filtros.');
});
