<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexTareaRequest;
use App\Http\Requests\Api\V1\StoreTareaRequest;
use App\Http\Requests\Api\V1\UpdateTareaRequest;
use App\Http\Resources\Api\V1\TaskResource;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TareaController extends Controller
{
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

    public function store(StoreTareaRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['user_id'] = $request->user()->id;

        $task = Task::create($data);
        $this->loadResourceRelations($task);

        return (new TaskResource($task))->response()->setStatusCode(201);
    }

    public function show(Task $task): TaskResource
    {
        Gate::authorize('view', $task);

        $this->loadResourceRelations($task);

        return new TaskResource($task);
    }

    public function update(UpdateTareaRequest $request, Task $task): TaskResource
    {
        Gate::authorize('update', $task);

        $task->update($request->validated());
        $this->loadResourceRelations($task);

        return new TaskResource($task);
    }

    public function destroy(Task $task): Response
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return response()->noContent();
    }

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
