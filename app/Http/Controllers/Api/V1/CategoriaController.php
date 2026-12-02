<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexCategoriaRequest;
use App\Http\Requests\Api\V1\StoreCategoriaRequest;
use App\Http\Requests\Api\V1\UpdateCategoriaRequest;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CategoriaController extends Controller
{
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

    public function store(StoreCategoriaRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);

        $category = Category::create($request->validated());

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        Gate::authorize('view', $category);

        return new CategoryResource($category);
    }

    public function update(UpdateCategoriaRequest $request, Category $category): CategoryResource
    {
        Gate::authorize('update', $category);

        $category->update($request->validated());

        return new CategoryResource($category);
    }

    public function destroy(Category $category): Response
    {
        Gate::authorize('delete', $category);

        $category->delete();

        return response()->noContent();
    }
}
