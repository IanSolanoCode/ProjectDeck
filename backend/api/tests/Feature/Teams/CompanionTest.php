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

class CompanionTest extends TestCase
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

    public function test_user_can_add_a_companion_by_code_and_the_relation_is_mutual(): void
    {
        $response = $this->switchTo($this->ana)->postJson('/api/companions', [
            'code' => $this->luis->friend_code,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.id', $this->luis->id)
            ->assertJsonPath('data.name', 'Luis Gómez')
            ->assertJsonMissingPath('data.email');

        // Solo id y nombre, nunca el correo.
        $this->assertSame(['id', 'name'], array_keys($response->json('data')));

        $this->assertDatabaseHas('companions', ['user_id' => $this->ana->id, 'companion_id' => $this->luis->id]);
        $this->assertDatabaseHas('companions', ['user_id' => $this->luis->id, 'companion_id' => $this->ana->id]);

        // Ambos se ven en su lista de compañeros.
        $this->getJson('/api/companions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->luis->id)
            ->assertJsonPath('data.0.name', 'Luis Gómez')
            ->assertJsonMissingPath('data.0.email');

        $this->switchTo($this->luis)->getJson('/api/companions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->ana->id)
            ->assertJsonPath('data.0.name', 'Ana Pérez')
            ->assertJsonMissingPath('data.0.email');
    }

    public function test_code_is_normalized_before_looking_it_up(): void
    {
        $this->switchTo($this->ana)
            ->postJson('/api/companions', [
                'code' => '  '.strtolower($this->luis->friend_code).'  ',
            ])
            ->assertCreated()
            ->assertJsonPath('data.id', $this->luis->id);
    }

    public function test_adding_a_companion_validates_the_code_format(): void
    {
        $this->switchTo($this->ana);

        $this->postJson('/api/companions', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code'])
            ->assertJsonPath('errors.code.0', 'El código es obligatorio.');

        $this->postJson('/api/companions', ['code' => 'ABC-123'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'El código no tiene un formato válido.');

        $this->postJson('/api/companions', ['code' => 'PD-0000-0000'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'El código no tiene un formato válido.');

        $this->assertDatabaseCount('companions', 0);
    }

    public function test_unknown_code_returns_a_spanish_error(): void
    {
        $this->switchTo($this->ana)
            ->postJson('/api/companions', ['code' => 'PD-AAAA-AAAA'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'No encontramos a ningún usuario con ese código.');

        $this->assertDatabaseCount('companions', 0);
    }

    public function test_user_cannot_add_themselves_as_a_companion(): void
    {
        $this->switchTo($this->ana)
            ->postJson('/api/companions', ['code' => $this->ana->friend_code])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'No puedes agregarte a ti mismo como compañero.');

        $this->assertDatabaseCount('companions', 0);
    }

    public function test_adding_an_existing_companion_is_rejected(): void
    {
        $this->switchTo($this->ana);

        $this->postJson('/api/companions', ['code' => $this->luis->friend_code])->assertCreated();

        $this->postJson('/api/companions', ['code' => $this->luis->friend_code])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Ya son compañeros.');

        $this->assertDatabaseCount('companions', 2);
    }

    public function test_adding_companions_is_limited_to_ten_attempts_per_minute(): void
    {
        $this->switchTo($this->ana);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/companions', ['code' => 'PD-AAAA-AAAA'])
                ->assertUnprocessable();
        }

        // El 11.º intento queda bloqueado aunque el código sea válido.
        $response = $this->postJson('/api/companions', ['code' => $this->luis->friend_code]);

        $response->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->assertStringContainsString('Demasiados intentos', $response->json('message'));
        $this->assertDatabaseCount('companions', 0);
    }

    public function test_guest_cannot_manage_companions(): void
    {
        $this->getJson('/api/companions')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No has iniciado sesión.');

        $this->postJson('/api/companions', ['code' => $this->luis->friend_code])->assertUnauthorized();
        $this->deleteJson("/api/companions/{$this->luis->id}")->assertUnauthorized();

        $this->assertDatabaseCount('companions', 0);
    }

    public function test_user_can_remove_a_companion_and_both_sides_are_deleted(): void
    {
        $this->makeCompanions($this->ana, $this->luis);

        $this->switchTo($this->ana)
            ->deleteJson("/api/companions/{$this->luis->id}")
            ->assertNoContent();

        $this->assertDatabaseCount('companions', 0);

        $this->getJson('/api/companions')->assertOk()->assertJsonCount(0, 'data');

        $this->switchTo($this->luis)->getJson('/api/companions')->assertOk()->assertJsonCount(0, 'data');

        // Ya no son compañeros: volver a borrar da 404.
        $this->switchTo($this->ana)
            ->deleteJson("/api/companions/{$this->luis->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');
    }

    public function test_deleting_a_companion_removes_memberships_and_unassigns_tasks_in_both_directions(): void
    {
        $this->makeCompanions($this->ana, $this->luis);

        // Proyecto de Ana con Luis como miembro y una tarea asignada a Luis.
        $anaProject = Project::factory()->for($this->ana, 'owner')->create(['name' => 'Proyecto de Ana']);
        $anaProject->members()->attach($this->luis->id);
        $luisTask = Task::factory()->for($anaProject)->create([
            'assignee_id' => $this->luis->id,
            'title' => 'Tarea de Luis',
            'status' => TaskStatus::InProgress,
            'position' => 0,
        ]);

        // Proyecto de Luis con Ana como miembro y una tarea asignada a Ana.
        $luisProject = Project::factory()->for($this->luis, 'owner')->create(['name' => 'Proyecto de Luis']);
        $luisProject->members()->attach($this->ana->id);
        $anaTask = Task::factory()->for($luisProject)->create([
            'assignee_id' => $this->ana->id,
            'title' => 'Tarea de Ana',
            'status' => TaskStatus::InProgress,
            'position' => 0,
        ]);

        // Proyecto de Ana donde Luis NO es miembro: no debe verse afectado.
        $privateProject = Project::factory()->for($this->ana, 'owner')->create();
        $privateTask = Task::factory()->for($privateProject)->create([
            'assignee_id' => $this->ana->id,
        ]);

        $this->switchTo($this->ana)
            ->deleteJson("/api/companions/{$this->luis->id}")
            ->assertNoContent();

        // Sin relación de compañeros ni membresías cruzadas.
        $this->assertDatabaseCount('companions', 0);
        $this->assertDatabaseCount('project_user', 0);

        // Las tareas siguen existiendo, "Sin responsable" y con su estado/posición.
        $this->assertDatabaseHas('projects', ['id' => $anaProject->id]);
        $this->assertDatabaseHas('projects', ['id' => $luisProject->id]);
        $this->assertDatabaseHas('tasks', [
            'id' => $luisTask->id,
            'assignee_id' => null,
            'status' => 'in_progress',
            'position' => 0,
            'title' => 'Tarea de Luis',
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $anaTask->id,
            'assignee_id' => null,
            'status' => 'in_progress',
            'position' => 0,
            'title' => 'Tarea de Ana',
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $privateTask->id,
            'assignee_id' => $this->ana->id,
        ]);

        // Luis perdió el acceso al proyecto de Ana y Ana al de Luis.
        $this->switchTo($this->luis)
            ->getJson("/api/projects/{$anaProject->id}")
            ->assertForbidden();

        $this->getJson('/api/projects')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $luisProject->id);

        $this->switchTo($this->ana)
            ->getJson("/api/projects/{$luisProject->id}")
            ->assertForbidden();

        $this->getJson('/api/projects')->assertOk();
        $projectIds = collect($this->getJson('/api/projects')->json('data'))->pluck('id')->all();
        $this->assertContains($anaProject->id, $projectIds);
        $this->assertContains($privateProject->id, $projectIds);
        $this->assertNotContains($luisProject->id, $projectIds);
    }

    public function test_deleting_a_non_companion_returns_not_found(): void
    {
        $this->switchTo($this->ana)
            ->deleteJson("/api/companions/{$this->marta->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Recurso no encontrado.');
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
