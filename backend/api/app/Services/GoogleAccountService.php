<?php

namespace App\Services;

use App\Exceptions\GoogleAuthException;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Resuelve la cuenta local a partir de un perfil verificado de Google.
 *
 * Reglas:
 * - Primero se busca por `google_id`; si existe, inicia sesión con esa cuenta.
 * - Si el correo no existe, se crea una cuenta nueva solo de Google (`password`
 *   null, `email_verified_at`, `google_id` y su `friend_code`).
 * - Si el correo ya existe con contraseña (u otra cuenta de Google), NO se
 *   vincula automáticamente: se lanza GoogleAuthException para mostrar el
 *   aviso correspondiente.
 */
class GoogleAccountService
{
    public function __construct(private readonly FriendCodeGenerator $friendCodes) {}

    /**
     * @throws GoogleAuthException
     */
    public function resolve(GoogleProfile $profile): User
    {
        $googleId = trim($profile->id);
        $email = Str::lower(trim($profile->email));

        if ($googleId === '' || $email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new GoogleAuthException('email_unverified', 'Google no nos ha facilitado un correo válido.');
        }

        if (! $profile->emailVerified) {
            throw new GoogleAuthException('email_unverified', 'Google no ha verificado tu correo electrónico.');
        }

        $user = User::query()->where('google_id', $googleId)->first();

        if ($user !== null) {
            return $this->refreshGoogleUser($user, $profile, $email);
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            throw $this->conflictFor($existing);
        }

        try {
            return DB::transaction(function () use ($googleId, $email, $profile) {
                $user = User::create([
                    'name' => $this->displayName($profile->name, $email),
                    'email' => $email,
                    'google_id' => $googleId,
                    'password' => null,
                    'friend_code' => $this->friendCodes->generate(),
                ]);

                // Google ya verificó el correo; email_verified_at no es asignable en masa.
                $user->forceFill(['email_verified_at' => now()])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Otra petición creó la cuenta al mismo tiempo: volvemos a decidir sin duplicar.
            $existing = User::query()
                ->where('email', $email)
                ->orWhere('google_id', $googleId)
                ->first();

            if ($existing !== null && $existing->google_id === $googleId) {
                return $this->refreshGoogleUser($existing, $profile, $email);
            }

            if ($existing !== null) {
                throw $this->conflictFor($existing);
            }

            throw new GoogleAuthException('failed', 'No se pudo completar el acceso con Google.');
        }
    }

    private function conflictFor(User $existing): GoogleAuthException
    {
        if ($existing->google_id !== null) {
            return new GoogleAuthException(
                'account_conflict',
                'Esta cuenta ya está vinculada con otro acceso de Google.',
            );
        }

        return new GoogleAuthException(
            'email_exists',
            'Ya existe una cuenta con este correo. Inicia sesión con tu contraseña.',
        );
    }

    private function refreshGoogleUser(User $user, GoogleProfile $profile, string $email): User
    {
        if (trim($profile->name) !== '') {
            $user->name = $this->displayName($profile->name, $email);
        }

        if ($user->email_verified_at === null) {
            $user->email_verified_at = now();
        }

        if ($user->isDirty()) {
            $user->save();
        }

        return $user;
    }

    private function displayName(string $name, string $email): string
    {
        $candidate = trim($name);

        if ($candidate === '') {
            $candidate = Str::before($email, '@');
        }

        return Str::limit($candidate, 255, '');
    }
}
