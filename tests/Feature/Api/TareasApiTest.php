<?php

use App\Models\Category;
use App\Models\FocusSession;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('las tareas requieren autenticacion', function () {
    $this->getJson('/api/v1/tareas')->assertUnauthorized();
});

test('el listado de tareas es paginado y devuelve meta', function () {
    $user = User::factory()->create();
    Task::factory()->count(20)->for($user)->create();

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/tareas?per_page=5');

    $response->assertOk()
        ->assertJsonStructure([
            'data',
            'links',
            'meta' => ['current_page', 'from', 'last_page', 'per_page', 'to', 'total'],
        ])
        ->assertJsonPath('meta.total', 20)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.last_page', 4)
        ->assertJsonCount(5, 'data');
});

test('el listado de tareas solo muestra las tareas del usuario autenticado', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Task::factory()->for($user)->create(['title' => 'Tarea propia']);
    Task::factory()->for($other)->create(['title' => 'Tarea ajena']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Tarea propia');
});

test('un usuario puede crear una tarea', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/tareas', [
        'title' => 'Nueva tarea API',
        'category_id' => $category->id,
        'notes' => 'Notas de la tarea',
        'status' => 'pendiente',
        'estimated_cycles' => 4,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.title', 'Nueva tarea API')
        ->assertJsonPath('data.status', 'pendiente')
        ->assertJsonPath('data.estimated_cycles', 4)
        ->assertJsonPath('data.completed_cycles', 0)
        ->assertJsonPath('data.category.id', $category->id)
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonMissingPath('data.password');

    $this->assertDatabaseHas('tasks', [
        'user_id' => $user->id,
        'category_id' => $category->id,
        'title' => 'Nueva tarea API',
    ]);
});

test('un usuario puede ver una tarea propia con sus ciclos completados', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();
    $task = Task::factory()->for($user)->create(['category_id' => $category->id]);

    FocusSession::factory()->for($user)->for($task)->create(['completed' => true]);
    FocusSession::factory()->for($user)->for($task)->create(['completed' => false]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas/'.$task->id)
        ->assertOk()
        ->assertJsonPath('data.id', $task->id)
        ->assertJsonPath('data.completed_cycles', 1)
        ->assertJsonPath('data.category.id', $category->id)
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonMissingPath('data.remember_token');
});

test('un usuario puede actualizar una tarea propia', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['status' => 'pendiente']);

    Sanctum::actingAs($user);

    $this->putJson('/api/v1/tareas/'.$task->id, [
        'title' => 'Tarea actualizada API',
        'notes' => 'Notas nuevas',
        'status' => 'en_progreso',
        'estimated_cycles' => 6,
    ])
        ->assertOk()
        ->assertJsonPath('data.title', 'Tarea actualizada API')
        ->assertJsonPath('data.status', 'en_progreso');

    $this->assertDatabaseHas('tasks', [
        'id' => $task->id,
        'title' => 'Tarea actualizada API',
        'status' => 'en_progreso',
        'estimated_cycles' => 6,
    ]);
});

test('un usuario puede completar una tarea propia', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['status' => 'pendiente']);

    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/tareas/'.$task->id.'/completar')
        ->assertOk()
        ->assertJsonPath('data.status', 'hecha');

    expect($task->fresh()->status)->toBe('hecha');
});

test('un usuario puede eliminar una tarea propia', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create();

    Sanctum::actingAs($user);

    $this->deleteJson('/api/v1/tareas/'.$task->id)->assertNoContent();

    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
});

test('un usuario no puede ver ni modificar tareas ajenas', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $task = Task::factory()->for($other)->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas/'.$task->id)->assertForbidden();
    $this->putJson('/api/v1/tareas/'.$task->id, [
        'title' => 'Intento',
        'status' => 'pendiente',
        'estimated_cycles' => 1,
    ])->assertForbidden();
    $this->patchJson('/api/v1/tareas/'.$task->id.'/completar')->assertForbidden();
    $this->deleteJson('/api/v1/tareas/'.$task->id)->assertForbidden();

    $this->assertDatabaseHas('tasks', ['id' => $task->id]);
});

test('una tarea inexistente devuelve 404', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/tareas/999999')
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso no encontrado.');
});

test('crear una tarea con datos invalidos devuelve 422 con errores por campo', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/tareas', [
        'title' => '',
        'category_id' => 999999,
        'status' => 'invalido',
        'estimated_cycles' => 0,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'category_id', 'status', 'estimated_cycles']);
});

test('el listado de tareas filtra por estado', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create(['status' => 'pendiente', 'title' => 'Pendiente']);
    Task::factory()->for($user)->create(['status' => 'hecha', 'title' => 'Hecha']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas?estado=pendiente')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Pendiente');
});

test('el listado de tareas filtra por categoria', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();
    $otherCategory = Category::factory()->create();

    Task::factory()->for($user)->create(['category_id' => $category->id, 'title' => 'Con categoria']);
    Task::factory()->for($user)->create(['category_id' => $otherCategory->id, 'title' => 'Otra categoria']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas?categoria_id='.$category->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Con categoria');
});

test('el listado de tareas busca texto en titulo o notas', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create(['title' => 'Comprar leche', 'notes' => 'supermercado']);
    Task::factory()->for($user)->create(['title' => 'Estudiar', 'notes' => 'matematicas']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas?q=leche')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Comprar leche');

    $this->getJson('/api/v1/tareas?q=matematicas')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'Estudiar');
});

test('el listado de tareas filtra por fechas de creacion', function () {
    $user = User::factory()->create();
    $old = Task::factory()->for($user)->create([
        'title' => 'Antigua',
        'created_at' => now()->subDays(10),
    ]);
    $recent = Task::factory()->for($user)->create([
        'title' => 'Reciente',
        'created_at' => now(),
    ]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas?desde='.now()->subDays(2)->toDateString())
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $recent->id);

    $this->getJson('/api/v1/tareas?hasta='.now()->subDays(5)->toDateString())
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $old->id);
});

test('el listado de tareas se puede ordenar', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create(['title' => 'Zeta']);
    Task::factory()->for($user)->create(['title' => 'Alfa']);
    Task::factory()->for($user)->create(['title' => 'Media']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/tareas?orden=title&direccion=asc')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Alfa')
        ->assertJsonPath('data.1.title', 'Media')
        ->assertJsonPath('data.2.title', 'Zeta');
});
