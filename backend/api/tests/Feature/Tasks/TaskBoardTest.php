<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskBoardTest extends TestCase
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
        $this->project = Project::factory()->for($this->owner, 'owner')->create();
    }

    public function test_index_returns_tasks_ordered_by_position_with_the_position_field(): void
    {
        $this->makeTask('Tercera', TaskStatus::Todo, 2);
        $this->makeTask('Primera', TaskStatus::Todo, 0);
        $this->makeTask('Segunda', TaskStatus::Todo, 1);

        $response = $this->actingAs($this->owner, 'web')
            ->getJson($this->tasksUrl())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [[
                    'id', 'project_id', 'title', 'description', 'priority', 'due_date',
                    'status', 'position', 'assignee', 'approved_at', 'created_at', 'updated_at',
                ]],
            ]);

        $this->assertSame(['Primera', 'Segunda', 'Tercera'], array_column($response->json('data'), 'title'));
        $this->assertSame([0, 1, 2], array_column($response->json('data'), 'position'));
    }

    public function test_creating_tasks_appends_them_to_the_end_of_their_column(): void
    {
        $this->actingAs($this->owner, 'web');

        $this->postJson($this->tasksUrl(), ['title' => 'A'])->assertCreated()->assertJsonPath('data.position', 0);
        $this->postJson($this->tasksUrl(), ['title' => 'B'])->assertCreated()->assertJsonPath('data.position', 1);
        $this->postJson($this->tasksUrl(), ['title' => 'C', 'status' => 'in_progress'])
            ->assertCreated()
            ->assertJsonPath('data.position', 0)
            ->assertJsonPath('data.status', 'in_progress');

        // Una tarea del dueño que nace "En revisión" se guarda como Aprobada, al final de su carril.
        $this->postJson($this->tasksUrl(), ['title' => 'D', 'status' => 'in_review'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.position', 0);

        $this->assertSame([
            'todo' => ['A', 'B'],
            'in_progress' => ['C'],
            'in_review' => [],
            'approved' => ['D'],
        ], $this->apiColumns());
    }

    public function test_selector_status_change_moves_the_task_to_the_end_of_the_target_column(): void
    {
        $this->makeTask('A', TaskStatus::Todo, 0);
        $this->makeTask('B', TaskStatus::Todo, 1);
        $this->makeTask('C', TaskStatus::InProgress, 0);

        $this->actingAs($this->owner, 'web')
            ->patchJson($this->taskUrl($this->taskByTitle('A')), ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.position', 1);

        $this->assertSame([
            'todo' => ['B'],
            'in_progress' => ['C', 'A'],
            'in_review' => [],
            'approved' => [],
        ], $this->apiColumns());

        // "En revisión" en una tarea del dueño se guarda como Aprobada, al final de Aprobada.
        $this->makeTask('X', TaskStatus::Approved, 0, ['approved_at' => now()]);

        $this->patchJson($this->taskUrl($this->taskByTitle('B')), ['status' => 'in_review'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.position', 1);

        $this->assertSame([
            'todo' => [],
            'in_progress' => ['C', 'A'],
            'in_review' => [],
            'approved' => ['X', 'B'],
        ], $this->apiColumns());

        $this->assertNotNull($this->taskByTitle('B')->approved_at);
    }

    public function test_editing_fields_without_status_keeps_the_position(): void
    {
        $this->makeTask('A', TaskStatus::InProgress, 0);
        $b = $this->makeTask('B', TaskStatus::InProgress, 1);

        $this->actingAs($this->owner, 'web')
            ->patchJson($this->taskUrl($b), ['title' => 'B editada', 'priority' => 'high'])
            ->assertOk()
            ->assertJsonPath('data.position', 1);

        $this->assertSame(['A', 'B editada'], $this->apiColumns()['in_progress']);
    }

    public function test_move_reorders_within_the_same_column(): void
    {
        $this->makeTask('A', TaskStatus::Todo, 0);
        $this->makeTask('B', TaskStatus::Todo, 1);
        $c = $this->makeTask('C', TaskStatus::Todo, 2);

        $this->actingAs($this->owner, 'web');

        $response = $this->patchJson($this->moveUrl($c), ['status' => 'todo', 'position' => 0])
            ->assertOk();

        $this->assertSame(['C', 'A', 'B'], array_column($response->json('data'), 'title'));
        $this->assertSame([0, 1, 2], array_column($response->json('data'), 'position'));
        $this->assertSame(['C', 'A', 'B'], $this->apiColumns()['todo']);

        $this->assertDatabaseHas('tasks', ['id' => $this->taskByTitle('C')->id, 'position' => 0]);
        $this->assertDatabaseHas('tasks', ['id' => $this->taskByTitle('A')->id, 'position' => 1]);
        $this->assertDatabaseHas('tasks', ['id' => $this->taskByTitle('B')->id, 'position' => 2]);

        // Mover la primera al final del mismo carril.
        $a = $this->taskByTitle('A');
        $this->patchJson($this->moveUrl($a), ['status' => 'todo', 'position' => 2])->assertOk();
        $this->assertSame(['C', 'B', 'A'], $this->apiColumns()['todo']);
    }

    public function test_move_between_columns_inserts_at_requested_position_and_renumbers_both(): void
    {
        $this->makeTask('A', TaskStatus::Todo, 0);
        $this->makeTask('B', TaskStatus::Todo, 1);
        $this->makeTask('C', TaskStatus::Todo, 2);
        $this->makeTask('D', TaskStatus::InProgress, 0);
        $this->makeTask('E', TaskStatus::InProgress, 1);

        $a = $this->taskByTitle('A');

        $response = $this->actingAs($this->owner, 'web')
            ->patchJson($this->moveUrl($a), ['status' => 'in_progress', 'position' => 1])
            ->assertOk();

        // La respuesta agrupa por carril (todo, in_progress, in_review, approved) y ordena por posición.
        $this->assertSame([
            'todo' => ['B', 'C'],
            'in_progress' => ['D', 'A', 'E'],
            'in_review' => [],
            'approved' => [],
        ], $this->columnsFrom($response->json('data')));

        $this->assertDatabaseHas('tasks', ['id' => $a->id, 'status' => 'in_progress', 'position' => 1]);
        $this->assertDatabaseHas('tasks', ['title' => 'B', 'status' => 'todo', 'position' => 0]);
        $this->assertDatabaseHas('tasks', ['title' => 'C', 'status' => 'todo', 'position' => 1]);
        $this->assertDatabaseHas('tasks', ['title' => 'D', 'status' => 'in_progress', 'position' => 0]);
        $this->assertDatabaseHas('tasks', ['title' => 'E', 'status' => 'in_progress', 'position' => 2]);
    }

    public function test_move_to_an_empty_column_and_positions_beyond_the_end_are_clamped(): void
    {
        $this->makeTask('A', TaskStatus::Todo, 0);
        $this->makeTask('B', TaskStatus::Todo, 1);

        $this->actingAs($this->owner, 'web');

        // A un carril vacío con una posición enorme: se ajusta a 0.
        $response = $this->patchJson($this->moveUrl($this->taskByTitle('A')), ['status' => 'in_progress', 'position' => 99])
            ->assertOk();
        $this->assertSame(['A'], $this->columnsFrom($response->json('data'))['in_progress']);
        $this->assertDatabaseHas('tasks', ['title' => 'A', 'status' => 'in_progress', 'position' => 0]);

        // A un carril con una tarea, posición 99: se ajusta al final.
        $this->makeTask('C', TaskStatus::InProgress, 1);

        $response = $this->patchJson($this->moveUrl($this->taskByTitle('B')), ['status' => 'in_progress', 'position' => 99])
            ->assertOk();
        $this->assertSame(['A', 'C', 'B'], $this->columnsFrom($response->json('data'))['in_progress']);
        $this->assertDatabaseHas('tasks', ['title' => 'B', 'status' => 'in_progress', 'position' => 2]);
        $this->assertSame(['A', 'C', 'B'], $this->apiColumns()['in_progress']);
    }

    public function test_owner_task_moved_to_in_review_is_saved_as_approved_at_the_requested_position(): void
    {
        $this->makeTask('A', TaskStatus::Todo, 0);
        $this->makeTask('B', TaskStatus::Todo, 1);
        $this->makeTask('X', TaskStatus::Approved, 0, ['approved_at' => now()]);
        $this->makeTask('Y', TaskStatus::Approved, 1, ['approved_at' => now()]);

        $a = $this->taskByTitle('A');

        $response = $this->actingAs($this->owner, 'web')
            ->patchJson($this->moveUrl($a), ['status' => 'in_review', 'position' => 1])
            ->assertOk();

        $response->assertJsonPath('data.2.title', 'A')
            ->assertJsonPath('data.2.status', 'approved')
            ->assertJsonPath('data.2.position', 1);

        $this->assertSame([
            'todo' => ['B'],
            'in_progress' => [],
            'in_review' => [],
            'approved' => ['X', 'A', 'Y'],
        ], $this->columnsFrom($response->json('data')));

        $fresh = $a->fresh();
        $this->assertSame(TaskStatus::Approved, $fresh->status);
        $this->assertSame(1, $fresh->position);
        $this->assertNotNull($fresh->approved_at);
    }

    public function test_unassigned_task_moved_to_in_review_stays_in_review(): void
    {
        $task = $this->makeTask('Sin responsable', TaskStatus::Todo, 0, [
            'assignee_id' => null,
        ]);

        $this->actingAs($this->owner, 'web');

        $this->patchJson($this->moveUrl($task), ['status' => 'in_review', 'position' => 0])
            ->assertOk()
            ->assertJsonPath('data.0.status', 'in_review')
            ->assertJsonPath('data.0.assignee', null)
            ->assertJsonPath('data.0.approved_at', null);

        $fresh = $task->fresh();
        $this->assertSame(TaskStatus::InReview, $fresh->status);
        $this->assertNull($fresh->approved_at);
        $this->assertNull($fresh->assignee_id);

        // "Aprobada" sí se puede elegir directamente.
        $this->patchJson($this->moveUrl($task), ['status' => 'approved', 'position' => 0])
            ->assertOk()
            ->assertJsonPath('data.0.status', 'approved');

        $this->assertNotNull($task->fresh()->approved_at);
    }

    public function test_moving_out_of_approved_clears_approved_at_and_reordering_within_approved_keeps_it(): void
    {
        $approvedAt = now()->subDay()->startOfSecond();
        $this->makeTask('X', TaskStatus::Approved, 0, ['approved_at' => $approvedAt]);
        $y = $this->makeTask('Y', TaskStatus::Approved, 1, ['approved_at' => $approvedAt]);

        $this->actingAs($this->owner, 'web');

        // Reordenar dentro de Aprobada conserva approved_at.
        $this->patchJson($this->moveUrl($y), ['status' => 'approved', 'position' => 0])->assertOk();
        $this->assertSame(['Y', 'X'], $this->apiColumns()['approved']);
        $this->assertTrue($task = $y->fresh()->approved_at?->equalTo($approvedAt));

        // Salir de Aprobada limpia approved_at y coloca al final de En proceso.
        $x = $this->taskByTitle('X');
        $this->patchJson($this->moveUrl($x), ['status' => 'in_progress', 'position' => 0])->assertOk();

        $fresh = $x->fresh();
        $this->assertSame(TaskStatus::InProgress, $fresh->status);
        $this->assertNull($fresh->approved_at);
        $this->assertSame(0, $fresh->position);
        $this->assertSame(['X'], $this->apiColumns()['in_progress']);
    }

    public function test_deleting_a_task_renumbers_its_column_and_new_tasks_append_at_the_end(): void
    {
        $this->makeTask('A', TaskStatus::Todo, 0);
        $b = $this->makeTask('B', TaskStatus::Todo, 1);
        $this->makeTask('C', TaskStatus::Todo, 2);

        $this->actingAs($this->owner, 'web')
            ->deleteJson($this->taskUrl($b))
            ->assertNoContent();

        $this->assertDatabaseHas('tasks', ['title' => 'A', 'position' => 0]);
        $this->assertDatabaseHas('tasks', ['title' => 'C', 'position' => 1]);
        $this->assertDatabaseMissing('tasks', ['title' => 'B']);

        $this->postJson($this->tasksUrl(), ['title' => 'D'])
            ->assertCreated()
            ->assertJsonPath('data.position', 2);

        $this->assertSame(['A', 'C', 'D'], $this->apiColumns()['todo']);
    }

    public function test_move_validates_status_and_position_in_spanish(): void
    {
        $task = $this->makeTask('A', TaskStatus::InProgress, 0);

        $this->actingAs($this->owner, 'web');

        // La posición es opcional: sin ella, la tarea se añade al final del carril.
        $this->patchJson($this->moveUrl($task), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'])
            ->assertJsonMissingValidationErrors(['position'])
            ->assertJsonPath('errors.status.0', 'El estado es obligatorio.');

        $this->patchJson($this->moveUrl($task), ['status' => 'done', 'position' => 0])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'El estado debe ser por hacer, en proceso, en revisión o aprobada.');

        $this->patchJson($this->moveUrl($task), ['status' => 'todo', 'position' => -1])
            ->assertUnprocessable()
            ->assertJsonPath('errors.position.0', 'La posición no puede ser negativa.');

        $this->patchJson($this->moveUrl($task), ['status' => 'todo', 'position' => 1.5])
            ->assertUnprocessable()
            ->assertJsonPath('errors.position.0', 'La posición debe ser un número entero.');

        $this->patchJson($this->moveUrl($task), ['status' => 'todo', 'position' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.position.0', 'La posición debe ser un número entero.');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'in_progress',
            'position' => 0,
        ]);
    }

    public function test_move_ignores_assignee_id_sent_by_the_client(): void
    {
        $task = $this->makeTask('A', TaskStatus::Todo, 0);

        $this->actingAs($this->owner, 'web')
            ->patchJson($this->moveUrl($task), [
                'status' => 'in_progress',
                'position' => 0,
                'assignee_id' => $this->other->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.0.assignee.id', $this->owner->id);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'assignee_id' => $this->owner->id,
            'status' => 'in_progress',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeTask(string $title, TaskStatus $status, int $position, array $overrides = []): Task
    {
        return Task::factory()->for($this->project)->create(array_merge([
            'title' => $title,
            'status' => $status,
            'position' => $position,
            'assignee_id' => $this->owner->id,
            'approved_at' => $status === TaskStatus::Approved ? now() : null,
        ], $overrides));
    }

    private function taskByTitle(string $title): Task
    {
        return Task::query()
            ->where('project_id', $this->project->id)
            ->where('title', $title)
            ->firstOrFail();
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

    /**
     * @return array<string, array<int, string>>
     */
    private function apiColumns(): array
    {
        $tasks = $this->actingAs($this->owner, 'web')
            ->getJson($this->tasksUrl())
            ->assertOk()
            ->json('data');

        return $this->columnsFrom($tasks);
    }

    /**
     * @param  array<int, array<string, mixed>>  $tasks
     * @return array<string, array<int, string>>
     */
    private function columnsFrom(array $tasks): array
    {
        $columns = [];

        foreach (TaskStatus::cases() as $status) {
            $columnTasks = array_values(array_filter($tasks, fn ($task) => $task['status'] === $status->value));
            usort($columnTasks, fn ($a, $b) => [$a['position'], $a['id']] <=> [$b['position'], $b['id']]);
            $columns[$status->value] = array_column($columnTasks, 'title');
        }

        return $columns;
    }
}
