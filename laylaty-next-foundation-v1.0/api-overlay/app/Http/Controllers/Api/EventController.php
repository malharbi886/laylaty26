<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\TaskTemplate;
use App\Support\EventAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $id = $request->user()->id;
        $events = Event::query()->where(function ($q) use ($id) {
            $q->where('owner_id', $id)->orWhereHas('members', fn ($members) => $members->where('user_id', $id));
        })->withCount('tasks')->orderByDesc('created_at')->paginate(15);

        // Collaborators can track shared tasks, but not view the owner's private budget.
        $events->through(function (Event $event) use ($id): Event {
            if ((int) $event->owner_id !== (int) $id) $event->makeHidden(['budget']);
            return $event;
        });
        return response()->json($events);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required','string','min:2','max:160'],
            'event_type' => ['required','in:wedding,engagement,graduation,birthday,other'],
            'event_date' => ['nullable','date','after_or_equal:today'],
            'city' => ['nullable','string','max:120'],
            'location_text' => ['nullable','string','max:500'],
            'budget' => ['nullable','numeric','min:0','max:999999999.99'],
        ]);
        $event = DB::transaction(function () use ($request, $data): Event {
            $event = Event::create($data + ['owner_id' => $request->user()->id, 'status' => 'planning']);
            $templates = TaskTemplate::query()->where('event_type', $data['event_type'])
                ->where('active', true)->orderBy('sort_order')->get();
            foreach ($templates as $template) {
                $date = empty($data['event_date']) ? null : CarbonImmutable::parse($data['event_date'])
                    ->subDays($template->recommended_days_before)->toDateString();
                $event->tasks()->create([
                    'title' => $template->title, 'status' => 'pending', 'priority' => 'normal',
                    'sort_order' => $template->sort_order, 'due_date' => $date,
                    'task_template_id' => $template->id, 'activity_id' => $template->activity_id,
                ]);
            }
            return $event;
        });
        return response()->json($event->loadCount('tasks'), 201);
    }

    public function show(Request $request, Event $event): JsonResponse
    {
        abort_unless(EventAccess::canView($request->user(), $event), 404);
        $event->load(['tasks.activity']);
        if ((int) $event->owner_id !== (int) $request->user()->id) $event->makeHidden(['budget']);
        return response()->json($event);
    }

    public function update(Request $request, Event $event): JsonResponse
    {
        abort_unless(EventAccess::canManage($request->user(), $event), 404);
        $data = $request->validate([
            'title' => ['sometimes','required','string','min:2','max:160'],
            'event_date' => ['sometimes','nullable','date'],
            'city' => ['sometimes','nullable','string','max:120'],
            'location_text' => ['sometimes','nullable','string','max:500'],
            'budget' => ['sometimes','nullable','numeric','min:0','max:999999999.99'],
        ]);
        $event->update($data);
        // Existing task due dates are not silently changed when event date moves.
        return response()->json($event);
    }
}
