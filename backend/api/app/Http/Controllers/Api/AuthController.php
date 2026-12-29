<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\FriendCodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Crea la cuenta, inicia la sesión y devuelve el usuario con su código de compañero.
     */
    public function register(RegisterRequest $request, FriendCodeGenerator $friendCodes): JsonResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'friend_code' => $friendCodes->generate(),
        ]);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    /**
     * Inicia sesión con correo y contraseña (con límite de intentos).
     */
    public function login(LoginRequest $request): UserResource
    {
        $user = $request->authenticate();
        $request->session()->regenerate();

        return new UserResource($user);
    }

    /**
     * Devuelve el usuario de la sesión actual.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Cierra la sesión y regenera el token CSRF.
     */
    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
