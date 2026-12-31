<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
|--------------------------------------------------------------------------
| Acceso con Google (OAuth 2.0 con Socialite)
|--------------------------------------------------------------------------
|
| Van en el grupo web para compartir la sesión de Laravel (y el state de
| OAuth) con Sanctum SPA. El callback llega desde Google como navegación GET.
|
*/

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])
        ->name('auth.google');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->name('auth.google.callback');
});
