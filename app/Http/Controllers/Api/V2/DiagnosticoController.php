<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class DiagnosticoController extends Controller
{
    #[ExcludeRouteFromDocs]
    public function __invoke(): JsonResponse
    {
        if (! config('services.monitoreo.sonda_activa')) {
            return response()->json(['message' => 'Recurso no encontrado.'], 404);
        }

        throw new RuntimeException('Error de diagnóstico controlado para la sonda de monitoreo.');
    }
}
