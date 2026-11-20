<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Support\StoreAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StoreController extends Controller
{
    public function activities(): JsonResponse
    {
        return response()->json(Activity::query()->orderBy('id')->get());
    }
    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'activity' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/'],
            'q' => ['sometimes', 'string', 'min:2', 'max:80'],
        ]);
        $stores = Store::query()->where('status', 'approved')->with('activity');
        if (isset($filter['activity'])) {
            $stores->whereHas('activity', fn ($q) => $q->where('slug', $filter['activity']));
        }
        if (!empty($filter['q'])) {
            $stores->where(function ($query) use ($filter): void {
                $query->where('name', 'like', '%'.$filter['q'].'%')
                    ->orWhere('description', 'like', '%'.$filter['q'].'%');
            });
        }
        return response()->json($stores->orderByDesc('id')->paginate(15));
    }
    public function mine(Request $request): JsonResponse
    {
        $id = $request->user()->id;
        return response()->json(Store::query()->where(function ($q) use ($id) {
            $q->where('owner_id', $id)->orWhereHas('staff', fn ($s) => $s->where('user_id', $id)->where('active', true));
        })->with('activity')->orderByDesc('id')->paginate(15));
    }
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'activity_id' => ['required','integer',Rule::exists('activities', 'id')],
            'name' => ['required','string','min:2','max:160'],
            'slug' => ['required','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/','max:100','unique:stores,slug'],
            'description' => ['nullable','string','max:3000'],
        ]);
        $store = Store::create($data + ['owner_id' => $request->user()->id, 'status' => 'pending']);
        return response()->json($store->load('activity'), 201);
    }
    public function showMine(Request $request, Store $store): JsonResponse
    {
        abort_unless(StoreAccess::canView($request->user(), $store), 404);
        return response()->json($store->load('activity'));
    }
}
