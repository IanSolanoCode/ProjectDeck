<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaskAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $outsider;

    private User $companionNotMember;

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
        $this->companionNotMember = User::factory()->create(['name' => 'Bruno Díaz', 'email' => 'bruno@ejemplo.com']);

        // Ana y Bruno son compañeros, pero Bruno no participa en este proyecto.
        $now = now();
        DB::table('companions')->insert([
            ['user_id' => $this->owner->id, 'companion_id' => $this->companionNotMember->id, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $this->companionNotMember->id, 'companion_id' => $this->owner->id, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $this->project = Project::factory()->for($this->owner, 'owner')->create(['name' => 'Proyecto de Ana']);
        $this->project->members()->attach($this->member->id);
    }

    public function test_creating_a_task_without_assignee_or_with_null_assigns_it_to_the_owner(): void
    {
        $this->switchTo($this->owner);

        $this->postJson($this->tasksUrl(), ['title' => 'Sin responsable explícito'])
            ->assertCreated()
            ->assertJsonPath('data.assignee.id', $this->owner->id)
            ->assertJsonPath('data.assignee.name', 'Ana Pérez')
            ->assertJsonMissingPath('data.assignee.email');

        $this->postJson($this->tasksUrl(), ['title' => 'Responsable null', 'assignee_id' => null])
            ->assertCreated()
            ->assertJsonPath('data.assignee.id', $this->owner->id);

        $this->assertDatabaseHas('tasks', ['title' => 'Sin responsable explícito', 'assignee_id' => $this->owner->id]);
        $this->assertDatabaseHas('tasks', ['title' => 'Responsable null', 'assignee_id' => $this->owner->id]);
    }

    public function test_owner_can_assign_a_new_task_to_themselves_or_a_current_member(): void
    {
        $this->switchTo($this->owner);

        $this->postJson($this->tasksUrl(), [
            'title' => 'Para Ana',
            'assignee_id' => $this->owner->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.assignee.id', $this->owner->id)
            ->assertJsonPath('data.assignee.name', 'Ana Pérez');

        $memberTask = $this->postJson($this->tasksUrl(), [
            'title' => 'Para Luis',
            'assignee_id' => $this->member->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.assignee.id', $this->member->id)
            ->assertJsonPath('data.assignee.name', 'Luis Gómez')
            ->assertJsonPath('data.status', 'todo');

        // Solo id y nombre del responsable, nunca su correo.
        $this->assertSame(['id', 'name'], array_keys($memberTask->json('data.assignee')));

        // Una tarea de un miembro que nace en revisión NO se aprueba sola.
        $this->postJson($this->tasksUrl(), [
            'title' => 'Para Luis en revisión',
            'assignee_id' => $this->member->id,
            'status' => 'in_review',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'in_review')
            ->assertJsonPath('data.assignee.id', $this->member->id)
            ->assertJsonPath('data.approved_at', null);

        $this->assertDatabaseHas('tasks', ['title' => 'Para Luis', 'assignee_id' => $this->member->id]);
    }

    public function test_creating_a_task_rejects_assignees_who_are_not_the_owner_or_current_members(): void
    {
        $this->switchTo($this->owner);

        $cases = [
            'Marta (ajena)' => $this->outsider->id,
            'Bruno (compañero, pero no miembro)' => $this->companionNotMember->id,
            'usuario inexistente' => 999999,
        ];

        foreach ($cases as $label => $assigneeId) {
            $this->postJson($this->tasksUrl(), [
                'title' => "Intento {$label}",
                'assignee_id' => $assigneeId,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['assignee_id'])
                ->assertJsonPath('errors.assignee_id.0', 'El responsable debe ser el dueño o un miembro del proyecto.');
        }

        $this->postJson($this->tasksUrl(), [
            'title' => 'Tipo inválido',
            'assignee_id' => 'abc',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'El responsable seleccionado no es válido.');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_owner_can_reassign_an_existing_task_between_owner_and_member(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'title' => 'Tarea reasignable',
            'assignee_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
        ]);

        $this->switchTo($this->owner);

        $this->patchJson($this->taskUrl($task), ['assignee_id' => $this->member->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $this->member->id)
            ->assertJsonPath('data.assignee.name', 'Luis Gómez');

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'assignee_id' => $this->member->id]);

        $this->patchJson($this->taskUrl($task), ['assignee_id' => $this->owner->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $this->owner->id);

        $this->putJson($this->taskUrl($task), [
            'title' => 'Tarea reasignada en formulario',
            'assignee_id' => $this->member->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Tarea reasignada en formulario')
            ->assertJsonPath('data.assignee.id', $this->member->id);

        // Un PATCH de otros campos sin assignee_id conserva el responsable actual.
        $this->patchJson($this->taskUrl($task), ['title' => 'Solo título'])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $this->member->id);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Solo título',
            'assignee_id' => $this->member->id,
        ]);
    }

    public function test_updating_a_task_validates_the_assignee(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'title' => 'Tarea estable',
            'assignee_id' => $this->member->id,
            'status' => TaskStatus::Todo,
        ]);

        $this->switchTo($this->owner);

        $this->patchJson($this->taskUrl($task), ['assignee_id' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'El responsable es obligatorio.');

        $this->patchJson($this->taskUrl($task), ['assignee_id' => $this->outsider->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'El responsable debe ser el dueño o un miembro del proyecto.');

        $this->patchJson($this->taskUrl($task), ['assignee_id' => $this->companionNotMember->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'El responsable debe ser el dueño o un miembro del proyecto.');

        $this->patchJson($this->taskUrl($task), ['assignee_id' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'El responsable seleccionado no es válido.');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Tarea estable',
            'assignee_id' => $this->member->id,
        ]);
    }

    public function test_member_cannot_create_edit_delete_or_reassign_tasks(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'title' => 'Tarea de Luis',
            'assignee_id' => $this->member->id,
            'status' => TaskStatus::Todo,
        ]);

        $this->switchTo($this->member);

        $this->postJson($this->tasksUrl(), [
            'title' => 'Tarea creada por miembro',
            'assignee_id' => $this->member->id,
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($this->taskUrl($task), ['title' => 'Título cambiado por miembro'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($this->taskUrl($task), ['assignee_id' => $this->owner->id])
            ->assertForbidden();

        $this->patchJson($this->taskUrl($task), ['status' => 'in_progress'])
            ->assertForbidden();

        $this->deleteJson($this->taskUrl($task))
            ->assertForbidden();

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'title' => 'Tarea de Luis',
            'assignee_id' => $this->member->id,
            'status' => 'todo',
        ]);
    }

    public function test_removed_member_can_no_longer_be_assigned_and_their_tasks_become_unassigned(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'title' => 'Tarea asignada a Luis',
            'assignee_id' => $this->member->id,
            'status' => TaskStatus::InProgress,
            'position' => 0,
        ]);

        $this->switchTo($this->owner);

        $this->deleteJson("/api/projects/{$this->project->id}/members/{$this->member->id}")
            ->assertNoContent();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'assignee_id' => null,
            'status' => 'in_progress',
            'position' => 0,
        ]);

        $this->postJson($this->tasksUrl(), [
            'title' => 'Para quien ya no es miembro',
            'assignee_id' => $this->member->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'El responsable debe ser el dueño o un miembro del proyecto.');

        $this->patchJson($this->taskUrl($task), ['assignee_id' => $this->member->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.assignee_id.0', 'El responsable debe ser el dueño o un miembro del proyecto.');

        // La tarea sin responsable sí se puede reasignar al dueño.
        $this->patchJson($this->taskUrl($task), ['assignee_id' => $this->owner->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $this->owner->id);

        $this->assertDatabaseCount('tasks', 1);
    }

    private function tasksUrl(): string
    {
        return "/api/projects/{$this->project->id}/tasks";
    }

    private function taskUrl(Task $task): string
    {
        return "/api/projects/{$this->project->id}/tasks/{$task->id}";
    }

    private function switchTo(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web');
    }
}
