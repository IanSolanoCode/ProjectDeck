<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project
            && (bool) $this->user()?->can('create', [Task::class, $project]);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('title')) {
            $this->merge(['title' => trim((string) $this->input('title'))]);
        }

        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['sometimes', 'required', Rule::in(TaskPriority::values())],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::in(TaskStatus::values())],
            // Si se omite o es null, la tarea se asigna al dueño. Si viene, debe ser el dueño o un miembro actual.
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $project = $this->route('project');
                $assigneeId = $this->input('assignee_id');

                if (! $project instanceof Project || $assigneeId === null) {
                    return;
                }

                $allowed = (int) $assigneeId === $project->owner_id
                    || $project->members()->whereKey((int) $assigneeId)->exists();

                if (! $allowed) {
                    $validator->errors()->add(
                        'assignee_id',
                        'El responsable debe ser el dueño o un miembro del proyecto.',
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'El título de la tarea es obligatorio.',
            'title.string' => 'El título de la tarea debe ser texto.',
            'title.max' => 'El título de la tarea no puede tener más de :max caracteres.',
            'description.string' => 'La descripción debe ser texto.',
            'description.max' => 'La descripción no puede tener más de :max caracteres.',
            'priority.required' => 'La prioridad es obligatoria.',
            'priority.in' => 'La prioridad debe ser baja, media o alta.',
            'due_date.date_format' => 'La fecha límite debe tener el formato AAAA-MM-DD.',
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'El estado debe ser por hacer, en proceso, en revisión o aprobada.',
            'assignee_id.integer' => 'El responsable seleccionado no es válido.',
        ];
    }
}
