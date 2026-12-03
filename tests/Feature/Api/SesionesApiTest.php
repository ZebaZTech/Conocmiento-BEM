<?php

use App\Models\FocusSession;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('las sesiones de enfoque requieren autenticacion', function () {
    $this->getJson('/api/v1/sesiones-enfoque')->assertUnauthorized();
});

test('el listado de sesiones es paginado y ordenado por fecha descendente', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();

    $old = FocusSession::factory()->for($user)->for($task)->create(['started_at' => now()->subDays(2)]);
    $middle = FocusSession::factory()->for($user)->for($task)->create(['started_at' => now()->subDay()]);
    $recent = FocusSession::factory()->for($user)->for($task)->create(['started_at' => now()]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/sesiones-enfoque?per_page=2');

    $response->assertOk()
        ->assertJsonStructure([
            'data',
            'links',
            'meta' => ['current_page', 'from', 'last_page', 'per_page', 'to', 'total'],
        ])
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $recent->id)
        ->assertJsonPath('data.1.id', $middle->id)
        ->assertJsonMissingPath('data.0.user_id');

    expect($response->json('meta.total'))->toBe(3)
        ->and($old->id)->not->toBe($recent->id);
});

test('crear una sesion completada pasa la tarea pendiente a en progreso', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['status' => 'pendiente']);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/sesiones-enfoque', [
        'task_id' => $task->id,
        'minutes' => 25,
        'completed' => true,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.minutes', 25)
        ->assertJsonPath('data.completed', true)
        ->assertJsonPath('data.task.id', $task->id)
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonMissingPath('data.password');

    expect($task->fresh()->status)->toBe('en_progreso');

    $this->assertDatabaseHas('focus_sessions', [
        'user_id' => $user->id,
        'task_id' => $task->id,
        'minutes' => 25,
        'completed' => true,
    ]);
});

test('crear una sesion incompleta no cambia el estado de la tarea', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['status' => 'pendiente']);

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sesiones-enfoque', [
        'task_id' => $task->id,
        'minutes' => 7,
        'completed' => false,
    ])->assertCreated();

    expect($task->fresh()->status)->toBe('pendiente');
});

test('no se puede crear una sesion para una tarea de otro usuario', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $task = Task::factory()->for($other)->create();

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/sesiones-enfoque', [
        'task_id' => $task->id,
        'minutes' => 25,
        'completed' => true,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['task_id']);

    $this->assertDatabaseCount('focus_sessions', 0);
});

test('un usuario puede ver una sesion propia', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();
    $session = FocusSession::factory()->for($user)->for($task)->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/sesiones-enfoque/'.$session->id)
        ->assertOk()
        ->assertJsonPath('data.id', $session->id)
        ->assertJsonPath('data.task.id', $task->id)
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonMissingPath('data.remember_token');
});

test('un usuario puede actualizar y eliminar una sesion propia', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();
    $session = FocusSession::factory()->for($user)->for($task)->create([
        'minutes' => 10,
        'completed' => false,
    ]);

    Sanctum::actingAs($user);

    $this->putJson('/api/v1/sesiones-enfoque/'.$session->id, [
        'task_id' => $task->id,
        'minutes' => 30,
        'completed' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.minutes', 30)
        ->assertJsonPath('data.completed', true);

    $this->deleteJson('/api/v1/sesiones-enfoque/'.$session->id)->assertNoContent();

    $this->assertDatabaseMissing('focus_sessions', ['id' => $session->id]);
});

test('un usuario no puede ver ni modificar sesiones ajenas', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $task = Task::factory()->for($other)->create();
    $session = FocusSession::factory()->for($other)->for($task)->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/sesiones-enfoque/'.$session->id)->assertForbidden();
    $this->putJson('/api/v1/sesiones-enfoque/'.$session->id, [
        'task_id' => $task->id,
        'minutes' => 30,
        'completed' => true,
    ])->assertForbidden();
    $this->deleteJson('/api/v1/sesiones-enfoque/'.$session->id)->assertForbidden();

    $this->assertDatabaseHas('focus_sessions', ['id' => $session->id]);
});

test('una sesion inexistente devuelve 404', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/sesiones-enfoque/999999')
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso no encontrado.');
});

test('crear una sesion con datos invalidos devuelve 422 con errores por campo', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/sesiones-enfoque', [
        'minutes' => 0,
        'completed' => 'no-es-booleano',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['minutes', 'completed']);
});

test('el listado de sesiones filtra por tarea', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();
    $otherTask = Task::factory()->for($user)->create();

    $session = FocusSession::factory()->for($user)->for($task)->create();
    FocusSession::factory()->for($user)->for($otherTask)->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/sesiones-enfoque?tarea_id='.$task->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $session->id);
});

test('el listado de sesiones filtra por completada', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();

    $completed = FocusSession::factory()->for($user)->for($task)->create(['completed' => true]);
    FocusSession::factory()->for($user)->for($task)->create(['completed' => false]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/sesiones-enfoque?completada=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $completed->id);
});

test('el listado de sesiones filtra por fechas de inicio', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();

    $old = FocusSession::factory()->for($user)->for($task)->create([
        'started_at' => now()->subDays(10),
    ]);
    $recent = FocusSession::factory()->for($user)->for($task)->create([
        'started_at' => now(),
    ]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/sesiones-enfoque?desde='.now()->subDays(2)->toDateString())
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $recent->id);

    $this->getJson('/api/v1/sesiones-enfoque?hasta='.now()->subDays(5)->toDateString())
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $old->id);
});
