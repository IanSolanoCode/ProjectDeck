<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\GoogleAuthException;
use App\Http\Controllers\Controller;
use App\Services\GoogleAccountService;
use App\Services\GoogleProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Inicia el flujo OAuth: guarda el destino interno y redirige a Google
     * pidiendo que se elija una cuenta.
     */
    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return $this->errorRedirect('unavailable');
        }

        $request->session()->put(
            'google_auth_redirect',
            $this->safeRedirectPath($request->query('redirect')),
        );

        try {
            return Socialite::driver('google')
                ->scopes(['openid', 'profile', 'email'])
                ->with([
                    'prompt' => 'select_account',
                    'access_type' => 'online',
                ])
                ->redirect();
        } catch (Throwable $exception) {
            report($exception);

            return $this->errorRedirect('failed');
        }
    }

    /**
     * Recibe el callback de Google: valida el perfil, inicia la sesión web
     * (la misma que usa Sanctum SPA) y vuelve a la SPA.
     */
    public function callback(Request $request, GoogleAccountService $accounts): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return $this->errorRedirect('unavailable');
        }

        if ($request->query('error') === 'access_denied') {
            return $this->errorRedirect('cancelled');
        }

        try {
            $socialUser = Socialite::driver('google')->user();
        } catch (InvalidStateException $exception) {
            report($exception);

            return $this->errorRedirect('failed');
        } catch (Throwable $exception) {
            report($exception);

            return $this->errorRedirect('failed');
        }

        try {
            $user = $accounts->resolve($this->profileFromSocialite($socialUser));
        } catch (GoogleAuthException $exception) {
            return $this->errorRedirect($exception->errorCode);
        } catch (Throwable $exception) {
            report($exception);

            return $this->errorRedirect('failed');
        }

        $target = $this->safeRedirectPath($request->session()->pull('google_auth_redirect'));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->away($this->frontendUrl().$target);
    }

    private function profileFromSocialite(SocialiteUser $socialUser): GoogleProfile
    {
        $raw = $socialUser->getRaw();
        $verified = filter_var(
            $raw['email_verified'] ?? $raw['verified_email'] ?? false,
            FILTER_VALIDATE_BOOL,
        );

        return new GoogleProfile(
            id: (string) ($socialUser->getId() ?? ''),
            name: (string) ($socialUser->getName() ?? ''),
            email: (string) ($socialUser->getEmail() ?? ''),
            emailVerified: $verified,
        );
    }

    private function isConfigured(): bool
    {
        foreach (['client_id', 'client_secret', 'redirect'] as $key) {
            $value = config("services.google.{$key}");

            if (! is_string($value) || trim($value) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Solo acepta rutas internas ("/algo"), nunca URLs absolutas ni "//host".
     */
    private function safeRedirectPath(mixed $target): string
    {
        if (! is_string($target) || $target === '') {
            return '/proyectos';
        }

        if (
            ! str_starts_with($target, '/') ||
            str_starts_with($target, '//') ||
            str_contains($target, '\\') ||
            str_contains($target, "\n") ||
            str_contains($target, "\r")
        ) {
            return '/proyectos';
        }

        return $target;
    }

    private function frontendUrl(): string
    {
        return rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/');
    }

    private function errorRedirect(string $errorCode): RedirectResponse
    {
        return redirect()->away(
            $this->frontendUrl().'/login?'.http_build_query(['google_error' => $errorCode]),
        );
    }
}
