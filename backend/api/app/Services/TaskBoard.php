<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Mantiene el orden del tablero: posiciones contiguas 0..n-1 dentro de cada
 * (proyecto, estado). Todas las escrituras que afectan al orden pasan por aquí,
 * y la validación de la transición la decide TaskWorkflow.
 */
class TaskBoard
{
    public function __construct(private readonly TaskWorkflow $workflow) {}

    /**
     * Coloca una tarea recién creada al final del carril que le corresponda.
     */
    public function create(Task $task, TaskStatus $requested, User $actor, Project $project): Task
    {
        return DB::transaction(function () use ($task, $requested, $actor, $project) {
            $this->lockBoard($task->project_id);

            $this->workflow->apply($task, $requested, $actor, $project->owner_id);

            $task->position = $this->nextPosition($task->project_id, $task->status);
            $task->save();

            return $task;
        });
    }

    /**
     * Cambia el estado de una tarea desde el selector o el formulario de edición.
     * Si cambia de carril, se coloca al final del destino; si no, conserva su posición.
     */
    public function updateStatus(
        Task $task,
        TaskStatus $requested,
        User $actor,
        Project $project,
        ?string $comment = null,
    ): Task {
        return DB::transaction(function () use ($task, $requested, $actor, $project, $comment) {
            $this->lockBoard($task->project_id);

            $previousStatus = $task->status;
            $returnComment = $this->workflow->apply($task, $requested, $actor, $project->owner_id, $comment);
            $finalStatus = $task->status;

            if ($finalStatus === $previousStatus) {
                $task->save();
            } else {
                $task->position = $this->nextPosition($task->project_id, $finalStatus);
                $task->save();

                $this->renumber($task->project_id, $previousStatus);
            }

            $this->storeReturnComment($task, $actor, $returnComment);

            return $task->refresh();
        });
    }

    /**
     * Mueve una tarea a un carril y, opcionalmente, a un índice concretos.
     * Sin posición (null), se añade al final del carril final.
     */
    public function move(
        Task $task,
        TaskStatus $requested,
        ?int $position,
        User $actor,
        Project $project,
        ?string $comment = null,
    ): Task {
        return DB::transaction(function () use ($task, $requested, $position, $actor, $project, $comment) {
            $this->lockBoard($task->project_id);

            $previousStatus = $task->status;
            $returnComment = $this->workflow->apply($task, $requested, $actor, $project->owner_id, $comment);
            $finalStatus = $task->status;

            // Tareas que ya están en el carril destino (sin contar la tarea movida).
            $orderedIds = $this->orderedIds($task->project_id, $finalStatus, $task->id);

            $index = $position === null
                ? count($orderedIds)
                : max(0, min($position, count($orderedIds)));

            array_splice($orderedIds, $index, 0, [$task->id]);

            // Guardamos primero estado y posición de la tarea para que la renumeración la incluya.
            $task->position = $index;
            $task->save();

            $this->applyPositions($orderedIds);

            if ($previousStatus !== $finalStatus) {
                $this->renumber($task->project_id, $previousStatus);
            }

            $this->storeReturnComment($task, $actor, $returnComment);

            return $task->refresh();
        });
    }

    /**
     * Borra una tarea y cierra el hueco que deja en su carril.
     */
    public function remove(Task $task): void
    {
        DB::transaction(function () use ($task) {
            $this->lockBoard($task->project_id);

            $projectId = $task->project_id;
            $status = $task->status;

            $task->delete();

            $this->renumber($projectId, $status);
        });
    }

    /**
     * Guarda el comentario de una devolución a En proceso (si la transición lo era).
     */
    private function storeReturnComment(Task $task, User $actor, ?string $comment): void
    {
        if ($comment === null) {
            return;
        }

        $task->comments()->create([
            'user_id' => $actor->id,
            'body' => $comment,
        ]);
    }

    /**
     * Bloquea las tareas del proyecto durante la transacción para calcular posiciones estables.
     */
    private function lockBoard(int $projectId): void
    {
        Task::query()
            ->where('project_id', $projectId)
            ->lockForUpdate()
            ->get(['id', 'status', 'position']);
    }

    private function nextPosition(int $projectId, TaskStatus $status): int
    {
        return Task::query()
            ->where('project_id', $projectId)
            ->where('status', $status->value)
            ->count();
    }

    /**
     * @return array<int, int>
     */
    private function orderedIds(int $projectId, TaskStatus $status, ?int $excludeTaskId = null): array
    {
        return Task::query()
            ->where('project_id', $projectId)
            ->where('status', $status->value)
            ->when($excludeTaskId !== null, fn ($query) => $query->whereKeyNot($excludeTaskId))
            ->orderBy('position')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function renumber(int $projectId, TaskStatus $status, ?int $excludeTaskId = null): void
    {
        $this->applyPositions($this->orderedIds($projectId, $status, $excludeTaskId));
    }

    /**
     * @param  array<int, int>  $orderedIds
     */
    private function applyPositions(array $orderedIds): void
    {
        foreach ($orderedIds as $position => $id) {
            Task::query()->whereKey($id)->update(['position' => $position]);
        }
    }
}
