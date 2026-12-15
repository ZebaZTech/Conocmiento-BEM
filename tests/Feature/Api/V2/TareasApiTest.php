<?php

use App\Models\Category;
use App\Models\FocusSession;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('las tareas v2 requieren autenticacion', function () {
    $this->getJson('/api/v2/tareas')->assertUnauthorized();
});

test('el listado v2 devuelve items y pagination', function () {
    $user = User::factory()->create();
    Task::factory()->count(20)->for($user)->create();

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v2/tareas?per_page=5');

    $response->assertOk()
        ->assertJsonStructure([
            'items',
            'pagination' => ['current_page', 'per_page', 'total', 'has_more', 'next_page'],
        ])
        ->assertJsonPath('pagination.current_page', 1)
        ->assertJsonPath('pagination.per_page', 5)
        ->assertJsonPath('pagination.total', 20)
        ->assertJsonPath('pagination.has_more', true)
        ->assertJsonPath('pagination.next_page', 2)
        ->assertJsonCount(5, 'items');
});

test('la ultima pagina v2 no tiene has_more ni next_page', function () {
    $user = User::factory()->create();
    Task::factory()->count(20)->for($user)->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas?per_page=5&page=4')
        ->assertOk()
        ->assertJsonPath('pagination.current_page', 4)
        ->assertJsonPath('pagination.has_more', false)
        ->assertJsonPath('pagination.next_page', null)
        ->assertJsonCount(5, 'items');
});

test('cada tarea v2 tiene la estructura esperada', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Estudio', 'color' => '#123456']);
    $task = Task::factory()->for($user)->create([
        'category_id' => $category->id,
        'title' => 'Tarea v2',
        'notes' => 'Notas de la tarea',
        'status' => 'en_progreso',
        'estimated_cycles' => 4,
    ]);

    FocusSession::factory()->for($user)->for($task)->create(['completed' => true]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas')
        ->assertOk()
        ->assertJsonStructure([
            'items' => [
                [
                    'id',
                    'title',
                    'notes',
                    'status',
                    'category' => ['id', 'name', 'color'],
                    'progress' => ['completed', 'estimated', 'percentage'],
                    'created_at',
                    'updated_at',
                ],
            ],
        ])
        ->assertJsonPath('items.0.id', $task->id)
        ->assertJsonPath('items.0.title', 'Tarea v2')
        ->assertJsonPath('items.0.notes', 'Notas de la tarea')
        ->assertJsonPath('items.0.status', 'en_progreso')
        ->assertJsonPath('items.0.category.id', $category->id)
        ->assertJsonPath('items.0.category.name', 'Estudio')
        ->assertJsonPath('items.0.category.color', '#123456')
        ->assertJsonPath('items.0.progress.completed', 1)
        ->assertJsonPath('items.0.progress.estimated', 4)
        ->assertJsonPath('items.0.progress.percentage', 25);
});

test('el detalle v2 devuelve la misma estructura de tarea', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['estimated_cycles' => 4]);

    FocusSession::factory()->for($user)->for($task)->create(['completed' => true]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas/'.$task->id)
        ->assertOk()
        ->assertJsonStructure([
            'id',
            'title',
            'notes',
            'status',
            'category',
            'progress' => ['completed', 'estimated', 'percentage'],
            'created_at',
            'updated_at',
        ])
        ->assertJsonPath('id', $task->id)
        ->assertJsonPath('progress.completed', 1)
        ->assertJsonPath('progress.estimated', 4)
        ->assertJsonPath('progress.percentage', 25);
});

test('el percentage v2 se limita a 100', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['estimated_cycles' => 2]);

    FocusSession::factory()->count(5)->for($user)->for($task)->create(['completed' => true]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas/'.$task->id)
        ->assertOk()
        ->assertJsonPath('progress.completed', 5)
        ->assertJsonPath('progress.estimated', 2)
        ->assertJsonPath('progress.percentage', 100);
});

test('la categoria v2 es nula cuando la tarea no tiene categoria', function () {
    $user = User::factory()->create();
    $task = Task::factory()->for($user)->create(['category_id' => null]);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas/'.$task->id)
        ->assertOk()
        ->assertJsonPath('category', null);
});

test('las tareas v2 solo muestran las tareas del usuario autenticado', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Task::factory()->for($user)->create(['title' => 'Tarea propia']);
    Task::factory()->for($other)->create(['title' => 'Tarea ajena']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas')
        ->assertOk()
        ->assertJsonPath('pagination.total', 1)
        ->assertJsonPath('items.0.title', 'Tarea propia');
});

test('un usuario no puede ver una tarea ajena en v2', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $task = Task::factory()->for($other)->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas/'.$task->id)->assertForbidden();
});

test('una tarea inexistente en v2 devuelve 404', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v2/tareas/999999')
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso no encontrado.');
});

test('el listado v2 hereda el filtro por estado', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create(['status' => 'pendiente', 'title' => 'Pendiente']);
    Task::factory()->for($user)->create(['status' => 'hecha', 'title' => 'Hecha']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas?estado=pendiente')
        ->assertOk()
        ->assertJsonPath('pagination.total', 1)
        ->assertJsonPath('items.0.title', 'Pendiente');
});

test('el listado v2 hereda el filtro por categoria', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();
    $other = Category::factory()->create();

    Task::factory()->for($user)->create(['category_id' => $category->id, 'title' => 'Con categoria']);
    Task::factory()->for($user)->create(['category_id' => $other->id, 'title' => 'Otra categoria']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas?categoria_id='.$category->id)
        ->assertOk()
        ->assertJsonPath('pagination.total', 1)
        ->assertJsonPath('items.0.title', 'Con categoria');
});

test('el listado v2 hereda la busqueda de texto', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create(['title' => 'Comprar leche', 'notes' => 'supermercado']);
    Task::factory()->for($user)->create(['title' => 'Estudiar', 'notes' => 'matematicas']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas?q=matematicas')
        ->assertOk()
        ->assertJsonPath('pagination.total', 1)
        ->assertJsonPath('items.0.title', 'Estudiar');
});

test('el listado v2 hereda el filtro por fechas', function () {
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

    $this->getJson('/api/v2/tareas?desde='.now()->subDays(2)->toDateString())
        ->assertOk()
        ->assertJsonPath('pagination.total', 1)
        ->assertJsonPath('items.0.id', $recent->id);

    $this->getJson('/api/v2/tareas?hasta='.now()->subDays(5)->toDateString())
        ->assertOk()
        ->assertJsonPath('pagination.total', 1)
        ->assertJsonPath('items.0.id', $old->id);
});

test('el listado v2 hereda el ordenamiento', function () {
    $user = User::factory()->create();
    Task::factory()->for($user)->create(['title' => 'Zeta']);
    Task::factory()->for($user)->create(['title' => 'Alfa']);
    Task::factory()->for($user)->create(['title' => 'Media']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v2/tareas?orden=title&direccion=asc')
        ->assertOk()
        ->assertJsonPath('items.0.title', 'Alfa')
        ->assertJsonPath('items.1.title', 'Media')
        ->assertJsonPath('items.2.title', 'Zeta');
});

test('el listado v2 valida per_page', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v2/tareas?per_page=100')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['per_page']);
});
