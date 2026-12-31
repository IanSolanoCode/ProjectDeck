<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Única fuente de verdad de las reglas de estado de una tarea.
 *
 * Resumen:
 * - Tareas del dueño (o sin responsable): el dueño las mueve libremente; "En revisión"
 *   en una tarea del dueño se guarda como Aprobada. Una tarea sin responsable se queda
 *   en "En revisión".
 * - Tareas de un miembro:
 *   - El miembro responsable solo mueve las suyas, solo si no están aprobadas y nunca
 *     hacia Aprobada. Destinos permitidos: todo, in_progress, in_review.
 *   - El dueño mueve cualquier tarea de un miembro. Desde "En revisión" solo puede
 *     aprobar (→ approved) o devolver a "En proceso" con un comentario obligatorio.
 *     "En revisión" → "Por hacer" en una tarea de miembro no está permitido.
 */
class TaskWorkflow
{
    /**
     * Valida y aplica la transición de estado sobre la tarea.
     *
     * Devuelve el texto del comentario (ya limpio) cuando la transición es una
     * devolución a En proceso que debe guardarse; null en cualquier otro caso.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function apply(
        Task $task,
        TaskStatus $requested,
        User $actor,
        int $ownerId,
        ?string $comment = null,
    ): ?string {
        // Tarea nueva (todavía sin estado): solo la crea el dueño (lo garantiza la Policy).
        if ($task->status === null) {
            $final = $requested === TaskStatus::InReview && $task->assignee_id === $ownerId
                ? TaskStatus::Approved
                : $requested;

            $this->setStatus($task, $final);

            return null;
        }

        $previous = $task->status;
        $isOwnerActor = $actor->id === $ownerId;
        $isOwnerTask = $task->assignee_id === $ownerId;
        $isUnassigned = $task->assignee_id === null;
        $isMemberTask = ! $isOwnerTask && ! $isUnassigned;

        if (! $isOwnerActor) {
            if (! $isMemberTask || $task->assignee_id !== $actor->id) {
                throw new AuthorizationException('No tienes permiso para realizar esta acción.');
            }

            if ($previous === TaskStatus::Approved) {
                throw ValidationException::withMessages([
                    'status' => 'Una tarea aprobada ya no se puede mover.',
                ]);
            }

            if ($requested === TaskStatus::Approved) {
                throw ValidationException::withMessages([
                    'status' => 'Solo el dueño puede aprobar una tarea.',
                ]);
            }

            $this->setStatus($task, $requested);

            return null;
        }

        // A partir de aquí, el actor es el dueño.
        if ($isOwnerTask) {
            $final = $requested === TaskStatus::InReview ? TaskStatus::Approved : $requested;
            $this->setStatus($task, $final);

            return null;
        }

        if ($isUnassigned) {
            $this->setStatus($task, $requested);

            return null;
        }

        // Tarea asignada a un miembro y movida por el dueño.
        if ($previous === TaskStatus::InReview) {
            if ($requested === TaskStatus::InReview) {
                $this->setStatus($task, $requested);

                return null;
            }

            if ($requested === TaskStatus::Approved) {
                $this->setStatus($task, TaskStatus::Approved);

                return null;
            }

            if ($requested === TaskStatus::InProgress) {
                $body = trim((string) $comment);

                if ($body === '') {
                    throw ValidationException::withMessages([
                        'comment' => 'El comentario es obligatorio para devolver la tarea a En proceso.',
                    ]);
                }

                $this->setStatus($task, TaskStatus::InProgress);

                return $body;
            }

            throw ValidationException::withMessages([
                'status' => 'Una tarea en revisión solo se puede aprobar o devolver a En proceso.',
            ]);
        }

        // Tarea de miembro en cualquier otro estado: el dueño puede moverla a cualquier destino.
        $this->setStatus($task, $requested);

        return null;
    }

    private function setStatus(Task $task, TaskStatus $status): void
    {
        $task->status = $status;

        $task->approved_at = match (true) {
            $status !== TaskStatus::Approved => null,
            $task->approved_at === null => now(),
            default => $task->approved_at,
        };
    }
}
