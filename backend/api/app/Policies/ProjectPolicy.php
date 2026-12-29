<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    /**
     * El índice siempre se filtra por dueño en el controlador.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * El dueño y los miembros del proyecto pueden verlo (y sus tareas).
     */
    public function view(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id || $project->isMember($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id;
    }

    public function delete(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id;
    }

    /**
     * Agregar o quitar miembros es decisión exclusiva del dueño.
     */
    public function manageMembers(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id;
    }
}
