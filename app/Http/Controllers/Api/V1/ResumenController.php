<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DashboardStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResumenController extends Controller
{
    public function __invoke(Request $request, DashboardStats $stats): JsonResponse
    {
        $data = $stats->forUser($request->user());

        return response()->json([
            'data' => [
                'sesiones_completadas_hoy' => $data['completedSessionsToday'],
                'minutos_enfoque_semana' => $data['minutesThisWeek'],
                'tareas_por_estado' => $data['taskStatusCounts'],
                'minutos_ultimos_7_dias' => $data['dailyFocus']
                    ->map(fn (array $day) => [
                        'fecha' => $day['date'],
                        'minutos' => $day['minutes'],
                    ])
                    ->values(),
                'minutos_por_categoria' => $data['minutesByCategory']
                    ->map(fn ($category) => [
                        'nombre' => $category->name,
                        'color' => $category->color,
                        'minutos' => (int) $category->minutes,
                    ])
                    ->values(),
            ],
        ]);
    }
}
