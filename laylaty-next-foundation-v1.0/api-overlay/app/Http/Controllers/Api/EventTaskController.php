<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventTask;
use App\Support\EventAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class EventTaskController extends Controller
{
    public function store(Request $request, Event $event): JsonResponse
    {
        abort_unless(EventAccess::canManage($request->user(), $event), 404);
        $data = $request->validate([
            'title' => ['required','string','min:2','max:180'],
            'due_date' => ['nullable','date'],
            'priority' => ['sometimes','in:normal,high'],
            'activity_id' => ['sometimes','nullable','integer',Rule::exists('activities','id')],
        ]);
        $task = $event->tasks()->create($data + ['status' => 'pending', 'sort_order' => ((int) $event->tasks()->max('sort_order')) + 1]);
        return response()->json($task, 201);
    }
    public function update(Request $request, Event $event, EventTask $task): JsonResponse
    {
        abort_unless(EventAccess::canManage($request->user(), $event), 404);
        abort_unless((int) $task->event_id === (int) $event->id, 404);
        $data = $request->validate([
            'title' => ['sometimes','required','string','min:2','max:180'],
            'status' => ['sometimes','in:pending,in_progress,completed'],
            'priority' => ['sometimes','in:normal,high'],
            'due_date' => ['sometimes','nullable','date'],
        ]);
        // Manual changes supersede the automatic completion linkage.
        if (array_key_exists('status', $data)) $data['completed_by_request_id'] = null;
        $task->update($data);
        return response()->json($task);
    }

    public function reorder(Request $request, Event $event): JsonResponse
    {
        abort_unless(EventAccess::canManage($request->user(), $event), 404);
        $data = $request->validate([
            'task_ids' => ['required','array','max:200'],
            'task_ids.*' => ['required','integer','distinct','min:1'],
        ]);
        DB::transaction(function () use ($event, $data): void {
            $existing = $event->tasks()->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $submitted = array_map('intval', $data['task_ids']);
            $sortedExisting = $existing;
            $sortedSubmitted = $submitted;
            sort($sortedExisting); sort($sortedSubmitted);
            if ($sortedExisting !== $sortedSubmitted) {
                throw ValidationException::withMessages(['task_ids' => ['قائمة المهام لا تطابق مهام المناسبة.']]);
            }
            foreach ($submitted as $index => $id) {
                // Scope by event in every update, even after checking IDs.
                $event->tasks()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });
        return response()->json(['ok' => true]);
    }
}
