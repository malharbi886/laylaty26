<?php

use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventInvitationController;
use App\Http\Controllers\Api\EventTaskController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\StoreDocumentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/v1/activities', [StoreController::class, 'activities']);
Route::get('/v1/stores', [StoreController::class, 'index']);

Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('v1')->group(function (): void {
    Route::get('/me', function (Request $request) {
        return $request->user()->only(['id', 'name', 'email', 'membership_number']);
    });
    Route::get('/events', [EventController::class, 'index']);
    Route::post('/events', [EventController::class, 'store']);
    Route::get('/events/{event}', [EventController::class, 'show']);
    Route::patch('/events/{event}', [EventController::class, 'update']);
    Route::post('/events/{event}/tasks', [EventTaskController::class, 'store']);
    Route::put('/events/{event}/tasks/order', [EventTaskController::class, 'reorder']);
    Route::patch('/events/{event}/tasks/{task}', [EventTaskController::class, 'update']);
    Route::post('/events/{event}/invitations', [EventInvitationController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/invitations', [EventInvitationController::class, 'index']);
    Route::post('/invitations/{invitation}/accept', [EventInvitationController::class, 'accept']);
    Route::get('/my/stores', [StoreController::class, 'mine']);
    Route::post('/my/stores', [StoreController::class, 'store']);
    Route::get('/my/stores/{store}', [StoreController::class, 'showMine']);
    Route::get('/my/stores/{store}/documents', [StoreDocumentController::class, 'index']);
    Route::post('/my/stores/{store}/documents', [StoreDocumentController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/my/stores/{store}/documents/{document}/download', [StoreDocumentController::class, 'download']);
});
