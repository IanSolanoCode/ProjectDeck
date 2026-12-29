<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\MoveTaskRequest;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Services\TaskBoard;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;

class TaskController extends Controller
{
    public function index(Project $project): AnonymousResourceCollection
    {
        $this->authorize('view', $project);

        return TaskResource::collection($this->boardTasks($project));
    }

    public function store(StoreTaskRequest $request, Project $project, TaskBoard $board): JsonResponse
    {
        $this->authorize('create', [Task::class, $project]);

        $data = $request->validated();

        $task = new Task(Arr::except($data, ['status']));

        // En esta fase el responsable siempre es el dueño; el cliente no lo elige.
        $task->project_id = $project->id;
        $task->assignee_id = $project->owner_id;
        $task->priority = TaskPriority::from($data['priority'] ?? TaskPriority::Medium->value);

        $board->create(
            $task,
            TaskStatus::from($data['status'] ?? TaskStatus::Todo->value),
            $project->owner_id,
        );

        $task->load('assignee');

        return (new TaskResource($task))->response()->setStatusCode(201);
    }

    public function show(Project $project, Task $task): TaskResource
    {
        $this->authorize('view', $task);

        $task->load('assignee');

        return new TaskResource($task);
    }

    public function update(UpdateTaskRequest $request, Project $project, Task $task, TaskBoard $board): TaskResource
    {
        $this->authorize('update', $task);

        $data = $request->validated();

        // El responsable no se modifica en esta fase (no forma parte de validated()).
        $task->fill(Arr::except($data, ['status']));

        if (array_key_exists('status', $data)) {
            // Cambia de estado y, si cambia de carril, se coloca al final del destino.
            $board->updateStatus($task, TaskStatus::from($data['status']), $project->owner_id);
        } else {
            $task->save();
        }

        $task->load('assignee');

        return new TaskResource($task);
    }

    /**
     * Arrastrar y soltar: mueve la tarea a un carril y a un índice concretos.
     * Devuelve el tablero completo ya normalizado (orden y estado reales).
     */
    public function move(MoveTaskRequest $request, Project $project, Task $task, TaskBoard $board): AnonymousResourceCollection
    {
        $this->authorize('move', $task);

        $data = $request->validated();

        $board->move(
            $task,
            TaskStatus::from($data['status']),
            (int) $data['position'],
            $project->owner_id,
        );

        return TaskResource::collection($this->boardTasks($project));
    }

    public function destroy(Project $project, Task $task, TaskBoard $board): Response
    {
        $this->authorize('delete', $task);

        $board->remove($task);

        return response()->noContent();
    }

    /**
     * Tareas del proyecto en orden de tablero: primero por carril
     * (todo, in_progress, in_review, approved) y después por posición.
     */
    private function boardTasks(Project $project): Collection
    {
        return $project->tasks()
            ->with('assignee')
            ->orderByRaw("CASE status
                WHEN 'todo' THEN 0
                WHEN 'in_progress' THEN 1
                WHEN 'in_review' THEN 2
                WHEN 'approved' THEN 3
                ELSE 4
            END")
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }
}
