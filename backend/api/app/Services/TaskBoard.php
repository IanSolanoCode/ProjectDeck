<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Mantiene el orden del tablero: posiciones contiguas 0..n-1 dentro de cada
 * (proyecto, estado). Todas las escrituras que afectan al orden pasan por aquí.
 */
class TaskBoard
{
    public function __construct(private readonly TaskWorkflow $workflow) {}

    /**
     * Coloca una tarea recién creada al final del carril que le corresponda
     * (aplicando antes la regla de estados).
     */
    public function create(Task $task, TaskStatus $requested, int $ownerId): Task
    {
        return DB::transaction(function () use ($task, $requested, $ownerId) {
            $this->lockBoard($task->project_id);

            $this->workflow->apply($task, $requested, $ownerId);

            $task->position = $this->nextPosition($task->project_id, $task->status);
            $task->save();

            return $task;
        });
    }

    /**
     * Cambia el estado de una tarea desde el selector o el formulario de edición.
     * Si cambia de carril, se coloca al final del destino; si no, conserva su posición.
     */
    public function updateStatus(Task $task, TaskStatus $requested, int $ownerId): Task
    {
        return DB::transaction(function () use ($task, $requested, $ownerId) {
            $this->lockBoard($task->project_id);

            $previousStatus = $task->status;
            $finalStatus = $this->workflow->resolveStatus($requested, $task->assignee_id, $ownerId);

            $this->workflow->apply($task, $requested, $ownerId);

            if ($finalStatus === $previousStatus) {
                $task->save();

                return $task;
            }

            $task->position = $this->nextPosition($task->project_id, $finalStatus);
            $task->save();

            $this->renumber($task->project_id, $previousStatus);

            return $task->refresh();
        });
    }

    /**
     * Mueve una tarea a un carril y a un índice concretos (arrastrar y soltar).
     * El estado final lo decide TaskWorkflow; la posición se ajusta al tamaño del carril.
     */
    public function move(Task $task, TaskStatus $requested, int $position, int $ownerId): Task
    {
        return DB::transaction(function () use ($task, $requested, $position, $ownerId) {
            $this->lockBoard($task->project_id);

            $previousStatus = $task->status;
            $finalStatus = $this->workflow->resolveStatus($requested, $task->assignee_id, $ownerId);

            $this->workflow->apply($task, $requested, $ownerId);

            // Tareas que ya están en el carril destino (sin contar la tarea movida).
            $orderedIds = $this->orderedIds($task->project_id, $finalStatus, $task->id);

            $index = max(0, min($position, count($orderedIds)));
            array_splice($orderedIds, $index, 0, [$task->id]);

            // Guardamos primero estado y posición de la tarea para que la renumeración la incluya.
            $task->position = $index;
            $task->save();

            $this->applyPositions($orderedIds);

            if ($previousStatus !== $finalStatus) {
                $this->renumber($task->project_id, $previousStatus);
            }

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
