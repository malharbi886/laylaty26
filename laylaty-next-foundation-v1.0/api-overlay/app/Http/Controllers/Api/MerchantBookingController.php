<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Store;
use App\Models\StoreBooking;
use App\Models\StoreBranch;
use App\Support\StoreAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MerchantBookingController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        return response()->json(StoreBooking::where('customer_id', $request->user()->id)->latest('id')->paginate(20));
    }

    public function create(Request $request, Store $store): JsonResponse
    {
        abort_unless($store->status === 'approved', 404);
        $data = $request->validate([
            'event_id' => ['nullable','integer',Rule::exists('events','id')],
            'branch_id' => ['nullable','integer'],
            'starts_at' => ['required','date','after:now'],
            'ends_at' => ['required','date','after:starts_at'],
            'notes' => ['nullable','string','max:3000'],
        ]);
        if (!empty($data['event_id'])) {
            abort_unless(Event::whereKey($data['event_id'])
                ->where('owner_id', $request->user()->id)->exists(), 404);
        }
        if (!empty($data['branch_id'])) {
            abort_unless(StoreBranch::where('store_id', $store->id)
                ->where('active', true)->whereKey($data['branch_id'])->exists(), 422);
        }
        return response()->json(StoreBooking::create([
            'store_id' => $store->id, 'customer_id' => $request->user()->id,
            'event_id' => $data['event_id'] ?? null, 'branch_id' => $data['branch_id'] ?? null,
            'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'],
            'notes' => $data['notes'] ?? null, 'status' => 'requested',
        ]), 201);
    }

    public function listForStore(Request $request, Store $store): JsonResponse
    {
        abort_unless(StoreAccess::canManage($request->user(), $store), 404);
        return response()->json(StoreBooking::where('store_id', $store->id)->latest('id')->paginate(20));
    }

    public function transition(Request $request, Store $store, StoreBooking $booking): JsonResponse
    {
        abort_unless(StoreAccess::canManage($request->user(), $store), 404);
        abort_unless((int) $booking->store_id === (int) $store->id, 404);
        $data = $request->validate(['status' => ['required',Rule::in(['confirmed','cancelled','completed'])]]);
        $booking = DB::transaction(function () use ($store, $booking, $data): StoreBooking {
            // Lock the store to serialize all confirmations, including requests without a branch.
            Store::whereKey($store->id)->lockForUpdate()->firstOrFail();
            $current = StoreBooking::where('store_id', $store->id)->lockForUpdate()->findOrFail($booking->id);
            $allowed = ['requested' => ['confirmed','cancelled'], 'confirmed' => ['completed','cancelled']];
            abort_unless(in_array($data['status'], $allowed[$current->status] ?? [], true), 409);
            if ($data['status'] === 'confirmed') {
                $conflict = StoreBooking::where('store_id', $store->id)
                    ->where('status', 'confirmed')->whereKeyNot($current->id)
                    ->where('branch_id', $current->branch_id)
                    ->where('starts_at', '<', $current->ends_at)
                    ->where('ends_at', '>', $current->starts_at)->exists();
                abort_if($conflict, 409, 'هذا الموعد محجوز بالفعل.');
            }
            $current->update(['status' => $data['status']]);
            return $current;
        });
        return response()->json($booking);
    }
}
