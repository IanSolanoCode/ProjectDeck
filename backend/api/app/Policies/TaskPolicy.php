<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    /**
     * En esta fase solo el dueño del proyecto puede ver sus tareas.
     */
    public function view(User $user, Task $task): bool
    {
        return $task->project->owner_id === $user->id;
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

    public function delete(User $user, Task $task): bool
    {
        return $task->project->owner_id === $user->id;
    }
}
