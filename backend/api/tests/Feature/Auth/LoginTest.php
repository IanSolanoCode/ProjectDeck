<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LoginTest extends TestCase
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

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'ANA@Ejemplo.com',
            'password' => 'secreto123',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'friend_code']])
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'ana@ejemplo.com')
            ->assertJsonPath('data.friend_code', $user->friend_code)
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs($user);
    }

    public function test_logged_in_user_keeps_the_session_on_the_next_request(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ])->assertOk();

        // Simula una petición HTTP nueva: en PHPUnit la app y los guards se reutilizan.
        Auth::forgetGuards();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_login_fails_with_an_incorrect_password(): void
    {
        User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'incorrecta',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'Estas credenciales no coinciden con nuestros registros.');

        $this->assertGuest('web');
    }

    public function test_login_with_an_unknown_email_returns_the_same_generic_message(): void
    {
        $this->postJson('/api/login', [
            'email' => 'nadie@ejemplo.com',
            'password' => 'secreto123',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Estas credenciales no coinciden con nuestros registros.');

        $this->assertGuest('web');
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password'])
            ->assertJsonPath('errors.email.0', 'El correo electrónico es obligatorio.')
            ->assertJsonPath('errors.password.0', 'La contraseña es obligatoria.');
    }

    public function test_login_is_blocked_after_five_failed_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);

        for ($attempt = 1; $attempt <= LoginRequest::MAX_ATTEMPTS; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'ana@ejemplo.com',
                'password' => 'incorrecta',
            ])->assertUnprocessable();
        }

        // Bloqueado incluso con la contraseña correcta hasta que pase el minuto.
        $response = $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);

        $response->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->assertStringContainsString('Demasiados intentos', $response->json('message'));
        $this->assertGuest('web');
    }

    public function test_successful_login_resets_the_failed_attempts_counter(): void
    {
        User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'ana@ejemplo.com',
                'password' => 'incorrecta',
            ])->assertUnprocessable();
        }

        // El quinto intento acierta: entra y limpia el contador.
        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ])->assertOk();

        Auth::guard('web')->logout();
        Auth::forgetGuards();

        // Tras el éxito se vuelven a permitir cinco fallos antes del bloqueo.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'ana@ejemplo.com',
                'password' => 'incorrecta',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'incorrecta',
        ])->assertTooManyRequests();
    }

    public function test_rate_limit_is_scoped_to_email_and_ip(): void
    {
        User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ]);
        User::factory()->create([
            'email' => 'luis@ejemplo.com',
            'password' => 'secreto123',
        ]);

        for ($attempt = 1; $attempt <= LoginRequest::MAX_ATTEMPTS; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'ana@ejemplo.com',
                'password' => 'incorrecta',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ])->assertTooManyRequests();

        // Otra cuenta desde la misma IP no queda bloqueada.
        $this->postJson('/api/login', [
            'email' => 'luis@ejemplo.com',
            'password' => 'secreto123',
        ])->assertOk();
    }
}
