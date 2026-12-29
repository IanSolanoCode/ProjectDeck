<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    /**
     * El dueño y los miembros del proyecto pueden ver todas sus tareas.
     */
    public function view(User $user, Task $task): bool
    {
        return $task->project->owner_id === $user->id || $task->project->isMember($user);
    }

    public function create(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id;
    }

    /**
     * En esta fase solo el dueño puede editar o mover las tareas.
     * En fases posteriores los miembros podrán mover las suyas.
     */
    public function update(User $user, Task $task): bool
    {
        return $task->project->owner_id === $user->id;
    }

    /**
     * Mover en el tablero (cambiar de carril y/o reordenar).
     * En esta fase solo el dueño; en Equipos se permitirá al miembro sobre sus tareas.
     */
    public function move(User $user, Task $task): bool
    {
        return $task->project->owner_id === $user->id;
    }

    public function delete(User $user, Task $task): bool
    {
        return $task->project->owner_id === $user->id;
    }
}
