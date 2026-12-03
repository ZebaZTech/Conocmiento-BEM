<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DashboardStats;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group(name: 'Resumen', description: 'Estadísticas de tareas y enfoque del usuario autenticado.', weight: 5)]
class ResumenController extends Controller
{
    #[Endpoint(
        title: 'Obtener resumen',
        description: "Devuelve las estadísticas del usuario autenticado. Campos de la respuesta:\n\n- sesiones_completadas_hoy: cantidad de sesiones completadas en el día actual.\n- minutos_enfoque_semana: suma de minutos de sesiones completadas en la semana actual.\n- tareas_por_estado: cantidad de tareas agrupadas por estado pendiente, en_progreso y hecha.\n- minutos_ultimos_7_dias: minutos de enfoque por día para los últimos 7 días, con fecha y minutos.\n- minutos_por_categoria: minutos de enfoque agrupados por categoría, con nombre, color y minutos.",
    )]
    #[Response(
        status: 200,
        type: 'array{data: array{sesiones_completadas_hoy: int, minutos_enfoque_semana: int, tareas_por_estado: array{pendiente: int, en_progreso: int, hecha: int}, minutos_ultimos_7_dias: list<array{fecha: string, minutos: int}>, minutos_por_categoria: list<array{nombre: string, color: string|null, minutos: int}>}}',
    )]
    public function __invoke(Request $request, DashboardStats $stats): JsonResponse
    {
        $data = $stats->forUser($request->user());

        $tareasPorEstado = [];
        foreach (['pendiente', 'en_progreso', 'hecha'] as $estado) {
            $tareasPorEstado[$estado] = (int) ($data['taskStatusCounts'][$estado] ?? 0);
        }

        $minutosUltimos7Dias = $data['dailyFocus']
            ->map(fn (array $day) => [
                'fecha' => (string) $day['date'],
                'minutos' => (int) $day['minutes'],
            ])
            ->values()
            ->all();

        $minutosPorCategoria = $data['minutesByCategory']
            ->map(fn ($category) => [
                'nombre' => (string) $category->name,
                'color' => $category->color === null ? null : (string) $category->color,
                'minutos' => (int) $category->minutes,
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'sesiones_completadas_hoy' => (int) $data['completedSessionsToday'],
                'minutos_enfoque_semana' => (int) $data['minutesThisWeek'],
                'tareas_por_estado' => $tareasPorEstado,
                'minutos_ultimos_7_dias' => $minutosUltimos7Dias,
                'minutos_por_categoria' => $minutosPorCategoria,
            ],
        ]);
    }
}
