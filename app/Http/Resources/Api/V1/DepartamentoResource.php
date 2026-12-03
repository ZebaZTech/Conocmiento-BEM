<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DepartamentoResource extends JsonResource
{
    /**
     * @return array{id: int|null, name: string|null, description: string|null, population: int|null, surface: float|null, phone_prefix: string|null, capital_city_id: int|null}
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
            'phone_prefix' => isset($data['phonePrefix']) ? (string) $data['phonePrefix'] : null,
            'capital_city_id' => isset($data['cityCapitalId']) ? (int) $data['cityCapitalId'] : null,
        ];
    }
}
