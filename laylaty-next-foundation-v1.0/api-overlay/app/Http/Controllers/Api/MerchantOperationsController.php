<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreBranch;
use App\Models\StoreItem;
use App\Support\StoreAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MerchantOperationsController extends Controller
{
    private function authorizeStore(Request $request, Store $store, bool $manage = false): void
    {
        abort_unless($manage
            ? StoreAccess::canManage($request->user(), $store)
            : StoreAccess::canView($request->user(), $store), 404);
    }

    public function branches(Request $request, Store $store): JsonResponse
    {
        $this->authorizeStore($request, $store);
        return response()->json(StoreBranch::where('store_id', $store->id)->orderBy('id')->paginate(30));
    }

    public function createBranch(Request $request, Store $store): JsonResponse
    {
        $this->authorizeStore($request, $store, true);
        $data = $request->validate(['name' => ['required','string','min:2','max:120'],
            'city' => ['nullable','string','max:120']]);
        return response()->json(StoreBranch::create($data + ['store_id' => $store->id]), 201);
    }

    public function updateBranch(Request $request, Store $store, StoreBranch $branch): JsonResponse
    {
        $this->authorizeStore($request, $store, true);
        abort_unless((int) $branch->store_id === (int) $store->id, 404);
        $data = $request->validate([
            'name' => ['sometimes','required','string','min:2','max:120'],
            'city' => ['sometimes','nullable','string','max:120'],
            'active' => ['sometimes','boolean'],
        ]);
        $branch->update($data);
        return response()->json($branch);
    }

    public function items(Request $request, Store $store): JsonResponse
    {
        $this->authorizeStore($request, $store);
        return response()->json(StoreItem::where('store_id', $store->id)->orderBy('id')->paginate(30));
    }

    public function createItem(Request $request, Store $store): JsonResponse
    {
        $this->authorizeStore($request, $store, true);
        abort_if($store->status !== 'approved', 409, 'المتجر غير معتمد.');
        abort_if($store->activity()->where('kind', 'hall')->exists(), 409, 'القاعات تستخدم الحجوزات لا قائمة الكاشير.');
        $data = $request->validate([
            'type' => ['required', Rule::in(['product','service'])],
            'name' => ['required','string','min:2','max:160'],
            'description' => ['nullable','string','max:3000'],
            'price' => ['nullable','numeric','min:0','max:999999999.99','decimal:0,2'],
        ]);
        return response()->json(StoreItem::create($data + ['store_id' => $store->id]), 201);
    }

    public function updateItem(Request $request, Store $store, StoreItem $item): JsonResponse
    {
        $this->authorizeStore($request, $store, true);
        abort_unless((int) $item->store_id === (int) $store->id, 404);
        $data = $request->validate([
            'type' => ['sometimes', Rule::in(['product','service'])],
            'name' => ['sometimes','required','string','min:2','max:160'],
            'description' => ['sometimes','nullable','string','max:3000'],
            'price' => ['sometimes','nullable','numeric','min:0','max:999999999.99','decimal:0,2'],
            'active' => ['sometimes','boolean'],
        ]);
        $item->update($data);
        return response()->json($item);
    }

    public function publicItems(Store $store): JsonResponse
    {
        abort_unless($store->status === 'approved', 404);
        return response()->json(StoreItem::query()->where('store_id', $store->id)
            ->where('active', true)->select(['id','type','name','description','price'])
            ->orderBy('id')->paginate(30));
    }
}
