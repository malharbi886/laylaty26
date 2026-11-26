<?php

use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\BranchStaffController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\ServiceRequestController;
use App\Http\Controllers\Api\EventInvitationController;
use App\Http\Controllers\Api\EventTaskController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\StoreDocumentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/v1/activities', [StoreController::class, 'activities']);
Route::get('/v1/stores', [StoreController::class, 'index']);
Route::get('/v1/stores/{slug}', [CatalogController::class, 'publicStore'])->where('slug', '[a-z0-9-]+');

Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('v1')->group(function (): void {
    // Branch/staff onboarding and branch-scoped appointment engine (no hall bookings).
    Route::get('/my/staff-invitations', [BranchStaffController::class, 'invitations']);
    Route::post('/my/staff-invitations/{invitation}/accept', [BranchStaffController::class, 'accept']);
    Route::post('/my/staff-invitations/{invitation}/decline', [BranchStaffController::class, 'decline']);
    Route::get('/my/stores/{store}/branches', [BranchStaffController::class, 'branches']);
    Route::post('/my/stores/{store}/branches', [BranchStaffController::class, 'createBranch']);
    Route::patch('/my/stores/{store}/branches/{branch}', [BranchStaffController::class, 'updateBranch']);
    Route::get('/my/stores/{store}/staff', [BranchStaffController::class, 'staff']);
    Route::post('/my/stores/{store}/staff/invitations', [BranchStaffController::class, 'invite'])->middleware('throttle:10,1');
    Route::get('/my/stores/{store}/resources', [AppointmentController::class, 'resources']);
    Route::post('/my/stores/{store}/resources', [AppointmentController::class, 'createResource']);
    Route::patch('/my/stores/{store}/resources/{resource}', [AppointmentController::class, 'updateResource']);
    Route::get('/my/stores/{store}/bookings', [AppointmentController::class, 'index']);
    Route::get('/my/stores/{store}/occupied', [AppointmentController::class, 'occupied']);
    Route::post('/my/stores/{store}/bookings', [AppointmentController::class, 'create']);
    Route::patch('/my/stores/{store}/bookings/{booking}/reschedule', [AppointmentController::class, 'reschedule']);
    Route::patch('/my/stores/{store}/bookings/{booking}/status', [AppointmentController::class, 'status']);
    Route::get('/my/bookings', [AppointmentController::class, 'mine']);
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
    Route::get('/requests', [ServiceRequestController::class, 'mine']);
    Route::post('/requests', [ServiceRequestController::class, 'store'])->middleware('throttle:20,1');
    Route::patch('/requests/{serviceRequest}/cancel', [ServiceRequestController::class, 'cancel']);
    Route::get('/my/stores', [StoreController::class, 'mine']);
    Route::post('/my/stores', [StoreController::class, 'store']);
    Route::get('/my/stores/{store}', [StoreController::class, 'showMine']);
    Route::get('/my/stores/{store}/catalog', [CatalogController::class, 'index']);
    Route::post('/my/stores/{store}/catalog', [CatalogController::class, 'store']);
    Route::patch('/my/stores/{store}/catalog/{item}', [CatalogController::class, 'update']);
    Route::get('/my/stores/{store}/requests', [ServiceRequestController::class, 'byStore']);
    Route::patch('/my/stores/{store}/requests/{serviceRequest}/status', [ServiceRequestController::class, 'status']);
    Route::get('/my/stores/{store}/documents', [StoreDocumentController::class, 'index']);
    Route::post('/my/stores/{store}/documents', [StoreDocumentController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/my/stores/{store}/documents/{document}/download', [StoreDocumentController::class, 'download']);
});
