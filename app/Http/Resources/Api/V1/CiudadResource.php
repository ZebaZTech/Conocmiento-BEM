<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CiudadResource extends JsonResource
{
    /**
     * @return array{id: int|null, name: string|null, description: string|null, population: int|null, surface: float|null, postal_code: string|null, department_id: int|null}
     */
    public function toArray(Request $request): array
    {
        $data = is_array($this->resource) ? $this->resource : [];

        return [
            'id' => isset($data['id']) ? (int) $data['id'] : null,
            'name' => isset($data['name']) ? (string) $data['name'] : null,
            'description' => isset($data['description']) ? (string) $data['description'] : null,
            'population' => isset($data['population']) ? (int) $data['population'] : null,
            'surface' => isset($data['surface']) ? (float) $data['surface'] : null,
            'postal_code' => isset($data['postalCode']) ? (string) $data['postalCode'] : null,
            'department_id' => isset($data['departmentId']) ? (int) $data['departmentId'] : null,
        ];
    }
}
