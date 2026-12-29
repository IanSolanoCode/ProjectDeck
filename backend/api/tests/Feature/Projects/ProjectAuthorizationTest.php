<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectAuthorizationTest extends TestCase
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
            'name' => 'Proyecto privado',
        ]);
    }

    public function test_guest_cannot_access_project_endpoints(): void
    {
        $this->getJson('/api/projects')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No has iniciado sesión.');

        $this->postJson('/api/projects', ['name' => 'Sin sesión'])->assertUnauthorized();
        $this->getJson("/api/projects/{$this->project->id}")->assertUnauthorized();
        $this->patchJson("/api/projects/{$this->project->id}", ['name' => 'Sin sesión'])->assertUnauthorized();
        $this->deleteJson("/api/projects/{$this->project->id}")->assertUnauthorized();

        $this->assertDatabaseHas('projects', ['id' => $this->project->id, 'name' => 'Proyecto privado']);
    }

    public function test_other_user_does_not_see_someone_elses_projects_in_the_index(): void
    {
        Project::factory()->for($this->owner, 'owner')->create();

        $this->actingAs($this->other, 'web')
            ->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_other_user_cannot_view_or_modify_someone_elses_project(): void
    {
        $task = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
            'title' => 'Tarea de Ana',
        ]);

        $this->actingAs($this->other, 'web');

        $this->getJson("/api/projects/{$this->project->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson("/api/projects/{$this->project->id}", ['name' => 'Proyecto hackeado'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->putJson("/api/projects/{$this->project->id}", [
            'name' => 'Proyecto hackeado',
            'description' => 'No debería guardarse',
        ])->assertForbidden();

        $this->deleteJson("/api/projects/{$this->project->id}")->assertForbidden();

        // Tampoco puede crear tareas dentro del proyecto ajeno.
        $this->postJson("/api/projects/{$this->project->id}/tasks", ['title' => 'Tarea intrusa'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->assertDatabaseHas('projects', [
            'id' => $this->project->id,
            'name' => 'Proyecto privado',
        ]);
        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'Tarea de Ana']);
    }

    public function test_other_user_can_manage_their_own_projects(): void
    {
        $this->actingAs($this->other, 'web')
            ->postJson('/api/projects', ['name' => 'Proyecto de Luis'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Proyecto de Luis');

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Proyecto de Luis');

        $this->assertDatabaseCount('projects', 2);
    }
}
