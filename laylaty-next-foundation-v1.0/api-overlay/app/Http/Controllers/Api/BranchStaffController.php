<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppointmentBooking;
use App\Models\BookingResource;
use App\Models\Store;
use App\Models\StoreBranch;
use App\Models\StoreStaff;
use App\Models\StoreStaffInvitation;
use App\Models\User;
use App\Support\BookingAccess;
use App\Support\StoreAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BranchStaffController extends Controller
{
    private function owner(Request $request, Store $store): void
    {
        abort_unless((int) $request->user()->id === (int) $store->owner_id, 404);
        abort_if($store->activity()->where('kind', 'hall')->exists(), 422, 'القاعات لها برنامج مستقل.');
    }

    public function branches(Request $request, Store $store): JsonResponse
    {
        abort_unless(StoreAccess::canView($request->user(), $store), 404);
        $query = StoreBranch::where('store_id', $store->id);
        if ((int) $request->user()->id !== (int) $store->owner_id) {
            $assigned = StoreStaff::where('store_id', $store->id)->where('user_id', $request->user()->id)
                ->where('active', true)->value('branch_id');
            $query->where('id', $assigned ?? 0);
        }
        return response()->json($query->orderBy('id')->get());
    }

    public function createBranch(Request $request, Store $store): JsonResponse
    {
        $this->owner($request, $store);
        $data = $request->validate([
            'name' => ['required','string','min:2','max:120'],
            'city' => ['nullable','string','max:120'],
        ]);
        return response()->json($store->branches()->create($data + ['active' => true]), 201);
    }

    public function updateBranch(Request $request, Store $store, StoreBranch $branch): JsonResponse
    {
        $this->owner($request, $store);
        abort_unless((int) $branch->store_id === (int) $store->id, 404);
        $data = $request->validate([
            'name' => ['sometimes','required','string','min:2','max:120'],
            'city' => ['sometimes','nullable','string','max:120'],
            'active' => ['sometimes','boolean'],
        ]);
        if (array_key_exists('active', $data) && !$data['active']) {
            $hasBookings = AppointmentBooking::where('branch_id', $branch->id)
                ->where('store_id', $store->id)->where('status', 'confirmed')
                ->where('end_at', '>', now())->exists();
            abort_if($hasBookings, 409, 'الفرع مرتبط بحجوزات مستقبلية مؤكدة.');
        }
        $branch->update($data);
        return response()->json($branch);
    }

    public function staff(Request $request, Store $store): JsonResponse
    {
        $this->owner($request, $store);
        return response()->json(StoreStaff::where('store_id', $store->id)
            ->with('user:id,name,membership_number')->orderBy('id')->get());
    }

    public function invite(Request $request, Store $store): JsonResponse
    {
        $this->owner($request, $store);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'membership_number' => ['required','string','max:24'],
            'role' => ['required', Rule::in(['manager','scheduler','employee'])],
            'employee_number' => ['required','string','regex:/^[A-Za-z0-9-]{2,30}$/'],
        ]);
        $branch = StoreBranch::where('store_id', $store->id)->where('active', true)->findOrFail($data['branch_id']);
        $user = User::where('membership_number', $data['membership_number'])->first();
        abort_unless($user && (int) $user->id !== (int) $store->owner_id, 404);
        abort_if(StoreStaff::where('store_id', $store->id)->where('user_id', $user->id)->exists(), 409);
        abort_if(StoreStaff::where('store_id', $store->id)->where('employee_number', $data['employee_number'])->exists(), 409);
        abort_if(StoreStaffInvitation::where('store_id', $store->id)->where('employee_number', $data['employee_number'])
            ->where('status', 'pending')->exists(), 409);
        $existing = StoreStaffInvitation::where('store_id', $store->id)->where('invited_user_id', $user->id)->first();
        abort_if($existing && $existing->status === 'pending', 409);
        if ($existing) {
            $existing->update([
                'branch_id' => $branch->id, 'role' => $data['role'],
                'employee_number' => $data['employee_number'], 'invited_by' => $request->user()->id,
                'status' => 'pending',
            ]);
            $invitation = $existing;
        } else {
            $invitation = StoreStaffInvitation::create([
                'store_id' => $store->id, 'branch_id' => $branch->id,
                'invited_user_id' => $user->id, 'invited_by' => $request->user()->id,
                'role' => $data['role'], 'employee_number' => $data['employee_number'],
            ]);
        }
        // Do not reveal another user's email or phone to the merchant.
        return response()->json($invitation->only(['id','branch_id','role','employee_number','status']), 201);
    }

    public function invitations(Request $request): JsonResponse
    {
        return response()->json(StoreStaffInvitation::where('invited_user_id', $request->user()->id)
            ->where('status', 'pending')->with('store:id,name', 'branch:id,name')->orderByDesc('id')->get());
    }

    public function accept(Request $request, StoreStaffInvitation $invitation): JsonResponse
    {
        abort_unless((int) $invitation->invited_user_id === (int) $request->user()->id, 404);
        $staff = DB::transaction(function () use ($invitation): StoreStaff {
            $locked = StoreStaffInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 409);
            $branch = StoreBranch::where('store_id', $locked->store_id)->whereKey($locked->branch_id)->firstOrFail();
            abort_unless($branch->active, 409);
            abort_if(StoreStaff::where('store_id', $locked->store_id)->where('user_id', $locked->invited_user_id)->exists(), 409);
            abort_if(StoreStaff::where('store_id', $locked->store_id)->where('employee_number', $locked->employee_number)->exists(), 409);
            $staff = StoreStaff::create([
                'store_id' => $locked->store_id, 'branch_id' => $locked->branch_id,
                'user_id' => $locked->invited_user_id, 'role' => $locked->role,
                'employee_number' => $locked->employee_number, 'active' => true,
            ]);
            $locked->update(['status' => 'accepted']);
            return $staff;
        });
        return response()->json($staff, 201);
    }

    public function decline(Request $request, StoreStaffInvitation $invitation): JsonResponse
    {
        abort_unless((int) $invitation->invited_user_id === (int) $request->user()->id, 404);
        abort_unless($invitation->status === 'pending', 409);
        $invitation->update(['status' => 'declined']);
        return response()->json(['ok' => true]);
    }
}
