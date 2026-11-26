<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\AppointmentBooking;
use App\Models\AppointmentAuditLog;
use App\Models\Event;
use App\Models\ServiceRequest;
use App\Models\Store;
use App\Support\EventAccess;
use App\Support\StoreAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceRequestController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        return response()->json(ServiceRequest::query()->where('customer_id', $request->user()->id)
            ->with(['store:id,name,slug', 'catalogItem:id,name', 'event:id,title'])
            ->orderByDesc('id')->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_request_id' => ['required', 'uuid'],
            'event_id' => ['required', 'integer', Rule::exists('events', 'id')],
            'catalog_item_id' => ['required', 'integer', Rule::exists('catalog_items', 'id')],
            'event_task_id' => ['nullable', 'integer', Rule::exists('event_tasks', 'id')],
            'requested_date' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $user = $request->user();
        $event = Event::findOrFail($data['event_id']);
        // Only the event owner can create a commercial request on behalf of the event.
        abort_unless(EventAccess::canManage($user, $event), 404);
        $existing = ServiceRequest::query()->where('customer_id', $user->id)
            ->where('client_request_id', $data['client_request_id'])->first();
        if ($existing) return $this->repeatResponse($existing, $data);
        $item = CatalogItem::query()->with('store.activity')->findOrFail($data['catalog_item_id']);
        abort_unless($item->active && $item->store->status === 'approved', 404);
        // Halls must be managed by the existing Laylaty hall booking engine.
        abort_if($item->store->activity->kind === 'hall', 422, 'حجوزات القاعات تتم عبر نظام ليلتي الخاص بالقاعات.');
        if (!empty($data['event_task_id'])) {
            $task = $event->tasks()->whereKey($data['event_task_id'])->firstOrFail();
            if ($task->activity_id && (int) $task->activity_id !== (int) $item->store->activity_id) {
                throw ValidationException::withMessages(['event_task_id' => ['هذه المهمة مرتبطة بنشاط آخر.']]);
            }
        }

        try {
            $created = ServiceRequest::create([
                'customer_id' => $user->id,
                'client_request_id' => $data['client_request_id'],
                'event_id' => $event->id,
                'event_task_id' => $data['event_task_id'] ?? null,
                'store_id' => $item->store_id,
                'catalog_item_id' => $item->id,
                'requested_date' => $data['requested_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'indicative_price' => $item->indicative_price,
                'status' => 'new',
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // A simultaneous retry with the same key is resolved to the original request.
            $created = ServiceRequest::query()->where('customer_id', $user->id)
                ->where('client_request_id', $data['client_request_id'])->firstOrFail();
            return $this->repeatResponse($created, $data);
        }
        return response()->json($created, 201);
    }

    private function repeatResponse(ServiceRequest $existing, array $data): JsonResponse
    {
        // Reusing an idempotency key with different order parameters must not silently return an unrelated request.
        if ((int) $existing->event_id !== (int) $data['event_id'] ||
            (int) $existing->catalog_item_id !== (int) $data['catalog_item_id'] ||
            (int) ($existing->event_task_id ?? 0) !== (int) ($data['event_task_id'] ?? 0) ||
            ($existing->requested_date?->toDateString() ?? null) !== ($data['requested_date'] ?? null) ||
            ($existing->notes ?? null) !== ($data['notes'] ?? null)) {
            abort(409, 'مفتاح الطلب مستخدم مسبقًا لطلب مختلف.');
        }
        return response()->json($existing, 200);
    }

    public function cancel(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        abort_unless((int) $serviceRequest->customer_id === (int) $request->user()->id, 404);
        DB::transaction(function () use ($serviceRequest, $request): void {
            $locked = ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['new', 'confirmed'], true), 409);
            $locked->update(['status' => 'cancelled']);
            // Cancel the confirmed appointment in the same transaction, releasing its resource.
            $booking = AppointmentBooking::where('service_request_id', $locked->id)
                ->lockForUpdate()->first();
            if ($booking && $booking->status === 'confirmed') {
                $booking->update(['status' => 'cancelled', 'updated_by' => $request->user()->id]);
                AppointmentAuditLog::create([
                    'appointment_booking_id' => $booking->id, 'store_id' => $booking->store_id,
                    'actor_id' => $request->user()->id,
                    'employee_number' => 'CUSTOMER', 'action' => 'customer_cancelled',
                    'from_status' => 'confirmed', 'to_status' => 'cancelled',
                ]);
            }
            $this->reopenOwnTaskIfNeeded($locked);
        });
        return response()->json(['ok' => true]);
    }

    public function byStore(Request $request, Store $store): JsonResponse
    {
        abort_unless(StoreAccess::canView($request->user(), $store), 404);
        return response()->json($store->serviceRequests()->with([
            'catalogItem:id,name', 'event:id,title,event_date',
        ])->orderByDesc('id')->paginate(30));
    }

    public function status(Request $request, Store $store, ServiceRequest $serviceRequest): JsonResponse
    {
        abort_unless(StoreAccess::canManage($request->user(), $store), 404);
        abort_unless((int) $serviceRequest->store_id === (int) $store->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(['confirmed', 'in_progress', 'completed', 'declined'])]]);
        $updated = DB::transaction(function () use ($serviceRequest, $data): ServiceRequest {
            $locked = ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
            $valid = [
                'new' => ['confirmed', 'declined'],
                'confirmed' => ['in_progress'],
                'in_progress' => ['completed'],
            ];
            abort_unless(in_array($data['status'], $valid[$locked->status] ?? [], true), 409);
            $updates = ['status' => $data['status']];
            if ($data['status'] === 'confirmed') $updates['confirmed_at'] = now();
            if ($data['status'] === 'completed') $updates['completed_at'] = now();
            $locked->update($updates);
            // Task completion reflects a confirmed vendor assignment, not a payment transaction.
            if ($data['status'] === 'confirmed' && $locked->event_task_id) {
                $task = $locked->task()->lockForUpdate()->first();
                if ($task && $task->status !== 'completed') {
                    $task->update(['status' => 'completed', 'completed_by_request_id' => $locked->id]);
                }
            }
            return $locked;
        });
        return response()->json($updated);
    }

    private function reopenOwnTaskIfNeeded(ServiceRequest $request): void
    {
        if (!$request->event_task_id) return;
        $task = $request->task()->lockForUpdate()->first();
        if ($task && (int) $task->completed_by_request_id === (int) $request->id) {
            // A second accepted request may cover the same task; do not mark it pending.
            $replacement = ServiceRequest::query()
                ->where('event_task_id', $task->id)->where('id', '!=', $request->id)
                ->whereIn('status', ['confirmed', 'in_progress', 'completed'])->first();
            $task->update($replacement
                ? ['status' => 'completed', 'completed_by_request_id' => $replacement->id]
                : ['status' => 'pending', 'completed_by_request_id' => null]);
        }
    }
}
