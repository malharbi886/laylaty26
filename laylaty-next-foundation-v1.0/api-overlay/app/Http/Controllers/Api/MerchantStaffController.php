<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreBranch;
use App\Models\StoreStaff;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MerchantStaffController extends Controller
{
    private function ownerOnly(Request $request, Store $store): void
    {
        abort_unless((int) $store->owner_id === (int) $request->user()->id, 404);
    }

    public function index(Request $request, Store $store): JsonResponse
    {
        $this->ownerOnly($request, $store);
        return response()->json(StoreStaff::where('store_id', $store->id)
            ->select(['id','store_id','branch_id','user_id','role','active'])->paginate(30));
    }

    public function create(Request $request, Store $store): JsonResponse
    {
        $this->ownerOnly($request, $store);
        $data = $request->validate([
            'membership_number' => ['required','string','max:24'],
            'branch_id' => ['nullable','integer'],
            'role' => ['required', Rule::in(['manager','employee'])],
        ]);
        $member = User::where('membership_number', $data['membership_number'])->first();
        if (!$member || (int) $member->id === (int) $store->owner_id) {
            throw ValidationException::withMessages(['membership_number' => ['رقم عضوية غير صالح.']]);
        }
        if (!empty($data['branch_id'])) {
            abort_unless(StoreBranch::where('store_id', $store->id)->whereKey($data['branch_id'])->exists(), 422);
        }
        if (StoreStaff::where('store_id', $store->id)->where('user_id', $member->id)->exists()) {
            throw ValidationException::withMessages(['membership_number' => ['هذا العضو مرتبط بالمتجر.']]);
        }
        return response()->json(StoreStaff::create([
            'store_id' => $store->id,'branch_id' => $data['branch_id'] ?? null,
            'user_id' => $member->id,'role' => $data['role'],'active' => true,
        ]), 201);
    }

    public function update(Request $request, Store $store, StoreStaff $staff): JsonResponse
    {
        $this->ownerOnly($request, $store);
        abort_unless((int) $staff->store_id === (int) $store->id, 404);
        $data = $request->validate([
            'role' => ['sometimes', Rule::in(['manager','employee'])],
            'branch_id' => ['sometimes','nullable','integer'],
            'active' => ['sometimes','boolean'],
        ]);
        if (!empty($data['branch_id'])) {
            abort_unless(StoreBranch::where('store_id', $store->id)->whereKey($data['branch_id'])->exists(), 422);
        }
        $staff->update($data);
        return response()->json($staff);
    }
}
