<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Services\TaskWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;

class TaskController extends Controller
{
    public function index(Project $project): AnonymousResourceCollection
    {
        $this->authorize('view', $project);

        $tasks = $project->tasks()
            ->with('assignee')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return TaskResource::collection($tasks);
    }

    public function store(StoreTaskRequest $request, Project $project, TaskWorkflow $workflow): JsonResponse
    {
        $this->authorize('create', [Task::class, $project]);

        $data = $request->validated();

        $task = new Task(Arr::except($data, ['status']));

        // En esta fase el responsable siempre es el dueño; el cliente no lo elige.
        $task->project_id = $project->id;
        $task->assignee_id = $project->owner_id;
        $task->priority = TaskPriority::from($data['priority'] ?? TaskPriority::Medium->value);

        $workflow->apply(
            $task,
            TaskStatus::from($data['status'] ?? TaskStatus::Todo->value),
            $project->owner_id,
        );

        $task->save();
        $task->load('assignee');

        return (new TaskResource($task))->response()->setStatusCode(201);
    }

    public function show(Project $project, Task $task): TaskResource
    {
        $this->authorize('view', $task);

        $task->load('assignee');

        return new TaskResource($task);
    }

    public function update(UpdateTaskRequest $request, Project $project, Task $task, TaskWorkflow $workflow): TaskResource
    {
        $this->authorize('update', $task);

        $data = $request->validated();

        // El responsable no se modifica en esta fase (no forma parte de validated()).
        $task->fill(Arr::except($data, ['status']));

        if (array_key_exists('status', $data)) {
            $workflow->apply($task, TaskStatus::from($data['status']), $project->owner_id);
        }

        $task->save();
        $task->load('assignee');

        return new TaskResource($task);
    }

    public function destroy(Project $project, Task $task): Response
    {
        $this->authorize('delete', $task);

        $task->delete();

        return response()->noContent();
    }
}
