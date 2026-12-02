<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexSesionEnfoqueRequest;
use App\Http\Requests\Api\V1\StoreSesionEnfoqueRequest;
use App\Http\Requests\Api\V1\UpdateSesionEnfoqueRequest;
use App\Http\Resources\Api\V1\FocusSessionResource;
use App\Models\FocusSession;
use App\Services\FocusSessionRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SesionEnfoqueController extends Controller
{
    public function index(IndexSesionEnfoqueRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', FocusSession::class);

        $data = $request->validated();
        $perPage = (int) ($data['per_page'] ?? 15);

        $sessions = $request->user()
            ->focusSessions()
            ->with('task')
            ->when(! empty($data['tarea_id']), fn ($query) => $query->where('task_id', $data['tarea_id']))
            ->when(isset($data['completada']) && $data['completada'] !== null, fn ($query) => $query->where(
                'completed',
                filter_var($data['completada'], FILTER_VALIDATE_BOOLEAN)
            ))
            ->when(! empty($data['desde']), fn ($query) => $query->whereDate('started_at', '>=', $data['desde']))
            ->when(! empty($data['hasta']), fn ($query) => $query->whereDate('started_at', '<=', $data['hasta']))
            ->orderByDesc('started_at')
            ->paginate($perPage);

        return FocusSessionResource::collection($sessions);
    }

    public function store(StoreSesionEnfoqueRequest $request, FocusSessionRecorder $recorder): JsonResponse
    {
        Gate::authorize('create', FocusSession::class);

        $session = $recorder->record($request->user(), $request->validated());
        $session->load('task');

        return (new FocusSessionResource($session))->response()->setStatusCode(201);
    }

    public function show(FocusSession $focusSession): FocusSessionResource
    {
        Gate::authorize('view', $focusSession);

        $focusSession->load('task');

        return new FocusSessionResource($focusSession);
    }

    public function update(UpdateSesionEnfoqueRequest $request, FocusSession $focusSession): FocusSessionResource
    {
        Gate::authorize('update', $focusSession);

        $data = $request->validated();
        $data['minutes'] = (int) $data['minutes'];
        $data['completed'] = filter_var($data['completed'], FILTER_VALIDATE_BOOLEAN);

        $focusSession->update($data);
        $focusSession->load('task');

        return new FocusSessionResource($focusSession);
    }

    public function destroy(FocusSession $focusSession): Response
    {
        Gate::authorize('delete', $focusSession);

        $focusSession->delete();

        return response()->noContent();
    }
}
