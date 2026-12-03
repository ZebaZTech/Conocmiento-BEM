<?php

use App\Models\Category;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('las categorias requieren autenticacion', function () {
    $this->getJson('/api/v1/categorias')->assertUnauthorized();
});

test('el listado de categorias es paginado y devuelve tareas contadas', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Estudio']);
    Task::factory()->count(2)->for($user)->create(['category_id' => $category->id]);
    Category::factory()->create(['name' => 'Trabajo']);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/categorias?per_page=1');

    $response->assertOk()
        ->assertJsonStructure([
            'data',
            'links',
            'meta' => ['current_page', 'from', 'last_page', 'per_page', 'to', 'total'],
        ])
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonCount(1, 'data');
});

test('el listado de categorias filtra por nombre', function () {
    $user = User::factory()->create();
    Category::factory()->create(['name' => 'Estudio']);
    Category::factory()->create(['name' => 'Trabajo']);

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/categorias?q=Estu')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Estudio')
        ->assertJsonPath('data.0.tasks_count', 0);
});

test('cualquier usuario autenticado puede ver una categoria', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/categorias/'.$category->id)
        ->assertOk()
        ->assertJsonPath('data.id', $category->id)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.remember_token')
        ->assertJsonMissingPath('data.user_id');
});

test('un usuario normal no puede crear actualizar ni eliminar categorias', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/categorias', [
        'name' => 'Nueva categoria',
        'color' => '#ffffff',
    ])->assertForbidden();

    $this->putJson('/api/v1/categorias/'.$category->id, [
        'name' => 'Nombre cambiado',
        'color' => '#000000',
    ])->assertForbidden();

    $this->deleteJson('/api/v1/categorias/'.$category->id)->assertForbidden();

    $this->assertDatabaseMissing('categories', ['name' => 'Nueva categoria']);
    $this->assertDatabaseHas('categories', ['id' => $category->id]);
});

test('un administrador puede crear actualizar y eliminar categorias', function () {
    $admin = User::factory()->admin()->create();

    Sanctum::actingAs($admin);

    $create = $this->postJson('/api/v1/categorias', [
        'name' => 'Nueva categoria',
        'color' => '#ffffff',
    ]);

    $create->assertCreated()
        ->assertJsonPath('data.name', 'Nueva categoria')
        ->assertJsonPath('data.color', '#ffffff');

    $categoryId = $create->json('data.id');

    $this->putJson('/api/v1/categorias/'.$categoryId, [
        'name' => 'Categoria actualizada',
        'color' => '#000000',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Categoria actualizada');

    $this->deleteJson('/api/v1/categorias/'.$categoryId)->assertNoContent();

    $this->assertDatabaseMissing('categories', ['id' => $categoryId]);
});

test('una categoria inexistente devuelve 404', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/categorias/999999')
        ->assertNotFound()
        ->assertJsonPath('message', 'Recurso no encontrado.');
});

test('crear una categoria con datos invalidos devuelve 422 con errores por campo', function () {
    $admin = User::factory()->admin()->create();
    Category::factory()->create(['name' => 'Repetida']);

    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/categorias', [
        'name' => 'Repetida',
        'color' => str_repeat('a', 60),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'color']);
});
