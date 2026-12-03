<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CiudadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => data_get($this->resource, 'id'),
            'name' => data_get($this->resource, 'name'),
            'description' => data_get($this->resource, 'description'),
            'population' => data_get($this->resource, 'population'),
            'surface' => data_get($this->resource, 'surface'),
            'postal_code' => data_get($this->resource, 'postalCode'),
            'department_id' => data_get($this->resource, 'departmentId'),
        ];
    }
}
