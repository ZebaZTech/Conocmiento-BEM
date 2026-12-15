<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\IndexTareaRequest;
use App\Http\Resources\Api\V2\TareaResource;
use App\Models\Task;
use Dedoc\Scramble\Attributes\Api;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

#[Api(only: ['v2'])]
#[Group(name: 'Tareas', description: 'Gestión de las tareas del usuario autenticado.', weight: 2)]
class TareaController extends Controller
{
    #[Endpoint(
        title: 'Listar tareas',
        description: 'Devuelve las tareas del usuario autenticado con paginación. La respuesta incluye items y pagination. Los filtros se combinan entre sí y el texto de q se busca en el título y en las notas.',
    )]
    #[QueryParameter('estado', 'Filtra por estado de la tarea.', type: 'string', example: 'pendiente')]
    #[QueryParameter('categoria_id', 'Filtra por el identificador de una categoría.', type: 'integer', example: 1)]
    #[QueryParameter('q', 'Busca el texto en el título y en las notas.', type: 'string', example: 'laravel')]
    #[QueryParameter('desde', 'Fecha mínima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-01-01')]
    #[QueryParameter('hasta', 'Fecha máxima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-12-31')]
    #[QueryParameter('orden', 'Campo de ordenamiento: created_at, title o status.', type: 'string', example: 'created_at')]
    #[QueryParameter('direccion', 'Dirección del ordenamiento: asc o desc.', type: 'string', example: 'desc')]
    #[QueryParameter('per_page', 'Cantidad de resultados por página, entre 1 y 50.', type: 'integer', default: 15, example: 15)]
    public function index(IndexTareaRequest $request): JsonResponse
    {
        $data = $request->validated();
        $perPage = (int) ($data['per_page'] ?? 15);
        $order = $data['orden'] ?? 'created_at';
        $direction = $data['direccion'] ?? 'desc';

        $tasks = $request->user()
            ->tasks()
            ->with('category')
            ->withCount([
                'focusSessions as completed_cycles' => fn ($query) => $query->where('completed', true),
            ])
            ->when(! empty($data['estado']), fn ($query) => $query->where('status', $data['estado']))
            ->when(! empty($data['categoria_id']), fn ($query) => $query->where('category_id', $data['categoria_id']))
            ->when(! empty($data['q']), function ($query) use ($data) {
                $term = '%'.$data['q'].'%';

                $query->where(function ($subquery) use ($term) {
                    $subquery->where('title', 'like', $term)
                        ->orWhere('notes', 'like', $term);
                });
            })
            ->when(! empty($data['desde']), fn ($query) => $query->whereDate('created_at', '>=', $data['desde']))
            ->when(! empty($data['hasta']), fn ($query) => $query->whereDate('created_at', '<=', $data['hasta']))
            ->orderBy($order, $direction)
            ->paginate($perPage);

        return response()->json([
            'items' => TareaResource::collection($tasks->getCollection())->resolve($request),
            'pagination' => [
                'current_page' => $tasks->currentPage(),
                'per_page' => $tasks->perPage(),
                'total' => $tasks->total(),
                'has_more' => $tasks->hasMorePages(),
                'next_page' => $tasks->hasMorePages() ? $tasks->currentPage() + 1 : null,
            ],
        ]);
    }

    #[Endpoint(
        title: 'Ver tarea',
        description: 'Devuelve el detalle de una tarea del usuario autenticado con la misma estructura del listado. Si la tarea pertenece a otro usuario, responde 403.',
    )]
    #[PathParameter('task', 'Identificador de la tarea.', type: 'integer', example: 1)]
    public function show(Task $task): TareaResource
    {
        Gate::authorize('view', $task);

        $task->load('category')->loadCount([
            'focusSessions as completed_cycles' => fn ($query) => $query->where('completed', true),
        ]);

        return new TareaResource($task);
    }
}
