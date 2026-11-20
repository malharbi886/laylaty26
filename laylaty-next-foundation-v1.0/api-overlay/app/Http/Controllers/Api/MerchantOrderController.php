<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Store;
use App\Models\StoreItem;
use App\Models\StoreOrder;
use App\Support\StoreAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MerchantOrderController extends Controller
{
    private function assertManager(Request $request, Store $store): void
    {
        abort_unless(StoreAccess::canManage($request->user(), $store), 404);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(StoreOrder::query()->where('customer_id', $request->user()->id)
            ->with('lines')->latest('id')->paginate(20));
    }

    public function create(Request $request, Store $store): JsonResponse
    {
        abort_unless($store->status === 'approved', 404);
        abort_if($store->activity()->where('kind', 'hall')->exists(), 409, 'القاعات تستخدم الحجوزات.');
        $data = $request->validate([
            'event_id' => ['nullable','integer',Rule::exists('events', 'id')],
            'notes' => ['nullable','string','max:3000'],
            'lines' => ['required','array','min:1','max:40'],
            'lines.*.item_id' => ['required','integer','distinct'],
            'lines.*.quantity' => ['required','integer','min:1','max:1000'],
        ]);
        if (!empty($data['event_id'])) {
            abort_unless(Event::whereKey($data['event_id'])
                ->where('owner_id', $request->user()->id)->exists(), 404);
        }
        $order = DB::transaction(function () use ($request, $store, $data): StoreOrder {
            $ids = array_column($data['lines'], 'item_id');
            $items = StoreItem::query()->where('store_id', $store->id)->where('active', true)
                ->whereIn('id', $ids)->get()->keyBy('id');
            if ($items->count() !== count($ids)) {
                throw ValidationException::withMessages(['lines' => ['أحد العناصر غير موجود أو غير متاح لهذا المتجر.']]);
            }
            $totalCents = 0;
            $hasQuoteOnly = false;
            $lines = [];
            foreach ($data['lines'] as $line) {
                $item = $items->get($line['item_id']);
                $price = $item->price;
                if ($price === null) {
                    $hasQuoteOnly = true;
                } else {
                    [$whole, $fraction] = array_pad(explode('.', (string) $price, 2), 2, '0');
                    $totalCents += ((int) $whole * 100 + (int) str_pad($fraction, 2, '0')) * $line['quantity'];
                }
                $lines[] = [
                    'store_id' => $store->id, 'item_id' => $item->id,
                    'quantity' => $line['quantity'], 'item_name' => $item->name,
                    'quoted_unit_price' => $price,
                ];
            }
            if ($totalCents > 999999999999) {
                throw ValidationException::withMessages(['lines' => ['إجمالي الطلب تجاوز الحد المسموح.']]);
            }
            $quotedTotal = $hasQuoteOnly ? null : sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100);
            $order = StoreOrder::create([
                'store_id' => $store->id, 'customer_id' => $request->user()->id,
                'event_id' => $data['event_id'] ?? null,
                'notes' => $data['notes'] ?? null, 'quoted_total' => $quotedTotal,
                'status' => 'new',
            ]);
            $order->lines()->createMany($lines);
            return $order;
        });
        return response()->json($order->load('lines'), 201);
    }

    public function listForStore(Request $request, Store $store): JsonResponse
    {
        $this->assertManager($request, $store);
        return response()->json(StoreOrder::where('store_id', $store->id)
            ->with('lines')->latest('id')->paginate(20));
    }

    public function transition(Request $request, Store $store, StoreOrder $order): JsonResponse
    {
        $this->assertManager($request, $store);
        abort_unless((int) $order->store_id === (int) $store->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in([
            'confirmed','in_production','ready','delivered','cancelled',
        ])]]);
        $allowed = [
            'new' => ['confirmed','cancelled'],
            'confirmed' => ['in_production','cancelled'],
            'in_production' => ['ready'],
            'ready' => ['delivered'],
            'delivered' => [],
            'cancelled' => [],
        ];
        $updated = DB::transaction(function () use ($store, $order, $data, $allowed): StoreOrder {
            $locked = StoreOrder::where('store_id', $store->id)->lockForUpdate()->findOrFail($order->id);
            abort_unless(in_array($data['status'], $allowed[$locked->status] ?? [], true), 409);
            $locked->update(['status' => $data['status']]);
            return $locked;
        });
        return response()->json($updated);
    }
}
