<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexCiudadRequest;
use App\Http\Requests\Api\V1\IndexDepartamentoRequest;
use App\Http\Resources\Api\V1\CiudadResource;
use App\Http\Resources\Api\V1\DepartamentoResource;
use App\Services\ApiColombiaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class ColombiaController extends Controller
{
    public function __construct(private readonly ApiColombiaService $service) {}

    public function departamentos(IndexDepartamentoRequest $request): AnonymousResourceCollection
    {
        $data = $request->validated();
        $perPage = (int) ($data['per_page'] ?? 15);

        return DepartamentoResource::collection(
            $this->paginate($this->service->departamentos(), $perPage, $request, $data['q'] ?? null),
        );
    }

    public function departamento(int $id): DepartamentoResource
    {
        return new DepartamentoResource($this->service->departamento($id));
    }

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
