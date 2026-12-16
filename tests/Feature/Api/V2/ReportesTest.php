<?php

use App\Models\Category;
use App\Models\FocusSession;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\View;
use Laravel\Sanctum\Sanctum;
use OpenSpout\Reader\XLSX\Reader;

ini_set('memory_limit', '256M');

function leerHojasXlsx(string $contenido): array
{
    $path = tempnam(sys_get_temp_dir(), 'focuswork_test_');
    file_put_contents($path, $contenido);

    $reader = new Reader;
    $reader->open($path);

    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
        }

        $sheets[$sheet->getName()] = $rows;
    }

    $reader->close();
    unlink($path);

    return $sheets;
}

function leerXlsx(string $contenido): array
{
    $sheets = leerHojasXlsx($contenido);

    return array_values($sheets)[0] ?? [];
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

test('los reportes de pdf y resumen requieren autenticacion', function () {
    $this->get('/api/v2/reportes/tareas.pdf')->assertUnauthorized();
    $this->get('/api/v2/reportes/resumen.xlsx')->assertUnauthorized();
});

test('el reporte pdf de tareas descarga un archivo pdf', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create();

    Sanctum::actingAs($user);

    $response = $this->get('/api/v2/reportes/tareas.pdf');

    $response->assertOk()
        ->assertDownload('tareas.pdf')
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF-');
});

test('el reporte pdf conserva tildes y ene en los titulos', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create(['title' => 'Programación de diseño y año']);

    $datos = null;

    View::composer('reportes.tareas-pdf', function ($view) use (&$datos) {
        $datos = $view->getData();
    });

    Sanctum::actingAs($user);

    $response = $this->get('/api/v2/reportes/tareas.pdf');

    $response->assertOk()->assertDownload('tareas.pdf');

    expect($datos['tareas'][0]['titulo'])->toBe('Programación de diseño y año')
        ->and($response->getContent())->toStartWith('%PDF-');
});

test('el reporte pdf no incluye tareas de otros usuarios', function () {
    $user = User::factory()->create();
    $otro = User::factory()->create();

    Task::factory()->for($user)->create(['title' => 'Tarea propia']);
    Task::factory()->for($otro)->create(['title' => 'Tarea ajena']);

    $datos = null;

    View::composer('reportes.tareas-pdf', function ($view) use (&$datos) {
        $datos = $view->getData();
    });

    Sanctum::actingAs($user);

    $this->get('/api/v2/reportes/tareas.pdf')->assertOk()->assertDownload('tareas.pdf');

    expect(collect($datos['tareas'])->pluck('titulo')->all())->toBe(['Tarea propia']);
});

test('el reporte pdf se genera vacio sin tareas', function () {
    $user = User::factory()->create();

    $datos = null;

    View::composer('reportes.tareas-pdf', function ($view) use (&$datos) {
        $datos = $view->getData();
    });

    Sanctum::actingAs($user);

    $response = $this->get('/api/v2/reportes/tareas.pdf');

    $response->assertOk()->assertDownload('tareas.pdf');

    expect($datos['tareas'])->toBeEmpty()
        ->and($response->getContent())->toStartWith('%PDF-');
});

test('el reporte pdf respeta el limite de filas', function () {
    config(['reportes.max_filas_pdf' => 2]);

    $user = User::factory()->create();
    Task::factory()->count(3)->for($user)->create();

    Sanctum::actingAs($user);

    $this->get('/api/v2/reportes/tareas.pdf')
        ->assertStatus(422)
        ->assertJsonPath('message', 'El reporte supera el límite de 2 filas. Ajusta los filtros.');
});

test('el reporte resumen xlsx contiene las hojas y valores esperados', function () {
    $user = User::factory()->create();
    $categoria = Category::factory()->create(['name' => 'Estudio', 'color' => '#123456']);
    $hoy = now()->toDateString();

    Task::factory()->count(2)->for($user)->create(['status' => 'pendiente']);
    Task::factory()->for($user)->create(['status' => 'en_progreso']);
    $hecha = Task::factory()->for($user)->create([
        'category_id' => $categoria->id,
        'status' => 'hecha',
    ]);

    FocusSession::factory()->for($user)->for($hecha)->create([
        'completed' => true,
        'minutes' => 30,
        'started_at' => now(),
    ]);

    Sanctum::actingAs($user);

    $response = $this->get('/api/v2/reportes/resumen.xlsx');

    $response->assertOk()
        ->assertDownload('resumen.xlsx')
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $hojas = leerHojasXlsx($response->streamedContent());

    expect(array_keys($hojas))->toBe(['Resumen', 'Ultimos 7 dias', 'Por categoria'])
        ->and($hojas['Resumen'][0])->toBe(['Métrica', 'Valor'])
        ->and($hojas['Resumen'][1])->toBe(['Sesiones completadas hoy', 1])
        ->and($hojas['Resumen'][2])->toBe(['Minutos de enfoque en la semana', 30])
        ->and($hojas['Resumen'][3])->toEqual(['Promedio diario de los últimos 7 días', 4.3])
        ->and($hojas['Resumen'][4])->toBe(['Tareas Pendientes', 2])
        ->and($hojas['Resumen'][5])->toBe(['Tareas En progreso', 1])
        ->and($hojas['Resumen'][6])->toBe(['Tareas Hechas', 1])
        ->and($hojas['Ultimos 7 dias'][0])->toBe(['Fecha', 'Minutos'])
        ->and($hojas['Ultimos 7 dias'])->toHaveCount(8)
        ->and($hojas['Ultimos 7 dias'][7])->toBe([$hoy, 30])
        ->and($hojas['Por categoria'][0])->toBe(['Categoría', 'Color', 'Minutos'])
        ->and($hojas['Por categoria'][1])->toBe(['Estudio', '#123456', 30]);
});
