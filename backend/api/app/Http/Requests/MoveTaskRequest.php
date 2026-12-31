<?php

namespace App\Http\Requests;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');

        return $task instanceof Task
            && (bool) $this->user()?->can('move', $task);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(TaskStatus::values())],
            // Si se omite, la tarea se añade al final del carril final (lo usa el selector de estado).
            'position' => ['nullable', 'integer', 'min:0'],
            // Comentario obligatorio solo cuando el dueño devuelve a En proceso una tarea de miembro.
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'El estado debe ser por hacer, en proceso, en revisión o aprobada.',
            'position.integer' => 'La posición debe ser un número entero.',
            'position.min' => 'La posición no puede ser negativa.',
            'comment.string' => 'El comentario debe ser texto.',
            'comment.max' => 'El comentario no puede tener más de :max caracteres.',
        ];
    }
}
