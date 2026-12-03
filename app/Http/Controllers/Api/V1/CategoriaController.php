<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexCategoriaRequest;
use App\Http\Requests\Api\V1\StoreCategoriaRequest;
use App\Http\Requests\Api\V1\UpdateCategoriaRequest;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\Category;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

#[Group(name: 'Categorías', description: 'Consulta de categorías y administración de su contenido.', weight: 3)]
class CategoriaController extends Controller
{
    #[Endpoint(
        title: 'Listar categorías',
        description: 'Devuelve las categorías con paginación y la cantidad de tareas asociadas. Cualquier usuario autenticado puede consultarlas.',
    )]
    #[QueryParameter('q', 'Busca el texto en el nombre de la categoría.', type: 'string', example: 'estudio')]
    #[QueryParameter('per_page', 'Cantidad de resultados por página, entre 1 y 50.', type: 'integer', default: 15, example: 15)]
    public function index(IndexCategoriaRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Category::class);

        $data = $request->validated();
        $perPage = (int) ($data['per_page'] ?? 15);

        $categories = Category::query()
            ->withCount('tasks')
            ->when(! empty($data['q']), fn ($query) => $query->where('name', 'like', '%'.$data['q'].'%'))
            ->orderBy('name')
            ->paginate($perPage);

        return CategoryResource::collection($categories);
    }

    #[Endpoint(
        title: 'Crear categoría',
        description: 'Crea una categoría. Esta operación exige rol administrador; un usuario normal recibe 403. El nombre debe ser único.',
    )]
    public function store(StoreCategoriaRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);

        $category = Category::create($request->validated());

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    #[Endpoint(
        title: 'Ver categoría',
        description: 'Devuelve el detalle de una categoría. Cualquier usuario autenticado puede consultarla.',
    )]
    #[PathParameter('category', 'Identificador de la categoría.', type: 'integer', example: 1)]
    public function show(Category $category): CategoryResource
    {
        Gate::authorize('view', $category);

        return new CategoryResource($category);
    }

    #[Endpoint(
        title: 'Actualizar categoría',
        description: 'Actualiza el nombre y el color de una categoría. Esta operación exige rol administrador; un usuario normal recibe 403.',
    )]
    #[PathParameter('category', 'Identificador de la categoría.', type: 'integer', example: 1)]
    public function update(UpdateCategoriaRequest $request, Category $category): CategoryResource
    {
        Gate::authorize('update', $category);

        $category->update($request->validated());

        return new CategoryResource($category);
    }

    #[Endpoint(
        title: 'Eliminar categoría',
        description: 'Elimina una categoría. Esta operación exige rol administrador; un usuario normal recibe 403.',
    )]
    #[PathParameter('category', 'Identificador de la categoría.', type: 'integer', example: 1)]
    public function destroy(Category $category): Response
    {
        Gate::authorize('delete', $category);

        $category->delete();

        return response()->noContent();
    }
}
