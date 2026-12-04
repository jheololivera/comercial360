<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RequireActiveSession;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/health', fn () => response()->json(['status' => 'ok']))
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class);

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum', RequireActiveSession::class])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'show']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/users', [UserController::class, 'index'])->can('viewAny', User::class);
    Route::post('/users', [UserController::class, 'store'])->can('create', User::class);
    Route::patch('/users/{user}', [UserController::class, 'update'])->can('update', 'user');
});
