<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\EventMember;
use App\Models\User;
use App\Support\EventAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventInvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = EventInvitation::query()->where('invited_user_id', $request->user()->id)
            ->where('status', 'pending')->with('event:id,title,event_type')->orderByDesc('id')->paginate(15);
        return response()->json($items);
    }
    public function store(Request $request, Event $event): JsonResponse
    {
        abort_unless(EventAccess::canManage($request->user(), $event), 404);
        $data = $request->validate(['membership_number' => ['required','string','max:24']]);
        $invitee = User::query()->where('membership_number', $data['membership_number'])->first();
        if (!$invitee || $invitee->id === $request->user()->id) {
            throw ValidationException::withMessages(['membership_number' => ['تعذر إرسال الدعوة لهذا الرقم.']]);
        }
        if (EventMember::query()->where('event_id', $event->id)->where('user_id', $invitee->id)->exists() ||
            EventInvitation::query()->where('event_id', $event->id)->where('invited_user_id', $invitee->id)->exists()) {
            throw ValidationException::withMessages(['membership_number' => ['توجد عضوية أو دعوة سابقة لهذا الرقم.']]);
        }
        $invitation = EventInvitation::create([
            'event_id' => $event->id, 'invited_user_id' => $invitee->id,
            'invited_by' => $request->user()->id, 'status' => 'pending', 'role' => 'collaborator',
        ]);
        return response()->json(['id' => $invitation->id, 'status' => 'pending'], 201);
    }
    public function accept(Request $request, EventInvitation $invitation): JsonResponse
    {
        abort_unless($invitation->invited_user_id === $request->user()->id, 404);
        DB::transaction(function () use ($invitation, $request): void {
            $locked = EventInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless($locked->status === 'pending', 409);
            EventMember::firstOrCreate(
                ['event_id' => $locked->event_id, 'user_id' => $request->user()->id], ['role' => 'collaborator']
            );
            $locked->update(['status' => 'accepted']);
        });
        return response()->json(['ok' => true]);
    }
}
