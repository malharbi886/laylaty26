<?php
namespace App\Support;
use App\Models\Event;
use App\Models\EventMember;
use App\Models\User;
class EventAccess
{
    public static function canView(User $user, Event $event): bool
    {
        return $event->owner_id === $user->id || EventMember::query()
            ->where('event_id', $event->id)->where('user_id', $user->id)->exists();
    }
    public static function canManage(User $user, Event $event): bool
    {
        return $event->owner_id === $user->id;
    }
}
