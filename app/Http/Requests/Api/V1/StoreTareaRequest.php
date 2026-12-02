<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTareaRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('create', Task::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'notes' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['pendiente', 'en_progreso', 'hecha'])],
            'estimated_cycles' => ['required', 'integer', 'between:1,20'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'El título es obligatorio.',
            'title.string' => 'El título debe ser un texto.',
            'title.max' => 'El título no puede superar los 255 caracteres.',
            'category_id.integer' => 'La categoría debe ser un número entero.',
            'category_id.exists' => 'La categoría seleccionada no existe.',
            'notes.string' => 'Las notas deben ser un texto.',
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'El estado debe ser pendiente, en_progreso o hecha.',
            'estimated_cycles.required' => 'Los ciclos estimados son obligatorios.',
            'estimated_cycles.integer' => 'Los ciclos estimados deben ser un número entero.',
            'estimated_cycles.between' => 'Los ciclos estimados deben estar entre 1 y 20.',
        ];
    }
}
