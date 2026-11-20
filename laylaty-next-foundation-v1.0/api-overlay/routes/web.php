<?php

use App\Http\Controllers\Auth\SessionController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [SessionController::class, 'register'])->middleware(['guest', 'throttle:6,1']);
Route::post('/auth/login', [SessionController::class, 'login'])->middleware(['guest', 'throttle:8,1']);
Route::post('/auth/logout', [SessionController::class, 'logout'])->middleware('auth');
