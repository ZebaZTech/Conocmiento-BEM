<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class IndexSesionEnfoqueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tarea_id' => ['sometimes', 'nullable', 'integer'],
            'completada' => ['sometimes', 'nullable', 'boolean'],
            'desde' => ['sometimes', 'nullable', 'date'],
            'hasta' => array_filter([
                'sometimes',
                'nullable',
                'date',
                $this->filled('desde') ? 'after_or_equal:desde' : null,
            ]),
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'tarea_id.integer' => 'La tarea debe ser un número entero.',
            'completada.boolean' => 'El filtro de completada debe ser verdadero o falso.',
            'desde.date' => 'La fecha desde no es válida.',
            'hasta.date' => 'La fecha hasta no es válida.',
            'hasta.after_or_equal' => 'La fecha hasta debe ser igual o posterior a la fecha desde.',
            'per_page.integer' => 'El número de resultados por página debe ser un entero.',
            'per_page.min' => 'El número de resultados por página debe ser al menos 1.',
            'per_page.max' => 'El número de resultados por página no puede superar 50.',
        ];
    }
}
