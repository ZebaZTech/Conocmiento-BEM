<?php

use App\Models\Category;
use App\Models\FocusSession;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('el resumen v2 requiere autenticacion', function () {
    $this->getJson('/api/v2/resumen')->assertUnauthorized();
});

test('el resumen v2 incluye average_daily_minutes', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Estudio', 'color' => '#123456']);

    $pending = Task::factory()->for($user)->create([
        'category_id' => $category->id,
        'status' => 'pendiente',
    ]);
    $inProgress = Task::factory()->for($user)->create([
        'category_id' => $category->id,
        'status' => 'en_progreso',
    ]);
    $done = Task::factory()->for($user)->create([
        'category_id' => $category->id,
        'status' => 'hecha',
    ]);

    FocusSession::factory()->for($user)->for($pending)->create([
        'minutes' => 25,
        'completed' => true,
        'started_at' => now(),
    ]);
    FocusSession::factory()->for($user)->for($inProgress)->create([
        'minutes' => 15,
        'completed' => true,
        'started_at' => now(),
    ]);
    FocusSession::factory()->for($user)->for($done)->create([
        'minutes' => 50,
        'completed' => false,
        'started_at' => now(),
    ]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v2/resumen');

    $response->assertOk()
        ->assertJsonPath('data.sesiones_completadas_hoy', 2)
        ->assertJsonPath('data.minutos_enfoque_semana', 40)
        ->assertJsonPath('data.average_daily_minutes', 5.7)
        ->assertJsonPath('data.tareas_por_estado.pendiente', 1)
        ->assertJsonPath('data.tareas_por_estado.en_progreso', 1)
        ->assertJsonPath('data.tareas_por_estado.hecha', 1)
        ->assertJsonPath('data.minutos_por_categoria.0.nombre', 'Estudio')
        ->assertJsonPath('data.minutos_por_categoria.0.color', '#123456')
        ->assertJsonPath('data.minutos_por_categoria.0.minutos', 40);

    $today = collect($response->json('data.minutos_ultimos_7_dias'))
        ->firstWhere('fecha', now()->toDateString());

    expect($today)->not->toBeNull()
        ->and($today['minutos'])->toBe(40);
});

test('el resumen v2 calcula el promedio de los 7 dias sin actividad', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->getJson('/api/v2/resumen');

    $response->assertOk()
        ->assertJsonPath('data.average_daily_minutes', 0)
        ->assertJsonPath('data.minutos_enfoque_semana', 0);
});
