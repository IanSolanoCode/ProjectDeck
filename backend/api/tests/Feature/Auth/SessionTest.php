<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);
    }

    public function test_guest_cannot_get_the_current_user(): void
    {
        $this->getJson('/api/user')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'No has iniciado sesión.']);
    }

    public function test_guest_cannot_log_out(): void
    {
        $this->postJson('/api/logout')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'No has iniciado sesión.']);
    }

    public function test_authenticated_user_can_get_the_current_user(): void
    {
        $user = User::factory()->create([
            'name' => 'Ana Pérez',
            'email' => 'ana@ejemplo.com',
        ]);

        $response = $this->actingAs($user, 'web')->getJson('/api/user');

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Ana Pérez')
            ->assertJsonPath('data.email', 'ana@ejemplo.com')
            ->assertJsonPath('data.friend_code', $user->friend_code)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $this->assertSame(
            ['id', 'name', 'email', 'friend_code'],
            array_keys($response->json('data')),
        );
    }

    public function test_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web');

        $this->postJson('/api/logout')->assertNoContent();

        // Simula una petición HTTP nueva: en PHPUnit la app y los guards se reutilizan.
        Auth::forgetGuards();

        $this->assertGuest('web');

        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_full_login_and_logout_flow_works_with_the_session(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ])->assertOk();

        // Simula peticiones HTTP nuevas: en PHPUnit la app y los guards se reutilizan.
        Auth::forgetGuards();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->postJson('/api/logout')->assertNoContent();

        Auth::forgetGuards();

        $this->getJson('/api/user')->assertUnauthorized();
    }
}
