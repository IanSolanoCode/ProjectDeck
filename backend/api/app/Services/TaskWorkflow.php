<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;

class TaskWorkflow
{
    /**
     * Resuelve el estado real que se guardará.
     *
     * Las tareas del dueño pasan directo a Aprobada cuando se pide "En revisión".
     * Una tarea sin responsable (o de otra persona) conserva "En revisión".
     */
    public function resolveStatus(TaskStatus $requested, ?int $assigneeId, int $ownerId): TaskStatus
    {
        if ($requested === TaskStatus::InReview && $assigneeId === $ownerId) {
            return TaskStatus::Approved;
        }

        return $requested;
    }

    /**
     * Aplica el estado solicitado a la tarea y mantiene approved_at coherente.
     */
    public function apply(Task $task, TaskStatus $requested, int $ownerId): void
    {
        $status = $this->resolveStatus($requested, $task->assignee_id, $ownerId);

        $task->status = $status;

        $task->approved_at = match (true) {
            $status !== TaskStatus::Approved => null,
            $task->approved_at === null => now(),
            default => $task->approved_at,
        };
    }
}
