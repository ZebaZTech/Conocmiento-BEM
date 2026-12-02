<?php

namespace App\Http\Requests\Api\V1;

use App\Models\FocusSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreSesionEnfoqueRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('create', FocusSession::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'task_id' => [
                'nullable',
                'integer',
                Rule::exists('tasks', 'id')->where('user_id', $this->user()?->id),
            ],
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'completed' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'task_id.integer' => 'La tarea debe ser un número entero.',
            'task_id.exists' => 'La tarea seleccionada no existe o no te pertenece.',
            'minutes.required' => 'Los minutos son obligatorios.',
            'minutes.integer' => 'Los minutos deben ser un número entero.',
            'minutes.min' => 'Los minutos deben ser al menos 1.',
            'minutes.max' => 'Los minutos no pueden superar 1440.',
            'completed.required' => 'El estado de completada es obligatorio.',
            'completed.boolean' => 'El estado de completada debe ser verdadero o falso.',
        ];
    }
}
