<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'tasks_count' => (int) ($this->tasks_count ?? 0),
            'approved_tasks_count' => (int) ($this->approved_tasks_count ?? 0),
            'role' => $this->roleFor($request->user()),
            'owner' => $this->whenLoaded('owner', fn () => new CompanionResource($this->owner)),
            'members_count' => (int) ($this->members_count ?? 0),
            'members' => $this->whenLoaded('members', fn () => CompanionResource::collection($this->members)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function roleFor(?User $user): string
    {
        return $user !== null && $this->owner_id === $user->id ? 'owner' : 'member';
    }
}
