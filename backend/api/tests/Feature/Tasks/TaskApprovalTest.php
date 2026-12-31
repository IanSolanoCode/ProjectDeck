<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TaskApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $outsider;

    private Project $project;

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
    }

    public function test_owner_approves_a_member_task_from_in_review_via_move_and_it_appends_to_approved(): void
    {
        $existingApproved = $this->makeTask('Ya aprobada', TaskStatus::Approved, 0, $this->member->id, [
            'approved_at' => now()->subDay(),
        ]);
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);

        $response = $this->switchTo($this->owner)
            ->patchJson($this->moveUrl($task), ['status' => 'approved'])
            ->assertOk();

        $byTitle = collect($response->json('data'))->keyBy('title');
        $this->assertSame('approved', $byTitle['En revisión']['status']);
        $this->assertSame(1, $byTitle['En revisión']['position']);
        $this->assertNotNull($byTitle['En revisión']['approved_at']);
        $this->assertSame([], $byTitle['En revisión']['comments']);
        $this->assertSame(0, $byTitle['Ya aprobada']['position']);

        $fresh = $task->fresh();
        $this->assertSame(TaskStatus::Approved, $fresh->status);
        $this->assertNotNull($fresh->approved_at);
        $this->assertSame(1, $fresh->position);
        $this->assertSame(0, $existingApproved->fresh()->position);
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_owner_can_approve_a_member_task_from_the_edit_form(): void
    {
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);

        $response = $this->switchTo($this->owner)
            ->patchJson($this->taskUrl($task), [
                'status' => 'approved',
                // Un comentario en una aprobación no se guarda.
                'comment' => 'Comentario que debe ignorarse',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.comments', []);

        $this->assertNotNull($response->json('data.approved_at'));
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'approved',
            'assignee_id' => $this->member->id,
        ]);
        $this->assertNotNull($task->fresh()->approved_at);
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_owner_can_approve_a_member_task_directly_from_todo_or_in_progress_and_reopen_it(): void
    {
        $todoTask = $this->makeTask('Por hacer', TaskStatus::Todo, 0, $this->member->id);
        $inProgressTask = $this->makeTask('En proceso', TaskStatus::InProgress, 0, $this->member->id);

        $this->switchTo($this->owner);

        $response = $this->patchJson($this->moveUrl($todoTask), ['status' => 'approved'])
            ->assertOk();
        $this->assertSame('approved', $this->movedTask($response, $todoTask)['status']);

        $this->assertNotNull($todoTask->fresh()->approved_at);

        $this->patchJson($this->taskUrl($inProgressTask), ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($inProgressTask->fresh()->approved_at);

        // Reabrir una tarea aprobada de un miembro no requiere comentario y limpia approved_at.
        $response = $this->patchJson($this->moveUrl($todoTask), ['status' => 'in_progress'])
            ->assertOk();
        $moved = $this->movedTask($response, $todoTask);
        $this->assertSame('in_progress', $moved['status']);
        $this->assertNull($moved['approved_at']);

        $this->assertDatabaseHas('tasks', ['id' => $todoTask->id, 'status' => 'in_progress', 'approved_at' => null]);
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_owner_cannot_return_a_member_task_from_in_review_to_todo(): void
    {
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);

        $this->switchTo($this->owner);

        $this->patchJson($this->moveUrl($task), ['status' => 'todo', 'position' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'])
            ->assertJsonPath('errors.status.0', 'Una tarea en revisión solo se puede aprobar o devolver a En proceso.');

        $this->patchJson($this->taskUrl($task), ['status' => 'todo'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Una tarea en revisión solo se puede aprobar o devolver a En proceso.');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_review',
            'position' => 0,
            'approved_at' => null,
        ]);
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_returning_a_member_task_to_in_progress_requires_a_comment(): void
    {
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);
        $otherTask = $this->makeTask('En proceso', TaskStatus::InProgress, 0, $this->member->id);

        $this->switchTo($this->owner);

        $this->patchJson($this->moveUrl($task), ['status' => 'in_progress'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['comment'])
            ->assertJsonPath('errors.comment.0', 'El comentario es obligatorio para devolver la tarea a En proceso.');

        $this->patchJson($this->moveUrl($task), ['status' => 'in_progress', 'comment' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('errors.comment.0', 'El comentario es obligatorio para devolver la tarea a En proceso.');

        $this->patchJson($this->moveUrl($task), ['status' => 'in_progress', 'comment' => "   \n\t  "])
            ->assertUnprocessable()
            ->assertJsonPath('errors.comment.0', 'El comentario es obligatorio para devolver la tarea a En proceso.');

        $this->patchJson($this->moveUrl($task), [
            'status' => 'in_progress',
            'comment' => str_repeat('a', 1001),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.comment.0', 'El comentario no puede tener más de 1000 caracteres.');

        $this->patchJson($this->moveUrl($task), ['status' => 'in_progress', 'comment' => ['no es texto']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.comment.0', 'El comentario debe ser texto.');

        // El formulario de edición aplica la misma regla.
        $this->patchJson($this->taskUrl($task), ['status' => 'in_progress'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.comment.0', 'El comentario es obligatorio para devolver la tarea a En proceso.');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_review',
            'position' => 0,
            'assignee_id' => $this->member->id,
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $otherTask->id,
            'status' => 'in_progress',
            'position' => 0,
        ]);
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_owner_returns_a_member_task_with_a_comment_that_the_member_can_see(): void
    {
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);

        $response = $this->switchTo($this->owner)
            ->patchJson($this->moveUrl($task), [
                'status' => 'in_progress',
                'comment' => '  Faltan las pruebas del login.  ',
            ])
            ->assertOk();

        $byTitle = collect($response->json('data'))->keyBy('title');
        $returned = $byTitle['En revisión'];

        $this->assertSame('in_progress', $returned['status']);
        $this->assertSame(0, $returned['position']);
        $this->assertNull($returned['approved_at']);
        $this->assertCount(1, $returned['comments']);

        $comment = $returned['comments'][0];
        $this->assertSame(['id', 'body', 'author', 'created_at'], array_keys($comment));
        $this->assertSame('Faltan las pruebas del login.', $comment['body']);
        $this->assertSame(['id', 'name'], array_keys($comment['author']));
        $this->assertSame($this->owner->id, $comment['author']['id']);
        $this->assertSame('Ana Pérez', $comment['author']['name']);
        $this->assertNotNull($comment['created_at']);
        $this->assertStringNotContainsString('@ejemplo.com', json_encode($response->json(), JSON_UNESCAPED_UNICODE));

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_progress',
            'assignee_id' => $this->member->id,
            'approved_at' => null,
        ]);
        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'user_id' => $this->owner->id,
            'body' => 'Faltan las pruebas del login.',
        ]);

        // El miembro ve el comentario en el tablero y en el detalle de la tarea.
        $memberBoard = $this->switchTo($this->member)
            ->getJson($this->tasksUrl())
            ->assertOk();

        $memberTask = collect($memberBoard->json('data'))->firstWhere('id', $task->id);
        $this->assertSame('Faltan las pruebas del login.', $memberTask['comments'][0]['body']);
        $this->assertSame(['id', 'name'], array_keys($memberTask['comments'][0]['author']));
        $this->assertStringNotContainsString('@ejemplo.com', json_encode($memberBoard->json(), JSON_UNESCAPED_UNICODE));

        $this->getJson($this->taskUrl($task))
            ->assertOk()
            ->assertJsonPath('data.comments.0.body', 'Faltan las pruebas del login.')
            ->assertJsonPath('data.comments.0.author.name', 'Ana Pérez');

        // El miembro vuelve a enviar la tarea a revisión; el comentario se conserva.
        $resubmitted = $this->patchJson($this->moveUrl($task), ['status' => 'in_review'])
            ->assertOk();
        $this->assertSame('in_review', $this->movedTask($resubmitted, $task)['status']);

        $this->assertDatabaseCount('task_comments', 1);

        // Una segunda devolución añade otro comentario y se muestran del más antiguo al más reciente.
        $this->switchTo($this->owner)
            ->patchJson($this->moveUrl($task), [
                'status' => 'in_progress',
                'comment' => 'Revisa también los estilos del botón.',
            ])
            ->assertOk();

        $this->switchTo($this->member)
            ->getJson($this->taskUrl($task))
            ->assertOk()
            ->assertJsonCount(2, 'data.comments')
            ->assertJsonPath('data.comments.0.body', 'Faltan las pruebas del login.')
            ->assertJsonPath('data.comments.1.body', 'Revisa también los estilos del botón.')
            ->assertJsonPath('data.comments.1.author.id', $this->owner->id);

        $this->assertDatabaseCount('task_comments', 2);
    }

    public function test_owner_can_return_a_member_task_with_a_comment_from_the_edit_form(): void
    {
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);

        $this->switchTo($this->owner);

        $this->patchJson($this->taskUrl($task), [
            'status' => 'in_progress',
            'comment' => "  \n ",
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.comment.0', 'El comentario es obligatorio para devolver la tarea a En proceso.');

        $this->patchJson($this->taskUrl($task), [
            'status' => 'in_progress',
            'comment' => '  Corrige el copy del tablero.  ',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.approved_at', null)
            ->assertJsonPath('data.comments.0.body', 'Corrige el copy del tablero.')
            ->assertJsonPath('data.comments.0.author.name', 'Ana Pérez');

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'in_progress']);
        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'user_id' => $this->owner->id,
            'body' => 'Corrige el copy del tablero.',
        ]);
        $this->assertDatabaseCount('task_comments', 1);
    }

    public function test_comment_is_ignored_and_not_stored_on_other_transitions(): void
    {
        $memberTodo = $this->makeTask('Miembro por hacer', TaskStatus::Todo, 0, $this->member->id);
        $memberInProgress = $this->makeTask('Miembro en proceso', TaskStatus::InProgress, 0, $this->member->id);
        $memberInReview = $this->makeTask('Miembro en revisión', TaskStatus::InReview, 0, $this->member->id);
        $ownerTask = $this->makeTask('Tarea de Ana', TaskStatus::Todo, 1, $this->owner->id);
        $unassignedTask = $this->makeTask('Sin responsable', TaskStatus::Todo, 2, null);

        $this->switchTo($this->owner);

        // Dueño mueve tarea de miembro fuera de “En revisión” con comentario: se ignora.
        $response = $this->patchJson($this->moveUrl($memberTodo), [
            'status' => 'in_progress',
            'comment' => 'Ignorado 1',
        ])->assertOk();
        $moved = $this->movedTask($response, $memberTodo);
        $this->assertSame('in_progress', $moved['status']);
        $this->assertSame([], $moved['comments']);

        $response = $this->patchJson($this->moveUrl($memberInProgress), [
            'status' => 'todo',
            'comment' => 'Ignorado 2',
        ])->assertOk();
        $moved = $this->movedTask($response, $memberInProgress);
        $this->assertSame('todo', $moved['status']);
        $this->assertSame([], $moved['comments']);

        // Reordenar dentro de “En revisión” no es una devolución.
        $response = $this->patchJson($this->moveUrl($memberInReview), [
            'status' => 'in_review',
            'position' => 0,
            'comment' => 'Ignorado 3',
        ])->assertOk();
        $moved = $this->movedTask($response, $memberInReview);
        $this->assertSame('in_review', $moved['status']);
        $this->assertSame([], $moved['comments']);

        // Tarea del dueño: “En revisión” se guarda como Aprobada, sin comentario.
        $response = $this->patchJson($this->moveUrl($ownerTask), [
            'status' => 'in_review',
            'comment' => 'Ignorado 4',
        ])->assertOk();
        $moved = $this->movedTask($response, $ownerTask);
        $this->assertSame('approved', $moved['status']);
        $this->assertSame([], $moved['comments']);

        // Tarea sin responsable: “En revisión” se queda en revisión, sin comentario.
        $response = $this->patchJson($this->moveUrl($unassignedTask), [
            'status' => 'in_review',
            'comment' => 'Ignorado 5',
        ])->assertOk();
        $moved = $this->movedTask($response, $unassignedTask);
        $this->assertSame('in_review', $moved['status']);
        $this->assertSame([], $moved['comments']);

        // El miembro mueve su propia tarea y manda un comentario: también se ignora.
        $response = $this->switchTo($this->member)
            ->patchJson($this->moveUrl($memberTodo), [
                'status' => 'in_review',
                'comment' => 'Ignorado 6',
            ])->assertOk();
        $moved = $this->movedTask($response, $memberTodo);
        $this->assertSame('in_review', $moved['status']);
        $this->assertSame([], $moved['comments']);

        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_owner_can_reopen_an_approved_member_task_and_then_the_member_can_move_it(): void
    {
        $task = $this->makeTask('Aprobada', TaskStatus::Approved, 0, $this->member->id, [
            'approved_at' => now()->subDay(),
        ]);
        $otherTask = $this->makeTask('Aprobada 2', TaskStatus::Approved, 1, $this->member->id, [
            'approved_at' => now()->subDay(),
        ]);

        $this->switchTo($this->owner);

        $response = $this->patchJson($this->moveUrl($task), ['status' => 'in_progress'])
            ->assertOk();
        $moved = $this->movedTask($response, $task);
        $this->assertSame('in_progress', $moved['status']);
        $this->assertNull($moved['approved_at']);

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'approved_at' => null]);
        $this->assertDatabaseHas('tasks', ['id' => $otherTask->id, 'status' => 'approved', 'position' => 0]);

        // Tras reabrirla, el miembro vuelve a poder mover su tarea.
        $response = $this->switchTo($this->member)
            ->patchJson($this->moveUrl($task), ['status' => 'in_review'])
            ->assertOk();
        $moved = $this->movedTask($response, $task);
        $this->assertSame('in_review', $moved['status']);
        $this->assertNull($moved['approved_at']);

        // El dueño también puede reabrir directamente hacia “Por hacer”.
        $response = $this->switchTo($this->owner)
            ->patchJson($this->moveUrl($otherTask), ['status' => 'todo'])
            ->assertOk();
        $moved = $this->movedTask($response, $otherTask);
        $this->assertSame('todo', $moved['status']);
        $this->assertNull($moved['approved_at']);

        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_edit_form_requires_comment_for_a_return_only_when_the_task_stays_assigned_to_a_member(): void
    {
        $reassigned = $this->makeTask('Se reasigna a Ana', TaskStatus::InReview, 0, $this->member->id);
        $stillMember = $this->makeTask('Sigue con Luis', TaskStatus::InReview, 0, $this->member->id);

        $this->switchTo($this->owner);

        // Al reasignarla al dueño deja de ser una devolución a un miembro: no pide comentario.
        $this->patchJson($this->taskUrl($reassigned), [
            'status' => 'in_progress',
            'assignee_id' => $this->owner->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.assignee.id', $this->owner->id)
            ->assertJsonPath('data.comments', []);

        // Si sigue asignada al miembro, el comentario es obligatorio.
        $this->patchJson($this->taskUrl($stillMember), [
            'status' => 'in_progress',
            'assignee_id' => $this->member->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.comment.0', 'El comentario es obligatorio para devolver la tarea a En proceso.');

        $this->assertDatabaseHas('tasks', [
            'id' => $stillMember->id,
            'status' => 'in_review',
            'assignee_id' => $this->member->id,
        ]);
        $this->assertDatabaseCount('task_comments', 0);
    }

    public function test_removing_a_member_keeps_return_comments_and_unassigns_the_task(): void
    {
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);

        $this->switchTo($this->owner)
            ->patchJson($this->moveUrl($task), [
                'status' => 'in_progress',
                'comment' => 'Revisa los márgenes en móvil.',
            ])
            ->assertOk();

        $this->deleteJson("/api/projects/{$this->project->id}/members/{$this->member->id}")
            ->assertNoContent();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'assignee_id' => null,
            'status' => 'in_progress',
        ]);
        $this->assertDatabaseCount('task_comments', 1);
        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'user_id' => $this->owner->id,
            'body' => 'Revisa los márgenes en móvil.',
        ]);

        // El dueño sigue viendo el comentario en una tarea ya sin responsable.
        $this->getJson($this->taskUrl($task))
            ->assertOk()
            ->assertJsonPath('data.assignee', null)
            ->assertJsonPath('data.comments.0.body', 'Revisa los márgenes en móvil.')
            ->assertJsonPath('data.comments.0.author.name', 'Ana Pérez');

        // Y puede mover la tarea sin responsable como antes (En revisión se queda en revisión).
        $response = $this->patchJson($this->moveUrl($task), ['status' => 'in_review'])
            ->assertOk();
        $moved = $this->movedTask($response, $task);
        $this->assertSame('in_review', $moved['status']);
        $this->assertNull($moved['assignee']);
        $this->assertSame('Revisa los márgenes en móvil.', $moved['comments'][0]['body']);

        // El miembro retirado ya no ve el proyecto ni sus tareas.
        $this->switchTo($this->member);
        $this->getJson("/api/projects/{$this->project->id}")->assertForbidden();
        $this->getJson($this->tasksUrl())->assertForbidden();
    }

    public function test_guest_and_outsider_cannot_approve_or_return_member_tasks(): void
    {
        $task = $this->makeTask('En revisión', TaskStatus::InReview, 0, $this->member->id);

        $this->switchTo($this->outsider);

        $this->patchJson($this->moveUrl($task), ['status' => 'approved', 'position' => 0])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($this->moveUrl($task), [
            'status' => 'in_progress',
            'comment' => 'Intento ajeno',
        ])->assertForbidden();

        $this->patchJson($this->taskUrl($task), [
            'status' => 'in_progress',
            'comment' => 'Intento ajeno',
        ])->assertForbidden();

        $this->deleteJson($this->taskUrl($task))->assertForbidden();

        Auth::forgetGuards();

        $this->patchJson($this->moveUrl($task), ['status' => 'approved'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No has iniciado sesión.');

        $this->patchJson($this->taskUrl($task), ['status' => 'in_progress', 'comment' => 'Sin sesión'])
            ->assertUnauthorized();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_review',
            'position' => 0,
            'assignee_id' => $this->member->id,
            'approved_at' => null,
        ]);
        $this->assertDatabaseCount('task_comments', 0);
    }

    /**
     * Extrae del tablero devuelto por /move la tarea indicada.
     *
     * @return array<string, mixed>
     */
    private function movedTask(TestResponse $response, Task $task): array
    {
        $found = collect($response->json('data'))->firstWhere('id', $task->id);
        $this->assertIsArray($found);

        return $found;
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
