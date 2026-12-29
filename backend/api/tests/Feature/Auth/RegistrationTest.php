<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\FriendCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Patrón de un código de compañero válido: PD-XXXX-XXXX.
     */
    private const CODE_PATTERN = '/^PD-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}$/';

    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum solo activa sesión y cookies en peticiones stateful (con Origin/Referer).
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);
    }

    public function test_user_can_register_and_receives_a_friend_code(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => '  Ana Pérez  ',
            'email' => 'Ana@Ejemplo.com',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'friend_code']])
            ->assertJsonPath('data.name', 'Ana Pérez')
            ->assertJsonPath('data.email', 'ana@ejemplo.com')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $this->assertMatchesRegularExpression(self::CODE_PATTERN, $response->json('data.friend_code'));

        $user = User::query()->where('email', 'ana@ejemplo.com')->firstOrFail();

        $this->assertSame($response->json('data.friend_code'), $user->friend_code);
        $this->assertNotSame('secreto123', $user->password);
        $this->assertTrue(Hash::check('secreto123', $user->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_registered_user_keeps_the_session_on_the_next_request(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ana Pérez',
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
        ])->assertCreated();

        // Simula una petición HTTP nueva: en PHPUnit la app y los guards se reutilizan.
        Auth::forgetGuards();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.email', 'ana@ejemplo.com');
    }

    public function test_registration_requires_name_email_and_password(): void
    {
        $response = $this->postJson('/api/register', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password'])
            ->assertJsonPath('errors.name.0', 'El nombre es obligatorio.')
            ->assertJsonPath('errors.email.0', 'El correo electrónico es obligatorio.')
            ->assertJsonPath('errors.password.0', 'La contraseña es obligatoria.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_requires_a_valid_email(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ana Pérez',
            'email' => 'no-es-un-correo',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Escribe un correo electrónico válido.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_an_email_that_is_already_registered(): void
    {
        User::factory()->create(['email' => 'ana@ejemplo.com']);

        $this->postJson('/api/register', [
            'name' => 'Otra Ana',
            'email' => 'ANA@Ejemplo.com',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Ya existe una cuenta con este correo electrónico.');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_requires_a_long_enough_confirmed_password(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ana Pérez',
            'email' => 'ana@ejemplo.com',
            'password' => 'corta',
            'password_confirmation' => 'corta',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'La contraseña debe tener al menos 8 caracteres.');

        $this->postJson('/api/register', [
            'name' => 'Ana Pérez',
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto124',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'La confirmación de la contraseña no coincide.');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_is_limited_to_five_attempts_per_minute(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/register', $this->validPayload("persona{$attempt}@ejemplo.com"))
                ->assertCreated();
        }

        $response = $this->postJson('/api/register', $this->validPayload('persona6@ejemplo.com'));

        $response->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->assertStringContainsString('Demasiados intentos', $response->json('message'));
        $this->assertDatabaseMissing('users', ['email' => 'persona6@ejemplo.com']);
        $this->assertDatabaseCount('users', 5);
    }

    public function test_friend_code_generator_uses_expected_format_and_alphabet(): void
    {
        $generator = app(FriendCodeGenerator::class);

        for ($i = 0; $i < 25; $i++) {
            $code = $generator->generate();

            $this->assertMatchesRegularExpression(self::CODE_PATTERN, $code);
            $this->assertSame(12, strlen($code));
            $this->assertDoesNotMatchRegularExpression('/[01OIL]/', substr($code, 3));
        }
    }

    public function test_every_user_gets_a_different_friend_code(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->assertMatchesRegularExpression(self::CODE_PATTERN, $first->friend_code);
        $this->assertMatchesRegularExpression(self::CODE_PATTERN, $second->friend_code);
        $this->assertNotSame($first->friend_code, $second->friend_code);
    }

    /**
     * @return array<string, string>
     */
    private function validPayload(string $email): array
    {
        return [
            'name' => 'Persona de Prueba',
            'email' => $email,
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
        ];
    }
}
