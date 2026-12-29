<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        $this->owner = User::factory()->create(['name' => 'Ana Pérez']);
        $this->other = User::factory()->create(['name' => 'Luis Gómez']);
        $this->project = Project::factory()->for($this->owner, 'owner')->create([
            'name' => 'Proyecto de Ana',
        ]);
    }

    public function test_index_returns_only_the_tasks_of_the_project(): void
    {
        $first = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
            'title' => 'Primera tarea',
            'priority' => TaskPriority::High,
            'due_date' => '2026-12-30',
        ]);

        $otherProject = Project::factory()->for($this->owner, 'owner')->create();
        Task::factory()->for($otherProject)->create([
            'assignee_id' => $this->owner->id,
            'title' => 'De otro proyecto',
        ]);

        $unassigned = Task::factory()->for($this->project)->unassigned()->create([
            'title' => 'Sin responsable',
        ]);

        $response = $this->actingAs($this->owner, 'web')
            ->getJson("/api/projects/{$this->project->id}/tasks");

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.title', 'Primera tarea')
            ->assertJsonPath('data.0.project_id', $this->project->id)
            ->assertJsonPath('data.0.priority', 'high')
            ->assertJsonPath('data.0.due_date', '2026-12-30')
            ->assertJsonPath('data.0.status', 'todo')
            ->assertJsonPath('data.0.assignee.id', $this->owner->id)
            ->assertJsonPath('data.0.assignee.name', 'Ana Pérez')
            ->assertJsonPath('data.0.approved_at', null)
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'project_id',
                    'title',
                    'description',
                    'priority',
                    'due_date',
                    'status',
                    'position',
                    'assignee',
                    'approved_at',
                    'created_at',
                    'updated_at',
                ]],
            ])
            ->assertJsonPath('data.1.id', $unassigned->id)
            ->assertJsonPath('data.1.assignee', null);
    }

    public function test_owner_can_create_a_task_and_it_is_assigned_to_the_owner(): void
    {
        $response = $this->actingAs($this->owner, 'web')->postJson(
            "/api/projects/{$this->project->id}/tasks",
            [
                'title' => '  Preparar wireframes  ',
                'description' => '  Pantallas principales del tablero.  ',
                'priority' => 'high',
                'due_date' => '2026-12-30',
                'status' => 'in_progress',
                // Aunque el cliente lo envíe, el responsable debe ser el dueño.
                'assignee_id' => $this->other->id,
            ],
        );

        $response->assertCreated()
            ->assertJsonPath('data.project_id', $this->project->id)
            ->assertJsonPath('data.title', 'Preparar wireframes')
            ->assertJsonPath('data.description', 'Pantallas principales del tablero.')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.due_date', '2026-12-30')
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.assignee.id', $this->owner->id)
            ->assertJsonPath('data.assignee.name', 'Ana Pérez')
            ->assertJsonPath('data.approved_at', null);

        $this->assertDatabaseHas('tasks', [
            'id' => $response->json('data.id'),
            'project_id' => $this->project->id,
            'assignee_id' => $this->owner->id,
            'title' => 'Preparar wireframes',
            'priority' => 'high',
            'status' => 'in_progress',
        ]);
        $this->assertDatabaseMissing('tasks', ['assignee_id' => $this->other->id]);
    }

    public function test_task_creation_uses_defaults_when_optional_fields_are_omitted(): void
    {
        $this->actingAs($this->owner, 'web')
            ->postJson("/api/projects/{$this->project->id}/tasks", ['title' => 'Solo título'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Solo título')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.due_date', null)
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonPath('data.assignee.id', $this->owner->id)
            ->assertJsonPath('data.approved_at', null);
    }

    public function test_task_creation_validates_all_fields_in_spanish(): void
    {
        $url = "/api/projects/{$this->project->id}/tasks";

        $this->actingAs($this->owner, 'web');

        $this->postJson($url, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title'])
            ->assertJsonPath('errors.title.0', 'El título de la tarea es obligatorio.');

        $this->postJson($url, ['title' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.title.0', 'El título de la tarea no puede tener más de 255 caracteres.');

        $this->postJson($url, ['title' => 'Válida', 'description' => str_repeat('b', 5001)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.description.0', 'La descripción no puede tener más de 5000 caracteres.');

        $this->postJson($url, ['title' => 'Válida', 'priority' => 'urgent'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.priority.0', 'La prioridad debe ser baja, media o alta.');

        $this->postJson($url, ['title' => 'Válida', 'due_date' => '30-12-2026'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.due_date.0', 'La fecha límite debe tener el formato AAAA-MM-DD.');

        $this->postJson($url, ['title' => 'Válida', 'status' => 'done'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'El estado debe ser por hacer, en proceso, en revisión o aprobada.');

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_owner_can_view_a_task_of_their_project(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
            'title' => 'Tarea visible',
        ]);

        $this->actingAs($this->owner, 'web')
            ->getJson("/api/projects/{$this->project->id}/tasks/{$task->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $task->id)
            ->assertJsonPath('data.title', 'Tarea visible')
            ->assertJsonPath('data.assignee.id', $this->owner->id);
    }

    public function test_task_that_does_not_belong_to_the_project_returns_not_found(): void
    {
        $anotherProject = Project::factory()->for($this->owner, 'owner')->create();
        $task = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
        ]);

        $this->actingAs($this->owner, 'web');

        $this->getJson("/api/projects/{$anotherProject->id}/tasks/{$task->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');

        $this->patchJson("/api/projects/{$anotherProject->id}/tasks/{$task->id}", ['title' => 'No debe guardarse'])
            ->assertNotFound();

        $this->deleteJson("/api/projects/{$anotherProject->id}/tasks/{$task->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }

    public function test_owner_can_update_a_task_without_changing_its_assignee(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
            'title' => 'Título original',
            'description' => 'Descripción original',
            'priority' => TaskPriority::Low,
            'due_date' => '2026-12-30',
            'status' => TaskStatus::Todo,
        ]);

        $this->actingAs($this->owner, 'web');

        $this->patchJson("/api/projects/{$this->project->id}/tasks/{$task->id}", [
            'title' => '  Título actualizado  ',
            'description' => null,
            'priority' => 'high',
            'due_date' => null,
            // Intentar reasignar la tarea no debe tener efecto en esta fase.
            'assignee_id' => $this->other->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Título actualizado')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.due_date', null)
            ->assertJsonPath('data.assignee.id', $this->owner->id);

        $this->putJson("/api/projects/{$this->project->id}/tasks/{$task->id}", [
            'title' => 'Título final',
            'description' => 'Descripción final',
            'priority' => 'medium',
            'due_date' => '2027-01-15',
            'status' => 'in_progress',
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Título final')
            ->assertJsonPath('data.description', 'Descripción final')
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.due_date', '2027-01-15')
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.assignee.id', $this->owner->id);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'assignee_id' => $this->owner->id,
            'title' => 'Título final',
        ]);
    }

    public function test_owner_can_delete_a_task_without_deleting_the_project(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
        ]);

        $this->actingAs($this->owner, 'web')
            ->deleteJson("/api/projects/{$this->project->id}/tasks/{$task->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
        $this->assertDatabaseHas('projects', ['id' => $this->project->id]);
    }

    public function test_unassigned_task_is_supported_by_the_api(): void
    {
        $task = Task::factory()->for($this->project)->unassigned()->create([
            'title' => 'Tarea sin responsable',
            'status' => TaskStatus::Todo,
        ]);

        $this->actingAs($this->owner, 'web');

        $this->getJson("/api/projects/{$this->project->id}/tasks")
            ->assertOk()
            ->assertJsonPath('data.0.id', $task->id)
            ->assertJsonPath('data.0.assignee', null);

        $this->getJson("/api/projects/{$this->project->id}/tasks/{$task->id}")
            ->assertOk()
            ->assertJsonPath('data.assignee', null);

        $this->patchJson("/api/projects/{$this->project->id}/tasks/{$task->id}", [
            'status' => 'in_progress',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.assignee', null);

        $this->patchJson("/api/projects/{$this->project->id}/tasks/{$task->id}", [
            'title' => 'Tarea renombrada',
            'status' => 'approved',
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Tarea renombrada')
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.assignee', null);

        $this->assertNotNull($this->getJson("/api/projects/{$this->project->id}/tasks/{$task->id}")->json('data.approved_at'));
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'assignee_id' => null,
            'title' => 'Tarea renombrada',
            'status' => 'approved',
        ]);
    }

    public function test_deleting_the_assignee_sets_the_task_assignee_to_null_and_keeps_the_task(): void
    {
        // Simula una tarea de un proyecto de Ana asignada a otra persona (Luis).
        $task = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->other->id,
            'title' => 'Tarea de Luis en el proyecto de Ana',
            'status' => TaskStatus::InProgress,
        ]);

        $this->other->delete();

        // La tarea y el proyecto siguen existiendo; la tarea queda "Sin responsable".
        $this->assertDatabaseHas('projects', ['id' => $this->project->id, 'owner_id' => $this->owner->id]);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'project_id' => $this->project->id,
            'assignee_id' => null,
            'title' => 'Tarea de Luis en el proyecto de Ana',
            'status' => 'in_progress',
        ]);

        $this->actingAs($this->owner, 'web')
            ->getJson("/api/projects/{$this->project->id}/tasks/{$task->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $task->id)
            ->assertJsonPath('data.assignee', null)
            ->assertJsonPath('data.title', 'Tarea de Luis en el proyecto de Ana');
    }
}
