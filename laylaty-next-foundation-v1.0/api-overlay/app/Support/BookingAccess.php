<?php
namespace App\Support;

use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;

class BookingAccess
{
    public static function canViewBranch(User $user, Store $store, int $branchId): bool
    {
        if ((int) $store->owner_id === (int) $user->id) return true;
        return StoreStaff::where('store_id', $store->id)->where('user_id', $user->id)
            ->where('active', true)->where('branch_id', $branchId)->exists();
    }

    public static function canSchedule(User $user, Store $store, int $branchId): bool
    {
        if ((int) $store->owner_id === (int) $user->id) return true;
        return StoreStaff::where('store_id', $store->id)->where('user_id', $user->id)
            ->where('active', true)->where('branch_id', $branchId)
            ->whereIn('role', ['manager', 'scheduler'])->exists();
    }

    public static function employeeNumber(User $user, Store $store): string
    {
        if ((int) $store->owner_id === (int) $user->id) return 'OWN-'.$user->id;
        $number = StoreStaff::where('store_id', $store->id)->where('user_id', $user->id)
            ->where('active', true)->value('employee_number');
        return $number ?? 'UNKNOWN';
    }
}
