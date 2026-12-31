<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\FriendCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use RuntimeException;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        config()->set('app.frontend_url', 'http://localhost:5173');
        config()->set('services.google', [
            'client_id' => 'test-client-id',
            'client_secret' => 'test-client-secret',
            'redirect' => 'http://localhost:8000/auth/google/callback',
        ]);
    }

    public function test_google_redirect_sends_the_user_to_google_with_account_chooser_and_state(): void
    {
        $response = $this->get('/auth/google?redirect=/proyectos/9');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $parts = parse_url($location);

        $this->assertSame('https', $parts['scheme']);
        $this->assertSame('accounts.google.com', $parts['host']);
        $this->assertSame('/o/oauth2/auth', $parts['path']);

        parse_str($parts['query'] ?? '', $query);

        $this->assertSame('test-client-id', $query['client_id']);
        $this->assertSame('http://localhost:8000/auth/google/callback', $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('select_account', $query['prompt']);
        $this->assertSame('online', $query['access_type']);
        $this->assertStringContainsString('openid', $query['scope']);
        $this->assertStringContainsString('profile', $query['scope']);
        $this->assertStringContainsString('email', $query['scope']);
        $this->assertNotEmpty($query['state']);

        // El state de OAuth y el destino interno quedan guardados en la sesión web.
        $this->assertSame($query['state'], session('state'));
        $this->assertSame('/proyectos/9', session('google_auth_redirect'));
    }

    public function test_google_redirect_rejects_external_or_unsafe_redirect_targets(): void
    {
        $unsafeTargets = [
            'https://evil.example',
            '//evil.example',
            '/\\evil.example',
            "/proyectos\nLocation: https://evil.example",
            '',
        ];

        foreach ($unsafeTargets as $target) {
            $this->get('/auth/google?redirect='.urlencode($target))->assertRedirect();

            $this->assertSame(
                '/proyectos',
                session('google_auth_redirect'),
                "El destino no seguro debió ignorarse: {$target}",
            );
        }

        // Un redirect que llega como array tampoco rompe ni se acepta.
        $this->get('/auth/google?redirect[]=https://evil.example')->assertRedirect();
        $this->assertSame('/proyectos', session('google_auth_redirect'));
    }

    public function test_google_redirect_redirects_to_login_with_unavailable_when_credentials_are_missing(): void
    {
        config()->set('services.google.client_id', null);
        config()->set('services.google.client_secret', null);
        config()->set('services.google.redirect', null);

        $this->get('/auth/google')
            ->assertRedirect('http://localhost:5173/login?google_error=unavailable');

        $this->assertNull(session('google_auth_redirect'));
    }

    public function test_new_google_user_is_created_with_friend_code_and_logged_into_the_spa_session(): void
    {
        Socialite::fake('google', $this->fakeGoogleUser([
            'id' => 'google-123',
            'name' => 'Ana Google',
            'email' => '  Ana.Google@Example.COM ',
            'email_verified' => true,
        ]));

        $this->withSession(['google_auth_redirect' => '/proyectos/9']);

        $this->get('/auth/google/callback?code=fake&state=fake')
            ->assertRedirect('http://localhost:5173/proyectos/9');

        $user = User::query()->where('email', 'ana.google@example.com')->firstOrFail();

        $this->assertSame('Ana Google', $user->name);
        $this->assertSame('google-123', $user->google_id);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertMatchesRegularExpression(FriendCodeGenerator::PATTERN, $user->friend_code);
        $this->assertDatabaseCount('users', 1);
        $this->assertNull(session('google_auth_redirect'));

        // La sesión web creada en el callback es la misma que reconoce Sanctum SPA.
        Auth::forgetGuards();
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'ana.google@example.com')
            ->assertJsonPath('data.friend_code', $user->friend_code)
            ->assertJsonMissingPath('data.google_id')
            ->assertJsonMissingPath('data.password');

        // El código generado es único y sirve para el perfil.
        $other = User::factory()->create(['friend_code' => 'PD-AAAA-BBBB']);
        $this->assertNotSame($other->friend_code, $user->friend_code);
    }

    public function test_returning_google_user_logs_in_without_duplicating_and_keeps_friend_code_and_email(): void
    {
        $user = User::factory()->create([
            'name' => 'Ana Google',
            'email' => 'ana.google@example.com',
            'google_id' => 'google-123',
            'password' => null,
            'friend_code' => 'PD-AAAA-BBBB',
            'email_verified_at' => null,
        ]);

        Socialite::fake('google', $this->fakeGoogleUser([
            'id' => 'google-123',
            'name' => 'Ana Google Actualizada',
            'email' => 'otro-correo@example.com',
            'email_verified' => true,
        ]));

        $this->get('/auth/google/callback?code=fake&state=fake')
            ->assertRedirect('http://localhost:5173/proyectos');

        $user->refresh();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame('Ana Google Actualizada', $user->name);
        $this->assertSame('ana.google@example.com', $user->email);
        $this->assertSame('PD-AAAA-BBBB', $user->friend_code);
        $this->assertSame('google-123', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_existing_password_account_with_same_email_is_blocked_and_not_linked(): void
    {
        $user = User::factory()->create([
            'name' => 'Ana con contraseña',
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
            'google_id' => null,
            'friend_code' => 'PD-AAAA-BBBB',
        ]);

        Socialite::fake('google', $this->fakeGoogleUser([
            'id' => 'google-999',
            'name' => 'Ana desde Google',
            'email' => 'ANA@ejemplo.com',
            'email_verified' => true,
        ]));

        $this->get('/auth/google/callback?code=fake&state=fake')
            ->assertRedirect('http://localhost:5173/login?google_error=email_exists');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 1);

        $user->refresh();
        $this->assertNull($user->google_id);
        $this->assertTrue(Hash::check('secreto123', $user->password));
        $this->assertSame('Ana con contraseña', $user->name);
        $this->assertSame('PD-AAAA-BBBB', $user->friend_code);

        // La cuenta sigue entrando con su contraseña como siempre.
        Auth::forgetGuards();
        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'secreto123',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_account_already_linked_to_another_google_id_is_not_overwritten(): void
    {
        $user = User::factory()->create([
            'email' => 'ana@ejemplo.com',
            'google_id' => 'google-original',
            'password' => null,
            'friend_code' => 'PD-AAAA-BBBB',
        ]);

        Socialite::fake('google', $this->fakeGoogleUser([
            'id' => 'google-distinto',
            'email' => 'ana@ejemplo.com',
            'email_verified' => true,
        ]));

        $this->get('/auth/google/callback?code=fake&state=fake')
            ->assertRedirect('http://localhost:5173/login?google_error=account_conflict');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('google-original', $user->fresh()->google_id);

        // Tampoco se permite entrar escribiendo una contraseña que no existe.
        Auth::forgetGuards();
        $this->postJson('/api/login', [
            'email' => 'ana@ejemplo.com',
            'password' => 'cualquiera',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Estas credenciales no coinciden con nuestros registros.');
        $this->assertGuest('web');
    }

    public function test_unverified_or_missing_google_email_is_rejected_without_creating_an_account(): void
    {
        $cases = [
            'correo no verificado' => ['email' => 'ana@ejemplo.com', 'email_verified' => false],
            'correo ausente' => ['email' => null, 'email_verified' => true],
            'correo inválido' => ['email' => 'no-es-un-correo', 'email_verified' => true],
            'id ausente' => ['id' => '', 'email' => 'ana@ejemplo.com', 'email_verified' => true],
        ];

        foreach ($cases as $label => $overrides) {
            Socialite::fake('google', $this->fakeGoogleUser($overrides));

            $this->get('/auth/google/callback?code=fake&state=fake')
                ->assertRedirect('http://localhost:5173/login?google_error=email_unverified');

            $this->assertGuest('web');
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_cancelled_google_consent_redirects_with_cancelled_error(): void
    {
        $this->get('/auth/google/callback?error=access_denied')
            ->assertRedirect('http://localhost:5173/login?google_error=cancelled');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_invalid_oauth_state_redirects_with_failed_error(): void
    {
        Socialite::fake('google', fn () => throw new InvalidStateException('Invalid state'));

        $this->get('/auth/google/callback?code=fake&state=invalido')
            ->assertRedirect('http://localhost:5173/login?google_error=failed');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_failure_redirects_with_failed_error_and_does_not_leak_details(): void
    {
        Socialite::fake('google', fn () => throw new RuntimeException('detalle-técnico-secreto'));

        $response = $this->get('/auth/google/callback?code=fake&state=fake');

        $response->assertRedirect('http://localhost:5173/login?google_error=failed');
        $this->assertStringNotContainsString('detalle-técnico-secreto', $response->getContent());
        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_callback_shows_unavailable_when_credentials_are_missing(): void
    {
        config()->set('services.google.client_id', null);

        $this->get('/auth/google/callback?code=fake&state=fake')
            ->assertRedirect('http://localhost:5173/login?google_error=unavailable');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_only_user_cannot_login_with_email_and_password(): void
    {
        $user = User::factory()->create([
            'email' => 'ana.google@example.com',
            'google_id' => 'google-123',
            'password' => null,
        ]);

        $this->postJson('/api/login', [
            'email' => 'ana.google@example.com',
            'password' => 'secreto123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'Estas credenciales no coinciden con nuestros registros.');

        $this->assertGuest('web');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'password' => null]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeGoogleUser(array $overrides = []): SocialiteUser
    {
        return SocialiteUser::fake(array_merge([
            'id' => 'google-123',
            'name' => 'Ana Google',
            'email' => 'ana.google@example.com',
            'email_verified' => true,
        ], $overrides));
    }
}
