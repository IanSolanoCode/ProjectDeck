<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectMemberRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ProjectMemberController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const COUNTS = ['tasks', 'approvedTasks as approved_tasks_count', 'members'];

    public function store(StoreProjectMemberRequest $request, Project $project, TeamService $team): JsonResponse
    {
        $this->authorize('manageMembers', $project);

        /** @var User $member */
        $member = User::query()->findOrFail($request->validated('user_id'));

        $team->addMember($project, $member);

        $project = $project->fresh()->load(['owner', 'members'])->loadCount(self::COUNTS);

        return (new ProjectResource($project))->response()->setStatusCode(201);
    }

    public function destroy(Project $project, User $member, TeamService $team): Response
    {
        $this->authorize('manageMembers', $project);

        $team->removeMember($project, $member);

        return response()->noContent();
    }
}
