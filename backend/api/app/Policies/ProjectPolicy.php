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
     * En esta fase solo el dueño ve sus proyectos.
     * En la fase de Equipos se ampliará para permitir también a los miembros.
     */
    public function view(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id;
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
}
