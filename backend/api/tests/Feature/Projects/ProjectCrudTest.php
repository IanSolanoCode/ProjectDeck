<?php

namespace Tests\Feature\Projects;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        $this->owner = User::factory()->create(['name' => 'Ana Pérez']);
        $this->other = User::factory()->create(['name' => 'Luis Gómez']);
    }

    public function test_index_returns_only_the_projects_of_the_authenticated_user(): void
    {
        $own = Project::factory()->for($this->owner, 'owner')->create(['name' => 'Proyecto propio']);
        Project::factory()->for($this->other, 'owner')->create(['name' => 'Proyecto ajeno']);

        $this->actingAs($this->owner, 'web')
            ->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.name', 'Proyecto propio')
            ->assertJsonPath('data.0.tasks_count', 0)
            ->assertJsonPath('data.0.approved_tasks_count', 0)
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'name',
                    'description',
                    'tasks_count',
                    'approved_tasks_count',
                    'created_at',
                    'updated_at',
                ]],
            ]);
    }

    public function test_owner_can_create_a_project(): void
    {
        $response = $this->actingAs($this->owner, 'web')->postJson('/api/projects', [
            'name' => '  Rediseño web  ',
            'description' => '  Nueva web del estudio.  ',
            'owner_id' => $this->other->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Rediseño web')
            ->assertJsonPath('data.description', 'Nueva web del estudio.')
            ->assertJsonPath('data.tasks_count', 0)
            ->assertJsonPath('data.approved_tasks_count', 0);

        $this->assertDatabaseHas('projects', [
            'id' => $response->json('data.id'),
            'owner_id' => $this->owner->id,
            'name' => 'Rediseño web',
        ]);
        $this->assertDatabaseMissing('projects', ['owner_id' => $this->other->id]);
    }

    public function test_project_creation_validates_name_and_description(): void
    {
        $this->actingAs($this->owner, 'web')
            ->postJson('/api/projects', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'])
            ->assertJsonPath('errors.name.0', 'El nombre del proyecto es obligatorio.');

        $this->postJson('/api/projects', ['name' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'El nombre del proyecto no puede tener más de 255 caracteres.');

        $this->postJson('/api/projects', [
            'name' => 'Proyecto válido',
            'description' => str_repeat('b', 2001),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.description.0', 'La descripción no puede tener más de 2000 caracteres.');

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_owner_can_view_a_project_with_its_task_counts(): void
    {
        $project = Project::factory()->for($this->owner, 'owner')->create();

        Task::factory()->for($project)->create([
            'assignee_id' => $this->owner->id,
            'status' => TaskStatus::Todo,
        ]);
        Task::factory()->for($project)->approved()->create([
            'assignee_id' => $this->owner->id,
        ]);

        $this->actingAs($this->owner, 'web')
            ->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $project->id)
            ->assertJsonPath('data.tasks_count', 2)
            ->assertJsonPath('data.approved_tasks_count', 1);
    }

    public function test_owner_can_update_a_project(): void
    {
        $project = Project::factory()->for($this->owner, 'owner')->create([
            'name' => 'Nombre original',
            'description' => 'Descripción original',
        ]);

        $this->actingAs($this->owner, 'web')
            ->patchJson("/api/projects/{$project->id}", ['name' => '  Nuevo nombre  '])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nuevo nombre')
            ->assertJsonPath('data.description', 'Descripción original');

        $this->patchJson("/api/projects/{$project->id}", ['description' => null])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nuevo nombre')
            ->assertJsonPath('data.description', null);

        $this->putJson("/api/projects/{$project->id}", [
            'name' => 'Nombre final',
            'description' => 'Descripción final',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nombre final')
            ->assertJsonPath('data.description', 'Descripción final');

        $this->patchJson("/api/projects/{$project->id}", ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'El nombre del proyecto es obligatorio.');

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'name' => 'Nombre final',
            'description' => 'Descripción final',
        ]);
    }

    public function test_deleting_a_project_also_deletes_its_tasks(): void
    {
        $project = Project::factory()->for($this->owner, 'owner')->create();
        Task::factory()->count(2)->for($project)->create(['assignee_id' => $this->owner->id]);
        $untouched = Project::factory()->for($this->other, 'owner')->create();
        Task::factory()->for($untouched)->create(['assignee_id' => $this->other->id]);

        $this->actingAs($this->owner, 'web')
            ->deleteJson("/api/projects/{$project->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseMissing('tasks', ['project_id' => $project->id]);
        $this->assertDatabaseHas('projects', ['id' => $untouched->id]);
        $this->assertDatabaseCount('tasks', 1);
    }
}
