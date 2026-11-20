<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\Store;
use App\Support\StoreAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CatalogController extends Controller
{
    public function publicStore(string $slug): JsonResponse
    {
        $store = Store::query()->where('slug', $slug)->where('status', 'approved')
            ->with('activity')->firstOrFail();
        $items = $store->catalogItems()->where('active', true)
            ->orderByDesc('id')->paginate(24);
        return response()->json(['store' => $store, 'catalog' => $items]);
    }

    public function index(Request $request, Store $store): JsonResponse
    {
        abort_unless(StoreAccess::canView($request->user(), $store), 404);
        return response()->json($store->catalogItems()->orderByDesc('id')->paginate(50));
    }

    public function store(Request $request, Store $store): JsonResponse
    {
        abort_unless(StoreAccess::canManage($request->user(), $store), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'description' => ['nullable', 'string', 'max:3000'],
            'item_type' => ['required', Rule::in(['product', 'service', 'rental', 'package'])],
            'indicative_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
        ]);
        $item = $store->catalogItems()->create($data + ['active' => true]);
        return response()->json($item, 201);
    }

    public function update(Request $request, Store $store, CatalogItem $item): JsonResponse
    {
        abort_unless(StoreAccess::canManage($request->user(), $store), 404);
        abort_unless((int) $item->store_id === (int) $store->id, 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'item_type' => ['sometimes', Rule::in(['product', 'service', 'rental', 'package'])],
            'indicative_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $item->update($data);
        return response()->json($item);
    }
}
