<?php

namespace Tests\Feature\Teams;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectMemberTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $luis;

    private User $marta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        $this->ana = User::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@ejemplo.com']);
        $this->luis = User::factory()->create(['name' => 'Luis Gómez', 'email' => 'luis@ejemplo.com']);
        $this->marta = User::factory()->create(['name' => 'Marta Ruiz', 'email' => 'marta@ejemplo.com']);
    }

    public function test_companions_and_members_only_expose_id_and_name_never_email(): void
    {
        $this->makeCompanions($this->ana, $this->luis);
        $project = Project::factory()->for($this->ana, 'owner')->create(['name' => 'Proyecto compartido']);

        // Respuestas de compañeros: POST y GET (para ambos lados).
        $added = $this->switchTo($this->ana)->postJson('/api/companions', ['code' => $this->marta->friend_code]);
        $added->assertCreated();

        $listAna = $this->getJson('/api/companions')->assertOk();
        $listLuis = $this->switchTo($this->luis)->getJson('/api/companions')->assertOk();

        // Respuestas de miembros: alta y lecturas del proyecto (dueño y miembro).
        $memberAdded = $this->switchTo($this->ana)
            ->postJson("/api/projects/{$project->id}/members", ['user_id' => $this->luis->id])
            ->assertCreated();

        $projectAsOwner = $this->getJson("/api/projects/{$project->id}")->assertOk();
        $projectsAsOwner = $this->getJson('/api/projects')->assertOk();

        $this->switchTo($this->luis);
        $projectAsMember = $this->getJson("/api/projects/{$project->id}")->assertOk();
        $projectsAsMember = $this->getJson('/api/projects')->assertOk();

        // Cada compañero, miembro y dueño expone exactamente id y name.
        $this->assertSame(['id', 'name'], array_keys($added->json('data')));
        $this->assertSame(['id', 'name'], array_keys($listAna->json('data.0')));
        $this->assertSame(['id', 'name'], array_keys($listLuis->json('data.0')));
        $this->assertSame(['id', 'name'], array_keys($memberAdded->json('data.members.0')));
        $this->assertSame(['id', 'name'], array_keys($memberAdded->json('data.owner')));
        $this->assertSame(['id', 'name'], array_keys($projectAsOwner->json('data.members.0')));
        $this->assertSame(['id', 'name'], array_keys($projectAsOwner->json('data.owner')));
        $this->assertSame(['id', 'name'], array_keys($projectsAsOwner->json('data.0.owner')));
        $this->assertSame(['id', 'name'], array_keys($projectAsMember->json('data.members.0')));
        $this->assertSame(['id', 'name'], array_keys($projectAsMember->json('data.owner')));
        $this->assertSame(['id', 'name'], array_keys($projectsAsMember->json('data.0.owner')));

        // Y ninguna de esas respuestas contiene la clave "email" ni los correos.
        foreach ([$added, $listAna, $listLuis, $memberAdded, $projectAsOwner, $projectsAsOwner, $projectAsMember, $projectsAsMember] as $response) {
            $payload = json_encode($response->json(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('email', $payload);
            $this->assertStringNotContainsString('@ejemplo.com', $payload);
        }

        // El propio correo sigue disponible en /api/user para el perfil.
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.email', 'luis@ejemplo.com');
    }

    public function test_owner_can_add_a_companion_as_project_member_and_member_can_view_the_project(): void
    {
        $this->makeCompanions($this->ana, $this->luis);
        $project = Project::factory()->for($this->ana, 'owner')->create(['name' => 'Proyecto compartido']);

        $this->switchTo($this->ana)
            ->postJson("/api/projects/{$project->id}/members", ['user_id' => $this->luis->id])
            ->assertCreated()
            ->assertJsonPath('data.id', $project->id)
            ->assertJsonPath('data.role', 'owner')
            ->assertJsonPath('data.owner.id', $this->ana->id)
            ->assertJsonPath('data.owner.name', 'Ana Pérez')
            ->assertJsonPath('data.members_count', 1)
            ->assertJsonCount(1, 'data.members')
            ->assertJsonPath('data.members.0.id', $this->luis->id)
            ->assertJsonPath('data.members.0.name', 'Luis Gómez');

        $this->assertDatabaseHas('project_user', ['project_id' => $project->id, 'user_id' => $this->luis->id]);

        // Luis ve el proyecto en su lista como miembro y puede abrir su tablero.
        $this->switchTo($this->luis);

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $project->id)
            ->assertJsonPath('data.0.role', 'member')
            ->assertJsonPath('data.0.owner.id', $this->ana->id)
            ->assertJsonPath('data.0.owner.name', 'Ana Pérez')
            ->assertJsonMissingPath('data.0.members');

        $this->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.members.0.id', $this->luis->id);

        $this->getJson("/api/projects/{$project->id}/tasks")->assertOk();
    }

    public function test_owner_cannot_add_owner_non_companion_or_existing_member(): void
    {
        $this->makeCompanions($this->ana, $this->luis);
        $project = Project::factory()->for($this->ana, 'owner')->create();

        $this->switchTo($this->ana);

        // Marta existe pero no es compañera de Ana.
        $this->postJson("/api/projects/{$project->id}/members", ['user_id' => $this->marta->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'Solo puedes agregar a tus compañeros.');

        // El dueño ya forma parte del proyecto.
        $this->postJson("/api/projects/{$project->id}/members", ['user_id' => $this->ana->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'El dueño ya forma parte del proyecto.');

        // Validaciones del campo.
        $this->postJson("/api/projects/{$project->id}/members", [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'Selecciona un compañero para agregar.');

        $this->postJson("/api/projects/{$project->id}/members", ['user_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'El usuario seleccionado no existe.');

        // Alta correcta y alta repetida.
        $this->postJson("/api/projects/{$project->id}/members", ['user_id' => $this->luis->id])->assertCreated();

        $this->postJson("/api/projects/{$project->id}/members", ['user_id' => $this->luis->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'Ya es miembro del proyecto.');

        $this->assertDatabaseCount('project_user', 1);
    }

    public function test_removing_a_member_unassigns_their_tasks_only_in_that_project_and_revokes_access(): void
    {
        $this->makeCompanions($this->ana, $this->luis);

        $project = Project::factory()->for($this->ana, 'owner')->create(['name' => 'Proyecto A']);
        $project->members()->attach($this->luis->id);

        $otherProject = Project::factory()->for($this->ana, 'owner')->create(['name' => 'Proyecto B']);
        $otherProject->members()->attach($this->luis->id);

        $luisTask = Task::factory()->for($project)->create([
            'assignee_id' => $this->luis->id,
            'title' => 'Tarea asignada a Luis',
            'status' => TaskStatus::InReview,
            'position' => 0,
        ]);
        $anaTask = Task::factory()->for($project)->create([
            'assignee_id' => $this->ana->id,
            'title' => 'Tarea de Ana',
            'position' => 1,
        ]);
        $taskInOtherProject = Task::factory()->for($otherProject)->create([
            'assignee_id' => $this->luis->id,
            'title' => 'Tarea de Luis en Proyecto B',
        ]);

        $this->switchTo($this->luis);
        $this->getJson("/api/projects/{$project->id}")->assertOk();
        $this->getJson("/api/projects/{$project->id}/tasks")->assertOk();

        $this->switchTo($this->ana);

        $this->deleteJson("/api/projects/{$project->id}/members/{$this->luis->id}")
            ->assertNoContent();

        // Solo se quita la membresía de ese proyecto.
        $this->assertDatabaseMissing('project_user', ['project_id' => $project->id, 'user_id' => $this->luis->id]);
        $this->assertDatabaseHas('project_user', ['project_id' => $otherProject->id, 'user_id' => $this->luis->id]);

        // La tarea de Luis queda "Sin responsable" conservando estado y posición; las demás no cambian.
        $this->assertDatabaseHas('tasks', [
            'id' => $luisTask->id,
            'assignee_id' => null,
            'status' => 'in_review',
            'position' => 0,
            'title' => 'Tarea asignada a Luis',
        ]);
        $this->assertDatabaseHas('tasks', ['id' => $anaTask->id, 'assignee_id' => $this->ana->id]);
        $this->assertDatabaseHas('tasks', ['id' => $taskInOtherProject->id, 'assignee_id' => $this->luis->id]);

        // Quitar otra vez (ya no es miembro) da 404.
        $this->deleteJson("/api/projects/{$project->id}/members/{$this->luis->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');

        // Tampoco se puede quitar a alguien que no es miembro (Marta).
        $this->deleteJson("/api/projects/{$project->id}/members/{$this->marta->id}")
            ->assertNotFound();

        // Luis pierde el acceso al Proyecto A, pero conserva el Proyecto B.
        $this->switchTo($this->luis);

        $this->getJson("/api/projects/{$project->id}")->assertForbidden();
        $this->getJson("/api/projects/{$project->id}/tasks")->assertForbidden();

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $otherProject->id);
    }

    private function makeCompanions(User $a, User $b): void
    {
        $now = now();

        DB::table('companions')->insert([
            ['user_id' => $a->id, 'companion_id' => $b->id, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $b->id, 'companion_id' => $a->id, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    private function switchTo(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web');
    }
}
