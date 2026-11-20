<?php
namespace App\Support;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;
class StoreAccess
{
    public static function canView(User $user, Store $store): bool
    {
        return $store->owner_id === $user->id || StoreStaff::query()
            ->where('store_id', $store->id)->where('user_id', $user->id)
            ->where('active', true)->exists();
    }
    public static function canManage(User $user, Store $store): bool
    {
        return $store->owner_id === $user->id || StoreStaff::query()
            ->where('store_id', $store->id)->where('user_id', $user->id)
            ->where('active', true)->where('role', 'manager')->exists();
    }
}
