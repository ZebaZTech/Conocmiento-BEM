<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexTareaRequest;
use App\Http\Requests\Api\V1\StoreTareaRequest;
use App\Http\Requests\Api\V1\UpdateTareaRequest;
use App\Http\Resources\Api\V1\TaskResource;
use App\Models\Task;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

#[Group(name: 'Tareas', description: 'Gestión de las tareas del usuario autenticado.', weight: 2)]
class TareaController extends Controller
{
    #[Endpoint(
        title: 'Listar tareas',
        description: 'Devuelve las tareas del usuario autenticado con paginación. Los filtros se combinan entre sí y el texto de q se busca en el título y en las notas.',
    )]
    #[QueryParameter('estado', 'Filtra por estado de la tarea.', type: 'string', example: 'pendiente')]
    #[QueryParameter('categoria_id', 'Filtra por el identificador de una categoría.', type: 'integer', example: 1)]
    #[QueryParameter('q', 'Busca el texto en el título y en las notas.', type: 'string', example: 'laravel')]
    #[QueryParameter('desde', 'Fecha mínima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-01-01')]
    #[QueryParameter('hasta', 'Fecha máxima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-12-31')]
    #[QueryParameter('orden', 'Campo de ordenamiento: created_at, title o status.', type: 'string', example: 'created_at')]
    #[QueryParameter('direccion', 'Dirección del ordenamiento: asc o desc.', type: 'string', example: 'desc')]
    #[QueryParameter('per_page', 'Cantidad de resultados por página, entre 1 y 50.', type: 'integer', default: 15, example: 15)]
    public function index(IndexTareaRequest $request): AnonymousResourceCollection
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

        return TaskResource::collection($tasks);
    }

    #[Endpoint(
        title: 'Crear tarea',
        description: 'Crea una tarea asociada al usuario autenticado. La categoría es opcional y debe existir. El estado inicial puede ser pendiente, en_progreso o hecha.',
    )]
    public function store(StoreTareaRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['user_id'] = $request->user()->id;

        $task = Task::create($data);
        $this->loadResourceRelations($task);

        return (new TaskResource($task))->response()->setStatusCode(201);
    }

    #[Endpoint(
        title: 'Ver tarea',
        description: 'Devuelve el detalle de una tarea del usuario autenticado. Si la tarea pertenece a otro usuario, responde 403.',
    )]
    #[PathParameter('task', 'Identificador de la tarea.', type: 'integer', example: 1)]
    public function show(Task $task): TaskResource
    {
        Gate::authorize('view', $task);

        $this->loadResourceRelations($task);

        return new TaskResource($task);
    }

    #[Endpoint(
        title: 'Actualizar tarea',
        description: 'Reemplaza los datos de una tarea del usuario autenticado. Se deben enviar todos los campos editables.',
    )]
    #[PathParameter('task', 'Identificador de la tarea.', type: 'integer', example: 1)]
    public function update(UpdateTareaRequest $request, Task $task): TaskResource
    {
        Gate::authorize('update', $task);

        $task->update($request->validated());
        $this->loadResourceRelations($task);

        return new TaskResource($task);
    }

    #[Endpoint(
        title: 'Eliminar tarea',
        description: 'Elimina una tarea del usuario autenticado. Responde 204 sin contenido.',
    )]
    #[PathParameter('task', 'Identificador de la tarea.', type: 'integer', example: 1)]
    public function destroy(Task $task): Response
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return response()->noContent();
    }

    #[Endpoint(
        title: 'Completar tarea',
        description: 'Marca la tarea como hecha. Solo el propietario de la tarea puede completarla.',
    )]
    #[PathParameter('task', 'Identificador de la tarea.', type: 'integer', example: 1)]
    public function complete(Task $task): TaskResource
    {
        Gate::authorize('update', $task);

        $task->update(['status' => 'hecha']);
        $this->loadResourceRelations($task);

        return new TaskResource($task);
    }

    private function loadResourceRelations(Task $task): void
    {
        $task->load('category')->loadCount([
            'focusSessions as completed_cycles' => fn ($query) => $query->where('completed', true),
        ]);
    }
}
