<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    private Project $project;

    private Task $task;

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
        $this->task = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
            'title' => 'Tarea privada de Ana',
            'status' => TaskStatus::Todo,
        ]);
    }

    public function test_guest_cannot_access_task_endpoints(): void
    {
        $base = "/api/projects/{$this->project->id}/tasks";

        $this->getJson($base)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No has iniciado sesión.');
        $this->postJson($base, ['title' => 'Sin sesión'])->assertUnauthorized();
        $this->getJson("{$base}/{$this->task->id}")->assertUnauthorized();
        $this->patchJson("{$base}/{$this->task->id}", ['title' => 'Sin sesión'])->assertUnauthorized();
        $this->patchJson("{$base}/{$this->task->id}/move", ['status' => 'approved', 'position' => 0])->assertUnauthorized();
        $this->deleteJson("{$base}/{$this->task->id}")->assertUnauthorized();

        $this->assertDatabaseHas('tasks', ['id' => $this->task->id, 'title' => 'Tarea privada de Ana']);
    }

    public function test_other_user_cannot_list_or_create_tasks_in_someone_elses_project(): void
    {
        $base = "/api/projects/{$this->project->id}/tasks";

        $this->actingAs($this->other, 'web');

        $this->getJson($base)
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->postJson($base, ['title' => 'Tarea intrusa'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseMissing('tasks', ['title' => 'Tarea intrusa']);
    }

    public function test_other_user_cannot_view_update_or_delete_someone_elses_task(): void
    {
        $url = "/api/projects/{$this->project->id}/tasks/{$this->task->id}";

        $this->actingAs($this->other, 'web');

        $this->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($url, ['title' => 'Título hackeado'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->patchJson($url, ['status' => 'approved'])->assertForbidden();
        $this->putJson($url, ['title' => 'Título hackeado', 'status' => 'approved'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();

        $this->patchJson("{$url}/move", ['status' => 'approved', 'position' => 0])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');

        $this->assertDatabaseHas('tasks', [
            'id' => $this->task->id,
            'title' => 'Tarea privada de Ana',
            'status' => 'todo',
            'position' => 0,
            'assignee_id' => $this->owner->id,
        ]);
    }

    public function test_other_user_gets_not_found_when_mixing_their_project_with_a_foreign_task(): void
    {
        $otherProject = Project::factory()->for($this->other, 'owner')->create();
        $url = "/api/projects/{$otherProject->id}/tasks/{$this->task->id}";

        $this->actingAs($this->other, 'web');

        $this->getJson($url)->assertNotFound()->assertJsonPath('message', 'Recurso no encontrado.');
        $this->patchJson($url, ['status' => 'approved'])->assertNotFound();
        $this->patchJson("{$url}/move", ['status' => 'approved', 'position' => 0])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();

        $this->assertDatabaseHas('tasks', [
            'id' => $this->task->id,
            'title' => 'Tarea privada de Ana',
            'status' => 'todo',
            'position' => 0,
        ]);
    }
}
