<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexSesionEnfoqueRequest;
use App\Http\Requests\Api\V1\StoreSesionEnfoqueRequest;
use App\Http\Requests\Api\V1\UpdateSesionEnfoqueRequest;
use App\Http\Resources\Api\V1\FocusSessionResource;
use App\Models\FocusSession;
use App\Services\FocusSessionRecorder;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

#[Group(name: 'Sesiones de enfoque', description: 'Registro y consulta de sesiones de enfoque del usuario autenticado.', weight: 4)]
class SesionEnfoqueController extends Controller
{
    #[Endpoint(
        title: 'Listar sesiones de enfoque',
        description: 'Devuelve las sesiones del usuario autenticado ordenadas por fecha de inicio descendente. Una sesión completada asociada a una tarea pendiente hace que la tarea pase a en_progreso.',
    )]
    #[QueryParameter('tarea_id', 'Filtra por el identificador de una tarea del usuario.', type: 'integer', example: 1)]
    #[QueryParameter('completada', 'Filtra por sesiones completadas o no completadas.', type: 'boolean', example: true)]
    #[QueryParameter('desde', 'Fecha mínima de inicio en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-01-01')]
    #[QueryParameter('hasta', 'Fecha máxima de inicio en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-12-31')]
    #[QueryParameter('per_page', 'Cantidad de resultados por página, entre 1 y 50.', type: 'integer', default: 15, example: 15)]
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

    #[Endpoint(
        title: 'Registrar sesión de enfoque',
        description: 'Registra una sesión del usuario autenticado. Si la sesión se marca como completada y tiene una tarea asociada que está pendiente, la tarea pasa a en_progreso. La tarea indicada debe pertenecer al usuario.',
    )]
    public function store(StoreSesionEnfoqueRequest $request, FocusSessionRecorder $recorder): JsonResponse
    {
        Gate::authorize('create', FocusSession::class);

        $session = $recorder->record($request->user(), $request->validated());
        $session->load('task');

        return (new FocusSessionResource($session))->response()->setStatusCode(201);
    }

    #[Endpoint(
        title: 'Ver sesión de enfoque',
        description: 'Devuelve el detalle de una sesión del usuario autenticado, incluida la tarea asociada si existe.',
    )]
    #[PathParameter('focusSession', 'Identificador de la sesión de enfoque.', type: 'integer', example: 1)]
    public function show(FocusSession $focusSession): FocusSessionResource
    {
        Gate::authorize('view', $focusSession);

        $focusSession->load('task');

        return new FocusSessionResource($focusSession);
    }

    #[Endpoint(
        title: 'Actualizar sesión de enfoque',
        description: 'Actualiza los minutos, el estado de completada y la tarea asociada de una sesión del usuario autenticado. Los cambios en la sesión no revierten el estado de la tarea.',
    )]
    #[PathParameter('focusSession', 'Identificador de la sesión de enfoque.', type: 'integer', example: 1)]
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

    #[Endpoint(
        title: 'Eliminar sesión de enfoque',
        description: 'Elimina una sesión del usuario autenticado. Responde 204 sin contenido.',
    )]
    #[PathParameter('focusSession', 'Identificador de la sesión de enfoque.', type: 'integer', example: 1)]
    public function destroy(FocusSession $focusSession): Response
    {
        Gate::authorize('delete', $focusSession);

        $focusSession->delete();

        return response()->noContent();
    }
}
