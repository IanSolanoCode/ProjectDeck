<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanionController;
use App\Http\Controllers\Api\FriendCodeController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectMemberController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    $database = [
        'connected' => false,
        'name' => config('database.connections.'.config('database.default').'.database'),
        'message' => 'No se pudo conectar a MySQL.',
    ];

    try {
        DB::connection()->getPdo();
        $database['connected'] = true;
        $database['message'] = 'Conexión a MySQL establecida.';
    } catch (Throwable) {
        // El detalle del error queda en storage/logs/laravel.log, no en la respuesta.
    }

    return response()->json([
        'status' => $database['connected'] ? 'ok' : 'error',
        'service' => config('app.name').' API',
        'timestamp' => now()->toIso8601String(),
        'database' => $database,
    ], $database['connected'] ? 200 : 503);
});

/*
|--------------------------------------------------------------------------
| Autenticación (Sanctum SPA con cookies de sesión)
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:register');

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    /*
    |--------------------------------------------------------------------------
    | Compañeros y código de compañero
    |--------------------------------------------------------------------------
    */

    Route::get('/companions', [CompanionController::class, 'index']);
    Route::post('/companions', [CompanionController::class, 'store'])
        ->middleware('throttle:companions');
    Route::delete('/companions/{companion}', [CompanionController::class, 'destroy']);

    Route::post('/friend-code/regenerate', FriendCodeController::class);

    /*
    |--------------------------------------------------------------------------
    | Proyectos, miembros y tareas
    |--------------------------------------------------------------------------
    */

    Route::apiResource('projects', ProjectController::class);

    Route::post('projects/{project}/members', [ProjectMemberController::class, 'store']);
    Route::delete('projects/{project}/members/{member}', [ProjectMemberController::class, 'destroy'])
        ->scopeBindings();

    Route::apiResource('projects.tasks', TaskController::class)->scoped();

    // Arrastrar y soltar en el tablero: cambia estado y posición y devuelve el tablero normalizado.
    Route::patch('projects/{project}/tasks/{task}/move', [TaskController::class, 'move'])
        ->scopeBindings()
        ->name('projects.tasks.move');
});
