<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ReporteTareasRequest;
use App\Queries\TareaReporteQuery;
use App\Services\DailyFocusAverage;
use App\Services\DashboardStats;
use Barryvdh\DomPDF\Facade\Pdf;
use Dedoc\Scramble\Attributes\Api;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Api(only: ['v2'])]
#[Group(name: 'Reportes', description: 'Descargas de reportes de tareas y resumen.', weight: 6)]
class ReporteController extends Controller
{
    #[Endpoint(
        title: 'Descargar tareas en Excel',
        description: 'Descarga las tareas del usuario autenticado en formato XLSX. Acepta los mismos filtros del listado v2.',
    )]
    #[QueryParameter('estado', 'Filtra por estado de la tarea.', type: 'string', example: 'pendiente')]
    #[QueryParameter('categoria_id', 'Filtra por el identificador de una categoría.', type: 'integer', example: 1)]
    #[QueryParameter('q', 'Busca el texto en el título y en las notas.', type: 'string', example: 'laravel')]
    #[QueryParameter('desde', 'Fecha mínima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-01-01')]
    #[QueryParameter('hasta', 'Fecha máxima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-12-31')]
    #[QueryParameter('orden', 'Campo de ordenamiento: created_at, title o status.', type: 'string', example: 'created_at')]
    #[QueryParameter('direccion', 'Dirección del ordenamiento: asc o desc.', type: 'string', example: 'desc')]
    #[Response(
        status: 200,
        description: 'Archivo XLSX con las tareas.',
        mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        type: 'string',
        format: 'binary',
    )]
    public function tareasXlsx(ReporteTareasRequest $request, TareaReporteQuery $query): BinaryFileResponse|JsonResponse
    {
        $data = $request->validated();
        $cap = (int) config('reportes.max_filas_xlsx', 5000);
        $tasksQuery = $this->tareasFiltradas($request, $query, $data);

        if ($this->superaLimite($tasksQuery, $cap)) {
            return $this->respuestaLimite($cap);
        }

        $path = tempnam(sys_get_temp_dir(), 'focuswork_tareas_');

        $options = new Options;
        $options->setColumnWidth(8, 1);
        $options->setColumnWidth(35, 2);
        $options->setColumnWidth(14, 3);
        $options->setColumnWidth(24, 4);
        $options->setColumnWidth(45, 5);
        $options->setColumnWidth(18, 6);
        $options->setColumnWidth(20, 7);
        $options->setColumnWidth(20, 8);

        $writer = new Writer($options);
        $writer->openToFile($path);

        $headerStyle = (new Style)->setFontBold();

        $writer->addRow(Row::fromValues([
            'ID',
            'Título',
            'Estado',
            'Categoría',
            'Notas',
            'Ciclos completados',
            'Creada',
            'Actualizada',
        ], $headerStyle));

        foreach ($tasksQuery->limit($cap)->get() as $task) {
            $writer->addRow(Row::fromValues([
                $task->id,
                $task->title,
                $task->status,
                $task->category?->name ?? 'Sin categoría',
                $task->notes ?? '',
                (int) ($task->completed_cycles ?? 0),
                $task->created_at?->format('Y-m-d H:i'),
                $task->updated_at?->format('Y-m-d H:i'),
            ]));
        }

        $writer->close();

        return response()
            ->download($path, 'tareas.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    #[Endpoint(
        title: 'Descargar tareas en PDF',
        description: 'Descarga las tareas del usuario autenticado en formato PDF. Acepta los mismos filtros del listado v2.',
    )]
    #[QueryParameter('estado', 'Filtra por estado de la tarea.', type: 'string', example: 'pendiente')]
    #[QueryParameter('categoria_id', 'Filtra por el identificador de una categoría.', type: 'integer', example: 1)]
    #[QueryParameter('q', 'Busca el texto en el título y en las notas.', type: 'string', example: 'laravel')]
    #[QueryParameter('desde', 'Fecha mínima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-01-01')]
    #[QueryParameter('hasta', 'Fecha máxima de creación en formato YYYY-MM-DD.', type: 'string', format: 'date', example: '2026-12-31')]
    #[QueryParameter('orden', 'Campo de ordenamiento: created_at, title o status.', type: 'string', example: 'created_at')]
    #[QueryParameter('direccion', 'Dirección del ordenamiento: asc o desc.', type: 'string', example: 'desc')]
    #[Response(
        status: 200,
        description: 'Archivo PDF con las tareas.',
        mediaType: 'application/pdf',
        type: 'string',
        format: 'binary',
    )]
    public function tareasPdf(ReporteTareasRequest $request, TareaReporteQuery $query): HttpResponse|JsonResponse
    {
        $data = $request->validated();
        $cap = (int) config('reportes.max_filas_pdf', 1000);
        $tasksQuery = $this->tareasFiltradas($request, $query, $data);

        if ($this->superaLimite($tasksQuery, $cap)) {
            return $this->respuestaLimite($cap);
        }

        $tareas = $tasksQuery->limit($cap)->get()->map(fn ($task) => [
            'id' => $task->id,
            'titulo' => $task->title,
            'estado' => $task->status,
            'categoria' => $task->category?->name ?? 'Sin categoría',
            'ciclos' => (int) ($task->completed_cycles ?? 0),
            'creada' => $task->created_at?->format('Y-m-d H:i'),
            'notas' => Str::limit($task->notes ?? '', 80),
        ]);

        return Pdf::loadView('reportes.tareas-pdf', [
            'usuario' => $request->user()->name,
            'generadoEn' => now()->format('d/m/Y H:i'),
            'filtros' => $this->filtrosAplicados($data),
            'tareas' => $tareas,
        ])
            ->setPaper('a4', 'landscape')
            ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false])
            ->download('tareas.pdf');
    }

    #[Endpoint(
        title: 'Descargar resumen en Excel',
        description: 'Descarga el resumen de tareas y enfoque del usuario autenticado en formato XLSX.',
    )]
    #[Response(
        status: 200,
        description: 'Archivo XLSX con el resumen.',
        mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        type: 'string',
        format: 'binary',
    )]
    public function resumenXlsx(Request $request, DashboardStats $stats, DailyFocusAverage $average): BinaryFileResponse
    {
        $data = $stats->forUser($request->user());
        $promedioDiario = $average->average($data['dailyFocus']);

        $path = tempnam(sys_get_temp_dir(), 'focuswork_resumen_');

        $options = new Options;
        $options->setColumnWidth(42, 1);
        $options->setColumnWidth(18, 2);
        $options->setColumnWidth(14, 3);

        $writer = new Writer($options);
        $writer->openToFile($path);

        $headerStyle = (new Style)->setFontBold();

        $writer->getCurrentSheet()->setName('Resumen');
        $writer->addRow(Row::fromValues(['Métrica', 'Valor'], $headerStyle));
        $writer->addRow(Row::fromValues(['Sesiones completadas hoy', (int) $data['completedSessionsToday']]));
        $writer->addRow(Row::fromValues(['Minutos de enfoque en la semana', (int) $data['minutesThisWeek']]));
        $writer->addRow(Row::fromValues(['Promedio diario de los últimos 7 días', $promedioDiario]));

        foreach (['pendiente' => 'Pendientes', 'en_progreso' => 'En progreso', 'hecha' => 'Hechas'] as $estado => $label) {
            $writer->addRow(Row::fromValues([
                "Tareas {$label}",
                (int) ($data['taskStatusCounts'][$estado] ?? 0),
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Ultimos 7 dias');
        $writer->addRow(Row::fromValues(['Fecha', 'Minutos'], $headerStyle));

        foreach ($data['dailyFocus'] as $dia) {
            $writer->addRow(Row::fromValues([
                (string) $dia['date'],
                (int) $dia['minutes'],
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Por categoria');
        $writer->addRow(Row::fromValues(['Categoría', 'Color', 'Minutos'], $headerStyle));

        foreach ($data['minutesByCategory'] as $categoria) {
            $writer->addRow(Row::fromValues([
                (string) $categoria->name,
                $categoria->color === null ? '' : (string) $categoria->color,
                (int) $categoria->minutes,
            ]));
        }

        $writer->close();

        return response()
            ->download($path, 'resumen.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    private function tareasFiltradas(ReporteTareasRequest $request, TareaReporteQuery $query, array $data): Builder
    {
        return $query->apply(
            $request->user()
                ->tasks()
                ->with('category')
                ->withCount([
                    'focusSessions as completed_cycles' => fn ($query) => $query->where('completed', true),
                ]),
            $data,
        );
    }

    private function superaLimite(Builder $tasksQuery, int $cap): bool
    {
        return (clone $tasksQuery)->reorder()->count() > $cap;
    }

    private function respuestaLimite(int $cap): JsonResponse
    {
        return response()->json([
            'message' => "El reporte supera el límite de {$cap} filas. Ajusta los filtros.",
        ], 422);
    }

    private function filtrosAplicados(array $data): array
    {
        $labels = [
            'estado' => 'Estado',
            'categoria_id' => 'Categoría',
            'q' => 'Texto',
            'desde' => 'Desde',
            'hasta' => 'Hasta',
            'orden' => 'Orden',
            'direccion' => 'Dirección',
        ];

        $filtros = [];

        foreach ($labels as $key => $label) {
            if (! empty($data[$key])) {
                $filtros[$label] = (string) $data[$key];
            }
        }

        return $filtros;
    }
}
