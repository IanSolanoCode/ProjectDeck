<?php

namespace Tests\Feature\Teams;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeamAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private User $outsider;

    private Project $project;

    private Task $ownerTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        $this->owner = User::factory()->create(['name' => 'Ana Pérez']);
        $this->member = User::factory()->create(['name' => 'Luis Gómez']);
        $this->outsider = User::factory()->create(['name' => 'Marta Ruiz']);

        // Ana y Luis son compañeros; Luis es miembro del proyecto de Ana.
        $now = now();
        DB::table('companions')->insert([
            ['user_id' => $this->owner->id, 'companion_id' => $this->member->id, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $this->member->id, 'companion_id' => $this->owner->id, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $this->project = Project::factory()->for($this->owner, 'owner')->create(['name' => 'Proyecto de Ana']);
        $this->project->members()->attach($this->member->id);

        $this->ownerTask = Task::factory()->for($this->project)->create([
            'assignee_id' => $this->owner->id,
            'title' => 'Tarea de Ana',
            'position' => 0,
        ]);
    }

    public function test_guest_cannot_access_team_project_or_task_endpoints(): void
    {
        $base = "/api/projects/{$this->project->id}";

        $this->getJson('/api/projects')->assertUnauthorized()->assertJsonPath('message', 'No has iniciado sesión.');
        $this->getJson('/api/companions')->assertUnauthorized();
        $this->postJson('/api/companions', ['code' => $this->owner->friend_code])->assertUnauthorized();
        $this->deleteJson("/api/companions/{$this->member->id}")->assertUnauthorized();
        $this->postJson('/api/friend-code/regenerate')->assertUnauthorized();

        $this->getJson($base)->assertUnauthorized();
        $this->patchJson($base, ['name' => 'Sin sesión'])->assertUnauthorized();
        $this->deleteJson($base)->assertUnauthorized();
        $this->postJson("{$base}/members", ['user_id' => $this->member->id])->assertUnauthorized();
        $this->deleteJson("{$base}/members/{$this->member->id}")->assertUnauthorized();
        $this->getJson("{$base}/tasks")->assertUnauthorized();
        $this->postJson("{$base}/tasks", ['title' => 'Sin sesión'])->assertUnauthorized();
        $this->getJson("{$base}/tasks/{$this->ownerTask->id}")->assertUnauthorized();
        $this->patchJson("{$base}/tasks/{$this->ownerTask->id}", ['title' => 'Sin sesión'])->assertUnauthorized();
        $this->deleteJson("{$base}/tasks/{$this->ownerTask->id}")->assertUnauthorized();
        $this->patchJson("{$base}/tasks/{$this->ownerTask->id}/move", ['status' => 'todo', 'position' => 0])->assertUnauthorized();

        $this->assertDatabaseHas('projects', ['id' => $this->project->id, 'name' => 'Proyecto de Ana']);
        $this->assertDatabaseCount('companions', 2);
    }

    public function test_member_can_view_the_board_but_cannot_modify_projects_tasks_or_members(): void
    {
        $base = "/api/projects/{$this->project->id}";
        $taskUrl = "{$base}/tasks/{$this->ownerTask->id}";

        $this->switchTo($this->member);

        // Lectura permitida: proyecto, miembros, tareas y tablero.
        $this->getJson($base)
            ->assertOk()
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.owner.id', $this->owner->id)
            ->assertJsonPath('data.members.0.id', $this->member->id);

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->project->id);

        $this->getJson("{$base}/tasks")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($taskUrl)->assertOk()->assertJsonPath('data.id', $this->ownerTask->id);

        // El miembro no puede crear, editar ni borrar proyectos.
        $this->patchJson($base, ['name' => 'Nombre cambiado'])
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');
        $this->deleteJson($base)->assertForbidden();

        // Tampoco puede gestionar miembros (ni quitarse a sí mismo).
        $this->postJson("{$base}/members", ['user_id' => $this->member->id])->assertForbidden();
        $this->deleteJson("{$base}/members/{$this->member->id}")->assertForbidden();

        // Ni crear, editar, mover o borrar tareas.
        $this->postJson("{$base}/tasks", ['title' => 'Tarea intrusa'])->assertForbidden();
        $this->patchJson($taskUrl, ['title' => 'Título cambiado'])->assertForbidden();
        $this->patchJson($taskUrl, ['status' => 'approved'])->assertForbidden();
        $this->patchJson("{$taskUrl}/move", ['status' => 'approved', 'position' => 0])->assertForbidden();
        $this->deleteJson($taskUrl)->assertForbidden();

        // Nada cambió.
        $this->assertDatabaseHas('projects', ['id' => $this->project->id, 'name' => 'Proyecto de Ana']);
        $this->assertDatabaseHas('project_user', ['project_id' => $this->project->id, 'user_id' => $this->member->id]);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownerTask->id, 'title' => 'Tarea de Ana', 'status' => 'todo']);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_outsider_cannot_see_or_modify_someone_elses_project_tasks_or_members(): void
    {
        $base = "/api/projects/{$this->project->id}";
        $taskUrl = "{$base}/tasks/{$this->ownerTask->id}";

        $ownProject = Project::factory()->for($this->outsider, 'owner')->create(['name' => 'Proyecto de Marta']);

        $this->switchTo($this->outsider);

        // Solo ve su propio proyecto; el de Ana no aparece.
        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownProject->id);

        // Lectura y escritura prohibidas sobre el proyecto ajeno.
        $this->getJson($base)->assertForbidden()->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');
        $this->getJson("{$base}/tasks")->assertForbidden();
        $this->getJson($taskUrl)->assertForbidden();
        $this->patchJson($base, ['name' => 'Hackeado'])->assertForbidden();
        $this->deleteJson($base)->assertForbidden();
        $this->postJson("{$base}/members", ['user_id' => $this->outsider->id])->assertForbidden();
        $this->deleteJson("{$base}/members/{$this->member->id}")->assertForbidden();
        $this->postJson("{$base}/tasks", ['title' => 'Intrusa'])->assertForbidden();
        $this->patchJson($taskUrl, ['title' => 'Hackeada'])->assertForbidden();
        $this->patchJson("{$taskUrl}/move", ['status' => 'approved', 'position' => 0])->assertForbidden();
        $this->deleteJson($taskUrl)->assertForbidden();

        // Marta no es compañera de nadie: lista vacía y no puede borrar a Ana.
        $this->getJson('/api/companions')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/companions/{$this->owner->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');

        $this->assertDatabaseHas('projects', ['id' => $this->project->id, 'name' => 'Proyecto de Ana']);
        $this->assertDatabaseHas('tasks', ['id' => $this->ownerTask->id, 'title' => 'Tarea de Ana']);
        $this->assertDatabaseHas('project_user', ['project_id' => $this->project->id, 'user_id' => $this->member->id]);
        $this->assertDatabaseCount('companions', 2);
    }

    public function test_owner_keeps_full_access_and_can_manage_members(): void
    {
        $base = "/api/projects/{$this->project->id}";

        $this->switchTo($this->owner);

        $this->getJson($base)->assertOk()->assertJsonPath('data.role', 'owner');
        $this->patchJson($base, ['name' => 'Proyecto renombrado'])->assertOk()->assertJsonPath('data.name', 'Proyecto renombrado');
        $this->postJson("{$base}/tasks", ['title' => 'Nueva tarea de Ana'])->assertCreated();
        $this->deleteJson("{$base}/members/{$this->member->id}")->assertNoContent();

        $this->assertDatabaseMissing('project_user', ['project_id' => $this->project->id, 'user_id' => $this->member->id]);
    }

    private function switchTo(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web');
    }
}
