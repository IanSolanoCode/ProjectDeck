<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        $this->owner = User::factory()->create(['name' => 'Ana Pérez']);
        $this->project = Project::factory()->for($this->owner, 'owner')->create();
    }

    public function test_owner_can_move_an_owner_task_between_todo_and_in_progress(): void
    {
        $task = $this->makeTask();

        $this->actingAs($this->owner, 'web');

        $this->patchJson($this->taskUrl($task), ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.approved_at', null);

        $this->patchJson($this->taskUrl($task), ['status' => 'todo'])
            ->assertOk()
            ->assertJsonPath('data.status', 'todo')
            ->assertJsonPath('data.approved_at', null);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'todo',
            'approved_at' => null,
        ]);
    }

    public function test_owner_can_select_approved_directly(): void
    {
        $task = $this->makeTask();

        $response = $this->actingAs($this->owner, 'web')
            ->patchJson($this->taskUrl($task), ['status' => 'approved']);

        $response->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($response->json('data.approved_at'));

        $stored = $task->fresh();
        $this->assertSame(TaskStatus::Approved, $stored->status);
        $this->assertNotNull($stored->approved_at);
    }

    public function test_in_review_on_an_owner_task_is_stored_as_approved(): void
    {
        $task = $this->makeTask();

        $response = $this->actingAs($this->owner, 'web')
            ->patchJson($this->taskUrl($task), ['status' => 'in_review']);

        $response->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($response->json('data.approved_at'));

        $stored = $task->fresh();
        $this->assertSame(TaskStatus::Approved, $stored->status);
        $this->assertNotNull($stored->approved_at);
    }

    public function test_creating_an_owner_task_in_review_stores_it_as_approved(): void
    {
        $response = $this->actingAs($this->owner, 'web')
            ->postJson("/api/projects/{$this->project->id}/tasks", [
                'title' => 'Tarea terminada',
                'status' => 'in_review',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.assignee.id', $this->owner->id);

        $this->assertNotNull($response->json('data.approved_at'));
        $this->assertDatabaseHas('tasks', [
            'id' => $response->json('data.id'),
            'status' => 'approved',
        ]);
    }

    public function test_moving_a_task_out_of_approved_clears_approved_at(): void
    {
        $task = $this->makeTask([
            'status' => TaskStatus::Approved,
            'approved_at' => now()->subDay(),
        ]);

        $this->actingAs($this->owner, 'web');

        $this->patchJson($this->taskUrl($task), ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.approved_at', null);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_progress',
            'approved_at' => null,
        ]);

        // Volver a "En revisión" la aprueba de nuevo y marca approved_at.
        $response = $this->patchJson($this->taskUrl($task), ['status' => 'in_review'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($response->json('data.approved_at'));
    }

    public function test_status_can_be_changed_with_a_partial_patch_without_touching_other_fields(): void
    {
        $task = $this->makeTask([
            'title' => 'Título estable',
            'description' => 'Descripción estable',
            'priority' => TaskPriority::High,
            'due_date' => '2026-12-30',
        ]);

        $this->actingAs($this->owner, 'web')
            ->patchJson($this->taskUrl($task), ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Título estable')
            ->assertJsonPath('data.description', 'Descripción estable')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.due_date', '2026-12-30')
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.assignee.id', $this->owner->id);
    }

    public function test_unassigned_task_in_review_stays_in_review(): void
    {
        $task = Task::factory()->for($this->project)->unassigned()->create([
            'status' => TaskStatus::Todo,
        ]);

        $this->actingAs($this->owner, 'web');

        $this->patchJson($this->taskUrl($task), ['status' => 'in_review'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_review')
            ->assertJsonPath('data.assignee', null)
            ->assertJsonPath('data.approved_at', null);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_review',
            'approved_at' => null,
            'assignee_id' => null,
        ]);
    }

    public function test_status_must_be_one_of_the_allowed_values(): void
    {
        $task = $this->makeTask();

        $this->actingAs($this->owner, 'web')
            ->patchJson($this->taskUrl($task), ['status' => 'done'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'El estado debe ser por hacer, en proceso, en revisión o aprobada.');

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'todo']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeTask(array $attributes = []): Task
    {
        return Task::factory()->for($this->project)->create(array_merge([
            'assignee_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
            'approved_at' => null,
        ], $attributes));
    }

    private function taskUrl(Task $task): string
    {
        return "/api/projects/{$this->project->id}/tasks/{$task->id}";
    }
}
