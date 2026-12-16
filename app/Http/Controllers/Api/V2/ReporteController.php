<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ReporteTareasRequest;
use App\Queries\TareaReporteQuery;
use Dedoc\Scramble\Attributes\Api;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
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

        $tasksQuery = $query->apply(
            $request->user()
                ->tasks()
                ->with('category')
                ->withCount([
                    'focusSessions as completed_cycles' => fn ($query) => $query->where('completed', true),
                ]),
            $data,
        );

        if ((clone $tasksQuery)->reorder()->count() > $cap) {
            return response()->json([
                'message' => "El reporte supera el límite de {$cap} filas. Ajusta los filtros.",
            ], 422);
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
}
