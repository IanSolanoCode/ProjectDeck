<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Compañeros (relación mutua por código) y miembros de un proyecto.
 *
 * Al quitar un miembro o eliminar un compañero, las tareas asignadas a quien
 * pierde el acceso quedan "Sin responsable" (assignee_id = null), conservando
 * estado, posición y comentarios.
 */
class TeamService
{
    public function addCompanion(User $user, string $code): User
    {
        $companion = User::query()->where('friend_code', $code)->first();

        if ($companion === null) {
            throw ValidationException::withMessages([
                'code' => 'No encontramos a ningún usuario con ese código.',
            ]);
        }

        if ($companion->id === $user->id) {
            throw ValidationException::withMessages([
                'code' => 'No puedes agregarte a ti mismo como compañero.',
            ]);
        }

        if ($user->isCompanionWith($companion)) {
            throw ValidationException::withMessages([
                'code' => 'Ya son compañeros.',
            ]);
        }

        DB::transaction(function () use ($user, $companion) {
            $now = now();

            DB::table('companions')->insert([
                ['user_id' => $user->id, 'companion_id' => $companion->id, 'created_at' => $now, 'updated_at' => $now],
                ['user_id' => $companion->id, 'companion_id' => $user->id, 'created_at' => $now, 'updated_at' => $now],
            ]);
        });

        return $companion;
    }

    /**
     * Elimina la relación mutua y toda membresía cruzada entre ambos usuarios.
     */
    public function removeCompanion(User $user, User $companion): void
    {
        if (! $user->isCompanionWith($companion)) {
            throw (new ModelNotFoundException)->setModel(User::class, [$companion->id]);
        }

        DB::transaction(function () use ($user, $companion) {
            // Proyectos de $user donde $companion era miembro.
            $projectsOfUser = $user->ownedProjects()
                ->whereHas('members', fn ($members) => $members->whereKey($companion->id))
                ->get();

            $this->removeFromProjects($projectsOfUser, $companion);

            // Proyectos de $companion donde $user era miembro (la relación es mutua).
            $projectsOfCompanion = $companion->ownedProjects()
                ->whereHas('members', fn ($members) => $members->whereKey($user->id))
                ->get();

            $this->removeFromProjects($projectsOfCompanion, $user);

            DB::table('companions')
                ->where(function ($query) use ($user, $companion) {
                    $query->where('user_id', $user->id)->where('companion_id', $companion->id);
                })
                ->orWhere(function ($query) use ($user, $companion) {
                    $query->where('user_id', $companion->id)->where('companion_id', $user->id);
                })
                ->delete();
        });
    }

    public function addMember(Project $project, User $member): void
    {
        if ($member->id === $project->owner_id) {
            throw ValidationException::withMessages([
                'user_id' => 'El dueño ya forma parte del proyecto.',
            ]);
        }

        if (! $project->owner->isCompanionWith($member)) {
            throw ValidationException::withMessages([
                'user_id' => 'Solo puedes agregar a tus compañeros.',
            ]);
        }

        if ($project->isMember($member)) {
            throw ValidationException::withMessages([
                'user_id' => 'Ya es miembro del proyecto.',
            ]);
        }

        $project->members()->attach($member->id);
    }

    public function removeMember(Project $project, User $member): void
    {
        if (! $project->isMember($member)) {
            throw (new ModelNotFoundException)->setModel(User::class, [$member->id]);
        }

        DB::transaction(function () use ($project, $member) {
            $this->unassignTasks($project, $member);
            $project->members()->detach($member->id);
        });
    }

    /**
     * @param  iterable<int, Project>  $projects
     */
    private function removeFromProjects(iterable $projects, User $member): void
    {
        foreach ($projects as $project) {
            $this->unassignTasks($project, $member);
            $project->members()->detach($member->id);
        }
    }

    private function unassignTasks(Project $project, User $member): void
    {
        $project->tasks()
            ->where('assignee_id', $member->id)
            ->update(['assignee_id' => null, 'updated_at' => now()]);
    }
}
