<?php

use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventInvitationController;
use App\Http\Controllers\Api\EventTaskController;
use App\Http\Controllers\Api\StoreController;
use App\Http\Controllers\Api\StoreDocumentController;
use App\Http\Controllers\Api\MerchantOperationsController;
use App\Http\Controllers\Api\MerchantOrderController;
use App\Http\Controllers\Api\MerchantBookingController;
use App\Http\Controllers\Api\MerchantStaffController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/v1/activities', [StoreController::class, 'activities']);
Route::get('/v1/stores', [StoreController::class, 'index']);
Route::get('/v1/stores/{store}', [StoreController::class, 'publicShow']);
Route::get('/v1/stores/{store}/items', [MerchantOperationsController::class, 'publicItems']);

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
    Route::get('/my/stores/{store}/branches', [MerchantOperationsController::class, 'branches']);
    Route::post('/my/stores/{store}/branches', [MerchantOperationsController::class, 'createBranch']);
    Route::patch('/my/stores/{store}/branches/{branch}', [MerchantOperationsController::class, 'updateBranch']);
    Route::get('/my/stores/{store}/items', [MerchantOperationsController::class, 'items']);
    Route::post('/my/stores/{store}/items', [MerchantOperationsController::class, 'createItem']);
    Route::patch('/my/stores/{store}/items/{item}', [MerchantOperationsController::class, 'updateItem']);
    Route::get('/my/stores/{store}/staff', [MerchantStaffController::class, 'index']);
    Route::post('/my/stores/{store}/staff', [MerchantStaffController::class, 'create']);
    Route::patch('/my/stores/{store}/staff/{staff}', [MerchantStaffController::class, 'update']);
    Route::get('/my/orders', [MerchantOrderController::class, 'mine']);
    Route::post('/stores/{store}/orders', [MerchantOrderController::class, 'create']);
    Route::get('/my/stores/{store}/orders', [MerchantOrderController::class, 'listForStore']);
    Route::patch('/my/stores/{store}/orders/{order}/status', [MerchantOrderController::class, 'transition']);
    Route::get('/my/bookings', [MerchantBookingController::class, 'mine']);
    Route::post('/stores/{store}/bookings', [MerchantBookingController::class, 'create']);
    Route::get('/my/stores/{store}/bookings', [MerchantBookingController::class, 'listForStore']);
    Route::patch('/my/stores/{store}/bookings/{booking}/status', [MerchantBookingController::class, 'transition']);
    Route::get('/my/stores/{store}/documents', [StoreDocumentController::class, 'index']);
    Route::post('/my/stores/{store}/documents', [StoreDocumentController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/my/stores/{store}/documents/{document}/download', [StoreDocumentController::class, 'download']);
});
