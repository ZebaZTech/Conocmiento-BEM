<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTareaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'estado' => ['sometimes', 'nullable', Rule::in(['pendiente', 'en_progreso', 'hecha'])],
            'categoria_id' => ['sometimes', 'nullable', 'integer'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'desde' => ['sometimes', 'nullable', 'date'],
            'hasta' => array_filter([
                'sometimes',
                'nullable',
                'date',
                $this->filled('desde') ? 'after_or_equal:desde' : null,
            ]),
            'orden' => ['sometimes', 'nullable', Rule::in(['created_at', 'title', 'status'])],
            'direccion' => ['sometimes', 'nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'estado.in' => 'El estado debe ser pendiente, en_progreso o hecha.',
            'categoria_id.integer' => 'La categoría debe ser un número entero.',
            'q.string' => 'La búsqueda debe ser un texto.',
            'q.max' => 'La búsqueda no puede superar los 255 caracteres.',
            'desde.date' => 'La fecha desde no es válida.',
            'hasta.date' => 'La fecha hasta no es válida.',
            'hasta.after_or_equal' => 'La fecha hasta debe ser igual o posterior a la fecha desde.',
            'orden.in' => 'El orden debe ser created_at, title o status.',
            'direccion.in' => 'La dirección debe ser asc o desc.',
            'per_page.integer' => 'El número de resultados por página debe ser un entero.',
            'per_page.min' => 'El número de resultados por página debe ser al menos 1.',
            'per_page.max' => 'El número de resultados por página no puede superar 50.',
        ];
    }
}
