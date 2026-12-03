<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexCiudadRequest;
use App\Http\Requests\Api\V1\IndexDepartamentoRequest;
use App\Http\Resources\Api\V1\CiudadResource;
use App\Http\Resources\Api\V1\DepartamentoResource;
use App\Services\ApiColombiaService;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

#[Group(name: 'Colombia', description: 'Departamentos y ciudades obtenidos de api-colombia.com.', weight: 6)]
class ColombiaController extends Controller
{
    public function __construct(private readonly ApiColombiaService $service) {}

    #[Endpoint(
        title: 'Listar departamentos',
        description: 'Devuelve los departamentos de Colombia con paginación. Los datos provienen de api-colombia.com y se almacenan en caché. Si el servicio externo falla, responde 503.',
    )]
    #[QueryParameter('q', 'Busca el texto en el nombre del departamento.', type: 'string', example: 'antioquia')]
    #[QueryParameter('per_page', 'Cantidad de resultados por página, entre 1 y 50.', type: 'integer', default: 15, example: 15)]
    public function departamentos(IndexDepartamentoRequest $request): AnonymousResourceCollection
    {
        $data = $request->validated();
        $perPage = (int) ($data['per_page'] ?? 15);

        return DepartamentoResource::collection(
            $this->paginate($this->service->departamentos(), $perPage, $request, $data['q'] ?? null),
        );
    }

    #[Endpoint(
        title: 'Ver departamento',
        description: 'Devuelve un departamento de Colombia. Los datos provienen de api-colombia.com y se almacenan en caché. Si el departamento no existe responde 404; si el servicio externo falla, responde 503.',
    )]
    #[PathParameter('id', 'Identificador del departamento.', type: 'integer', example: 1)]
    public function departamento(int $id): DepartamentoResource
    {
        return new DepartamentoResource($this->service->departamento($id));
    }

    #[Endpoint(
        title: 'Listar ciudades de un departamento',
        description: 'Devuelve las ciudades de un departamento con paginación. Los datos provienen de api-colombia.com y se almacenan en caché. Si el departamento no existe responde 404; si el servicio externo falla, responde 503.',
    )]
    #[PathParameter('id', 'Identificador del departamento.', type: 'integer', example: 1)]
    #[QueryParameter('q', 'Busca el texto en el nombre de la ciudad.', type: 'string', example: 'medellin')]
    #[QueryParameter('per_page', 'Cantidad de resultados por página, entre 1 y 50.', type: 'integer', default: 15, example: 15)]
    public function ciudades(IndexCiudadRequest $request, int $id): AnonymousResourceCollection
    {
        $data = $request->validated();
        $perPage = (int) ($data['per_page'] ?? 15);

        return CiudadResource::collection(
            $this->paginate($this->service->ciudades($id), $perPage, $request, $data['q'] ?? null),
        );
    }

    private function paginate(array $items, int $perPage, Request $request, ?string $search): LengthAwarePaginator
    {
        $collection = collect($items);

        if ($search !== null && $search !== '') {
            $term = Str::lower($search);

            $collection = $collection->filter(
                fn ($item): bool => Str::contains(Str::lower((string) data_get($item, 'name', '')), $term),
            );
        }

        $collection = $collection->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $collection->forPage($page, $perPage)->values(),
            $collection->count(),
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => $request->query(),
            ],
        );
    }
}
