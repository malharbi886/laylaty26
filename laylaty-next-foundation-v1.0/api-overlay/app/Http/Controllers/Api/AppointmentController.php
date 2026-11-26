<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppointmentAuditLog;
use App\Models\AppointmentBooking;
use App\Models\BookingResource;
use App\Models\ServiceRequest;
use App\Models\Store;
use App\Models\StoreBranch;
use App\Support\BookingAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    private const ZONE = 'Asia/Riyadh';

    private function noHalls(Store $store): void
    {
        abort_if($store->activity()->where('kind', 'hall')->exists(), 422,
            'القاعات تعمل من خلال برنامج مستقل.');
    }

    private function branch(Store $store, int $branchId): StoreBranch
    {
        return StoreBranch::where('store_id', $store->id)->findOrFail($branchId);
    }

    public function resources(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate(['branch_id' => ['required','integer']]);
        $branch = $this->branch($store, (int) $data['branch_id']);
        abort_unless(BookingAccess::canViewBranch($request->user(), $store, $branch->id), 404);
        return response()->json(BookingResource::where('store_id', $store->id)
            ->where('branch_id', $branch->id)->orderBy('id')->get());
    }

    public function createResource(Request $request, Store $store): JsonResponse
    {
        $this->noHalls($store);
        $data = $request->validate([
            'branch_id' => ['required','integer'],
            'name' => ['required','string','min:2','max:120'],
            'kind' => ['required', Rule::in(['staff_slot','room','equipment','service_slot'])],
        ]);
        $branch = $this->branch($store, (int) $data['branch_id']);
        abort_unless($branch->active, 409);
        abort_unless(BookingAccess::canSchedule($request->user(), $store, $branch->id), 404);
        return response()->json(BookingResource::create($data + ['store_id' => $store->id, 'active' => true]), 201);
    }

    public function updateResource(Request $request, Store $store, BookingResource $resource): JsonResponse
    {
        $this->noHalls($store);
        abort_unless((int) $resource->store_id === (int) $store->id, 404);
        abort_unless(BookingAccess::canSchedule($request->user(), $store, $resource->branch_id), 404);
        $data = $request->validate([
            'name' => ['sometimes','required','string','min:2','max:120'],
            'active' => ['sometimes','boolean'],
        ]);
        if (array_key_exists('active', $data) && !$data['active']) {
            abort_if($resource->bookings()->where('status', 'confirmed')
                ->where('end_at', '>', now())->exists(), 409, 'المورد لديه حجوزات مستقبلية.');
        }
        $resource->update($data);
        return response()->json($resource);
    }

    // Both endpoints return bookings, not promises of general business opening hours.
    public function index(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required','integer'], 'date' => ['required','date_format:Y-m-d'],
        ]);
        $branch = $this->branch($store, (int) $data['branch_id']);
        abort_unless(BookingAccess::canViewBranch($request->user(), $store, $branch->id), 404);
        [$from, $to] = $this->dayBounds($data['date']);
        return response()->json(AppointmentBooking::query()
            ->where('store_id', $store->id)->where('branch_id', $branch->id)
            ->where('start_at', '<', $to)->where('end_at', '>', $from)
            ->with(['resource:id,name', 'serviceRequest:id,event_id,catalog_item_id'])
            ->orderBy('start_at')->limit(200)->get());
    }

    public function occupied(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'booking_resource_id' => ['required','integer'], 'date' => ['required','date_format:Y-m-d'],
        ]);
        $resource = BookingResource::where('store_id', $store->id)->findOrFail($data['booking_resource_id']);
        abort_unless(BookingAccess::canViewBranch($request->user(), $store, $resource->branch_id), 404);
        [$from, $to] = $this->dayBounds($data['date']);
        $bookings = AppointmentBooking::where('booking_resource_id', $resource->id)
            ->where('status', 'confirmed')->where('start_at', '<', $to)->where('end_at', '>', $from)
            ->orderBy('start_at')->get(['id','start_at','end_at']);
        return response()->json(['timezone' => self::ZONE, 'occupied' => $bookings,
            'note' => 'هذه المواعيد مشغولة فقط؛ لا تؤكد ساعات العمل أو توفر الموظف.']);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(AppointmentBooking::query()
            ->where('customer_id', $request->user()->id)
            ->with('resource:id,name', 'branch:id,name')->orderByDesc('start_at')->paginate(20));
    }

    public function create(Request $request, Store $store): JsonResponse
    {
        $this->noHalls($store);
        abort_unless($store->status === 'approved', 409, 'المتجر لم يعتمد بعد.');
        $data = $request->validate([
            'service_request_id' => ['required','integer'],
            'booking_resource_id' => ['required','integer'],
            'date' => ['required','date_format:Y-m-d'],
            'start_time' => ['required','date_format:H:i'],
            'end_time' => ['required','date_format:H:i'],
        ]);
        [$start, $end] = $this->window($data);
        // Resource row lock serializes overlapping writes on InnoDB even for different requests.
        $booking = DB::transaction(function () use ($request, $store, $data, $start, $end): AppointmentBooking {
            $service = ServiceRequest::where('store_id', $store->id)->whereKey($data['service_request_id'])
                ->lockForUpdate()->firstOrFail();
            abort_unless(in_array($service->status, ['confirmed','in_progress'], true), 409,
                'لا يمكن جدولة طلب لم يقبله التاجر.');
            $resource = BookingResource::where('store_id', $store->id)
                ->whereKey($data['booking_resource_id'])->lockForUpdate()->firstOrFail();
            abort_unless(BookingAccess::canSchedule($request->user(), $store, $resource->branch_id), 404);
            abort_unless($resource->active && $this->branch($store, $resource->branch_id)->active, 409);
            $existing = AppointmentBooking::where('service_request_id', $service->id)->first();
            if ($existing) {
                abort_unless(
                    (int) $existing->booking_resource_id === (int) $resource->id &&
                    $existing->status === 'confirmed' &&
                    $existing->start_at->equalTo($start) && $existing->end_at->equalTo($end),
                    409, 'يوجد موعد آخر لنفس الطلب. استخدم إعادة الجدولة.'
                );
                return $existing;
            }
            $this->assertFree($resource, $start, $end);
            $created = AppointmentBooking::create([
                'store_id' => $store->id, 'branch_id' => $resource->branch_id,
                'booking_resource_id' => $resource->id, 'service_request_id' => $service->id,
                'customer_id' => $service->customer_id, 'start_at' => $start, 'end_at' => $end,
                'status' => 'confirmed', 'created_by' => $request->user()->id,
            ]);
            $this->log($created, $request, $store, 'created', null);
            return $created;
        }, 3);
        return response()->json($booking, $booking->wasRecentlyCreated ? 201 : 200);
    }

    public function reschedule(Request $request, Store $store, AppointmentBooking $booking): JsonResponse
    {
        abort_unless((int) $booking->store_id === (int) $store->id, 404);
        $data = $request->validate([
            'booking_resource_id' => ['required','integer'],
            'date' => ['required','date_format:Y-m-d'],
            'start_time' => ['required','date_format:H:i'],
            'end_time' => ['required','date_format:H:i'],
        ]);
        [$start, $end] = $this->window($data);
        $updated = DB::transaction(function () use ($request, $store, $booking, $data, $start, $end): AppointmentBooking {
            // Lock request first, to maintain a consistent order with service-request cancellation.
            $service = ServiceRequest::whereKey($booking->service_request_id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($service->status, ['confirmed','in_progress'], true), 409);
            $locked = AppointmentBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'confirmed', 409);
            abort_unless(BookingAccess::canSchedule($request->user(), $store, $locked->branch_id), 404);
            $ids = array_unique([(int) $locked->booking_resource_id, (int) $data['booking_resource_id']]);
            sort($ids); // deterministic lock ordering between simultaneous resource transfers
            $resources = BookingResource::where('store_id', $store->id)->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $resource = $resources->get((int) $data['booking_resource_id']);
            abort_unless($resource && $resource->active, 404);
            abort_unless(BookingAccess::canSchedule($request->user(), $store, $resource->branch_id), 404);
            abort_unless($this->branch($store, $resource->branch_id)->active, 409);
            $this->assertFree($resource, $start, $end, $locked->id);
            $locked->update([
                'booking_resource_id' => $resource->id, 'branch_id' => $resource->branch_id,
                'start_at' => $start, 'end_at' => $end, 'updated_by' => $request->user()->id,
            ]);
            $this->log($locked, $request, $store, 'rescheduled', 'confirmed');
            return $locked;
        }, 3);
        return response()->json($updated);
    }

    public function status(Request $request, Store $store, AppointmentBooking $booking): JsonResponse
    {
        abort_unless((int) $booking->store_id === (int) $store->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(['cancelled','completed'])]]);
        $updated = DB::transaction(function () use ($request, $store, $booking, $data): AppointmentBooking {
            $service = ServiceRequest::whereKey($booking->service_request_id)->lockForUpdate()->firstOrFail();
            $locked = AppointmentBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_unless(BookingAccess::canSchedule($request->user(), $store, $locked->branch_id), 404);
            abort_unless($locked->status === 'confirmed', 409);
            if ($data['status'] === 'completed') {
                abort_unless($service->status === 'completed', 409,
                    'يجب إكمال طلب الخدمة أولًا.');
            }
            $locked->update(['status' => $data['status'], 'updated_by' => $request->user()->id]);
            $this->log($locked, $request, $store, $data['status'], 'confirmed');
            return $locked;
        });
        return response()->json($updated);
    }

    private function assertFree(BookingResource $resource, CarbonImmutable $start, CarbonImmutable $end, ?int $except = null): void
    {
        $query = AppointmentBooking::where('booking_resource_id', $resource->id)->where('status', 'confirmed')
            ->where('start_at', '<', $end)->where('end_at', '>', $start);
        if ($except !== null) $query->where('id', '!=', $except);
        abort_if($query->exists(), 409, 'هذا الموعد محجوز بالفعل للمورد المحدد.');
    }

    private function window(array $data): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['start_time'], self::ZONE);
        $end = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['end_time'], self::ZONE);
        abort_unless($start && $end && $end->greaterThan($start)
            && $end->diffInMinutes($start, true) >= 15 && $end->diffInMinutes($start, true) <= 720,
            422, 'مدة الحجز يجب أن تكون بين 15 دقيقة و12 ساعة وخلال اليوم نفسه.');
        abort_unless($start->greaterThan(now(self::ZONE)), 422, 'تاريخ الحجز يجب أن يكون مستقبلًا.');
        return [$start->utc(), $end->utc()];
    }

    private function dayBounds(string $date): array
    {
        $from = CarbonImmutable::parse($date, self::ZONE)->startOfDay();
        return [$from->utc(), $from->addDay()->utc()];
    }

    private function log(AppointmentBooking $booking, Request $request, Store $store, string $action, ?string $before): void
    {
        AppointmentAuditLog::create([
            'appointment_booking_id' => $booking->id, 'store_id' => $store->id,
            'actor_id' => $request->user()->id,
            'employee_number' => BookingAccess::employeeNumber($request->user(), $store),
            'action' => $action, 'from_status' => $before, 'to_status' => $booking->status,
        ]);
    }
}
