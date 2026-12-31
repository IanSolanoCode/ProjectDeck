<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TaskMemberPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $outsider;

    private Project $project;

    private Task $ownTodoA;

    private Task $ownTodoB;

    private Task $ownInProgress;

    private Task $ownInReview;

    private Task $ownApproved;

    private Task $ownerTask;

    private Task $unassigned;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        $this->owner = User::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@ejemplo.com']);
        $this->member = User::factory()->create(['name' => 'Luis Gómez', 'email' => 'luis@ejemplo.com']);
        $this->outsider = User::factory()->create(['name' => 'Marta Ruiz', 'email' => 'marta@ejemplo.com']);

        $this->project = Project::factory()->for($this->owner, 'owner')->create(['name' => 'Proyecto de Ana']);
        $this->project->members()->attach($this->member->id);

        $this->ownTodoA = $this->makeTask('Luis por hacer A', TaskStatus::Todo, 0, $this->member->id);
        $this->ownTodoB = $this->makeTask('Luis por hacer B', TaskStatus::Todo, 1, $this->member->id);
        $this->ownerTask = $this->makeTask('Tarea de Ana', TaskStatus::Todo, 2, $this->owner->id);
        $this->unassigned = $this->makeTask('Sin responsable', TaskStatus::Todo, 3, null);
        $this->ownInProgress = $this->makeTask('Luis en proceso', TaskStatus::InProgress, 0, $this->member->id);
        $this->ownInReview = $this->makeTask('Luis en revisión', TaskStatus::InReview, 0, $this->member->id);
        $this->ownApproved = $this->makeTask('Luis aprobada', TaskStatus::Approved, 0, $this->member->id, [
            'approved_at' => now()->subHour(),
        ]);
    }

    public function test_member_sees_the_full_board_including_tasks_of_the_owner_and_unassigned_ones(): void
    {
        $response = $this->switchTo($this->member)
            ->getJson($this->tasksUrl())
            ->assertOk()
            ->assertJsonCount(7, 'data');

        $byTitle = collect($response->json('data'))->keyBy('title');

        $this->assertSame($this->member->id, $byTitle['Luis por hacer A']['assignee']['id']);
        $this->assertSame($this->owner->id, $byTitle['Tarea de Ana']['assignee']['id']);
        $this->assertNull($byTitle['Sin responsable']['assignee']);
        $this->assertSame('in_review', $byTitle['Luis en revisión']['status']);
        $this->assertSame('approved', $byTitle['Luis aprobada']['status']);
        $this->assertNotNull($byTitle['Luis aprobada']['approved_at']);

        // Responsables solo con id y nombre; ningún correo en la respuesta.
        $this->assertSame(['id', 'name'], array_keys($byTitle['Tarea de Ana']['assignee']));
        $this->assertStringNotContainsString('@ejemplo.com', json_encode($response->json(), JSON_UNESCAPED_UNICODE));

        $this->getJson("/api/projects/{$this->project->id}")
            ->assertOk()
            ->assertJsonPath('data.role', 'member');
    }

    public function test_member_can_move_their_own_tasks_between_todo_in_progress_and_in_review(): void
    {
        $this->switchTo($this->member);

        // Por hacer → En proceso sin posición: se añade al final del carril destino.
        $response = $this->patchJson($this->moveUrl($this->ownTodoA), ['status' => 'in_progress'])
            ->assertOk();

        $byTitle = collect($response->json('data'))->keyBy('title');
        $this->assertSame('in_progress', $byTitle['Luis por hacer A']['status']);
        $this->assertSame(1, $byTitle['Luis por hacer A']['position']);
        $this->assertSame(0, $byTitle['Luis en proceso']['position']);

        $this->assertDatabaseHas('tasks', [
            'id' => $this->ownTodoA->id,
            'status' => 'in_progress',
            'position' => 1,
            'approved_at' => null,
        ]);
        // El carril de origen cierra el hueco.
        $this->assertDatabaseHas('tasks', ['id' => $this->ownTodoB->id, 'position' => 0]);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownerTask->id, 'position' => 1]);
        $this->assertDatabaseHas('tasks', ['id' => $this->unassigned->id, 'position' => 2]);

        // En proceso → En revisión con posición explícita: se coloca al principio.
        $response = $this->patchJson($this->moveUrl($this->ownTodoA), [
            'status' => 'in_review',
            'position' => 0,
        ])->assertOk();

        $byTitle = collect($response->json('data'))->keyBy('title');
        $this->assertSame(0, $byTitle['Luis por hacer A']['position']);
        $this->assertSame(1, $byTitle['Luis en revisión']['position']);

        // En revisión → En proceso: el miembro puede retomar su tarea sin comentario.
        $response = $this->patchJson($this->moveUrl($this->ownTodoA), ['status' => 'in_progress'])
            ->assertOk();

        $byTitle = collect($response->json('data'))->keyBy('title');
        $this->assertSame('in_progress', $byTitle['Luis por hacer A']['status']);
        $this->assertSame(1, $byTitle['Luis por hacer A']['position']);
        $this->assertSame('in_review', $byTitle['Luis en revisión']['status']);
        $this->assertSame(0, $byTitle['Luis en revisión']['position']);

        // En revisión → Por hacer sin posición: al final del carril.
        $response = $this->patchJson($this->moveUrl($this->ownInReview), ['status' => 'todo'])
            ->assertOk();

        $byTitle = collect($response->json('data'))->keyBy('title');
        $this->assertSame('todo', $byTitle['Luis en revisión']['status']);
        $this->assertSame(3, $byTitle['Luis en revisión']['position']);
        $this->assertSame([0, 1, 2, 3], [
            $byTitle['Luis por hacer B']['position'],
            $byTitle['Tarea de Ana']['position'],
            $byTitle['Sin responsable']['position'],
            $byTitle['Luis en revisión']['position'],
        ]);

        // Ningún movimiento del miembro crea comentarios ni aprueba tareas.
        $this->assertDatabaseCount('task_comments', 0);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownTodoA->id, 'approved_at' => null]);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownInReview->id, 'approved_at' => null]);
    }

    public function test_member_can_reorder_their_own_tasks_within_a_lane(): void
    {
        $this->switchTo($this->member);

        $response = $this->patchJson($this->moveUrl($this->ownTodoB), [
            'status' => 'todo',
            'position' => 0,
        ])->assertOk();

        $todo = collect($response->json('data'))
            ->where('status', 'todo')
            ->values();

        $this->assertSame(
            ['Luis por hacer B', 'Luis por hacer A', 'Tarea de Ana', 'Sin responsable'],
            $todo->pluck('title')->all(),
        );
        $this->assertSame([0, 1, 2, 3], $todo->pluck('position')->all());

        $this->assertDatabaseHas('tasks', ['id' => $this->ownTodoB->id, 'status' => 'todo', 'position' => 0]);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownTodoA->id, 'status' => 'todo', 'position' => 1]);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownerTask->id, 'status' => 'todo', 'position' => 2]);
        $this->assertDatabaseHas('tasks', ['id' => $this->unassigned->id, 'status' => 'todo', 'position' => 3]);

        // Un movimiento fuera de rango se ajusta al final del carril.
        $response = $this->patchJson($this->moveUrl($this->ownTodoB), [
            'status' => 'in_progress',
            'position' => 99,
        ])->assertOk();

        $inProgress = collect($response->json('data'))
            ->where('status', 'in_progress')
            ->values();

        $this->assertSame(['Luis en proceso', 'Luis por hacer B'], $inProgress->pluck('title')->all());
        $this->assertSame([0, 1], $inProgress->pluck('position')->all());
    }

    public function test_member_cannot_move_tasks_assigned_to_others_or_unassigned_tasks(): void
    {
        $this->switchTo($this->member);

        $this->patchJson($this->moveUrl($this->ownerTask), ['status' => 'in_progress'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($this->moveUrl($this->unassigned), ['status' => 'in_progress'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($this->moveUrl($this->ownerTask), [
            'status' => 'approved',
            'position' => 0,
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $this->ownerTask->id, 'status' => 'todo', 'position' => 2]);
        $this->assertDatabaseHas('tasks', ['id' => $this->unassigned->id, 'status' => 'todo', 'position' => 3]);
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_member_cannot_approve_tasks_nor_move_an_already_approved_task(): void
    {
        $this->switchTo($this->member);

        $this->patchJson($this->moveUrl($this->ownTodoA), ['status' => 'approved'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'])
            ->assertJsonPath('errors.status.0', 'Solo el dueño puede aprobar una tarea.');

        $this->patchJson($this->moveUrl($this->ownInReview), ['status' => 'approved'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Solo el dueño puede aprobar una tarea.');

        $approvedAt = $this->ownApproved->fresh()->approved_at->toIso8601String();

        $this->patchJson($this->moveUrl($this->ownApproved), ['status' => 'in_progress'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'])
            ->assertJsonPath('errors.status.0', 'Una tarea aprobada ya no se puede mover.');

        $this->patchJson($this->moveUrl($this->ownApproved), ['status' => 'in_review'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Una tarea aprobada ya no se puede mover.');

        $this->patchJson($this->moveUrl($this->ownApproved), [
            'status' => 'approved',
            'position' => 0,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Una tarea aprobada ya no se puede mover.');

        $this->assertDatabaseHas('tasks', ['id' => $this->ownTodoA->id, 'status' => 'todo', 'approved_at' => null]);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownInReview->id, 'status' => 'in_review', 'approved_at' => null]);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownApproved->id, 'status' => 'approved']);

        $fresh = $this->ownApproved->fresh();
        $this->assertSame($approvedAt, $fresh->approved_at->toIso8601String());
        $this->assertSame(0, $fresh->position);
    }

    public function test_member_cannot_use_the_edit_endpoint_or_delete_even_their_own_tasks(): void
    {
        $this->switchTo($this->member);

        $this->patchJson($this->taskUrl($this->ownTodoA), ['title' => 'Título cambiado'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($this->taskUrl($this->ownTodoA), ['status' => 'in_progress'])
            ->assertForbidden();

        $this->patchJson($this->taskUrl($this->ownTodoA), ['assignee_id' => $this->owner->id])
            ->assertForbidden();

        $this->putJson($this->taskUrl($this->ownTodoA), [
            'title' => 'Todo cambiado',
            'status' => 'approved',
            'assignee_id' => $this->owner->id,
        ])->assertForbidden();

        $this->deleteJson($this->taskUrl($this->ownTodoA))->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->ownTodoA->id,
            'title' => 'Luis por hacer A',
            'status' => 'todo',
            'position' => 0,
            'assignee_id' => $this->member->id,
        ]);
    }

    public function test_removed_member_cannot_move_tasks_even_if_a_task_still_points_to_them(): void
    {
        // Simula una asignación obsoleta: Luis ya no es miembro, pero la tarea aún lo referencia.
        $this->project->members()->detach($this->member->id);
        $this->ownTodoA->update(['assignee_id' => $this->member->id]);

        $this->switchTo($this->member);

        $this->patchJson($this->moveUrl($this->ownTodoA), ['status' => 'in_progress'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->getJson($this->tasksUrl())->assertForbidden();
        $this->getJson("/api/projects/{$this->project->id}")->assertForbidden();

        $this->assertDatabaseHas('tasks', ['id' => $this->ownTodoA->id, 'status' => 'todo']);
    }

    public function test_outsider_and_guest_cannot_move_or_edit_member_tasks(): void
    {
        $this->switchTo($this->outsider);

        $this->patchJson($this->moveUrl($this->ownTodoA), ['status' => 'in_progress'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($this->taskUrl($this->ownTodoA), ['status' => 'approved'])->assertForbidden();
        $this->deleteJson($this->taskUrl($this->ownTodoA))->assertForbidden();
        $this->getJson($this->tasksUrl())->assertForbidden();

        Auth::forgetGuards();

        $this->patchJson($this->moveUrl($this->ownTodoA), ['status' => 'in_progress'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No has iniciado sesión.');

        $this->patchJson($this->taskUrl($this->ownTodoA), ['status' => 'approved'])->assertUnauthorized();

        // Una tarea de otro proyecto no se puede tocar aunque el miembro sea dueño del proyecto de la URL.
        $memberProject = Project::factory()->for($this->member, 'owner')->create();
        $this->switchTo($this->member);

        $this->patchJson("/api/projects/{$memberProject->id}/tasks/{$this->ownTodoA->id}/move", [
            'status' => 'in_progress',
        ])
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');

        $this->assertDatabaseHas('tasks', ['id' => $this->ownTodoA->id, 'status' => 'todo', 'position' => 0]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeTask(
        string $title,
        TaskStatus $status,
        int $position,
        ?int $assigneeId,
        array $overrides = [],
    ): Task {
        return Task::factory()->for($this->project)->create(array_merge([
            'title' => $title,
            'status' => $status,
            'position' => $position,
            'assignee_id' => $assigneeId,
            'approved_at' => $status === TaskStatus::Approved ? now() : null,
        ], $overrides));
    }

    private function tasksUrl(): string
    {
        return "/api/projects/{$this->project->id}/tasks";
    }

    private function taskUrl(Task $task): string
    {
        return "/api/projects/{$this->project->id}/tasks/{$task->id}";
    }

    private function moveUrl(Task $task): string
    {
        return "/api/projects/{$this->project->id}/tasks/{$task->id}/move";
    }

    private function switchTo(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web');
    }
}
