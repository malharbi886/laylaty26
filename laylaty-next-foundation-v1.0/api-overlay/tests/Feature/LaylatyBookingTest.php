<?php
namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AppointmentBooking;
use App\Models\BookingResource;
use App\Models\Event;
use App\Models\ServiceRequest;
use App\Models\Store;
use App\Models\StoreBranch;
use App\Models\StoreStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LaylatyBookingTest extends TestCase
{
    use RefreshDatabase;

    private function setupStore(string $kind = 'service'): array
    {
        $owner = User::factory()->create();
        $activity = Activity::create(['slug' => 's-'.strtolower(Str::random(12)), 'name_ar' => 'خدمات', 'kind' => $kind]);
        $store = Store::create([
            'owner_id' => $owner->id, 'activity_id' => $activity->id,
            'name' => 'متجر تجريبي', 'slug' => 'shop-'.strtolower(Str::random(12)), 'status' => 'approved',
        ]);
        $branch = StoreBranch::create(['store_id' => $store->id,'name' => 'المركز الرئيسي','city' => 'الرياض','active' => true]);
        $resource = BookingResource::create([
            'store_id' => $store->id, 'branch_id' => $branch->id,
            'name' => 'محطة الخدمة', 'kind' => 'service_slot', 'active' => true,
        ]);
        return [$owner, $store, $branch, $resource];
    }

    private function service(Store $store, string $status = 'confirmed'): ServiceRequest
    {
        $customer = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'زفاف', 'event_type' => 'wedding']);
        $item = $store->catalogItems()->create(['name'=>'خدمة تصوير', 'item_type'=>'service','active'=>true]);
        return ServiceRequest::create([
            'customer_id'=>$customer->id,'event_id'=>$event->id,'store_id'=>$store->id,
            'catalog_item_id'=>$item->id,'client_request_id'=>(string)Str::uuid(),'status'=>$status,
        ]);
    }

    private function date(): string { return now('Asia/Riyadh')->addDays(25)->format('Y-m-d'); }
    private function url(Store $store): string { return '/api/v1/my/stores/'.$store->id; }
    private function input(ServiceRequest $service, BookingResource $resource, string $start = '10:00', string $end = '11:00'): array
    {
        return [
            'service_request_id' => $service->id, 'booking_resource_id' => $resource->id,
            'date' => $this->date(), 'start_time' => $start, 'end_time' => $end,
        ];
    }

    public function test_owner_creates_branches_and_other_tenant_cannot_open_them(): void
    {
        [$owner, $store] = $this->setupStore();
        [$other] = $this->setupStore();
        $url = $this->url($store).'/branches';
        $this->actingAs($other)->getJson($url)->assertNotFound();
        $this->actingAs($other)->postJson($url, ['name' => 'فرع أجنبي'])->assertNotFound();
        $this->actingAs($owner)->postJson($url, ['name' => 'فرع جدة', 'city' => 'جدة'])
            ->assertCreated()->assertJsonPath('name', 'فرع جدة');
        $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonCount(2);
    }

    public function test_staff_invitation_requires_acceptance_and_is_branch_scoped(): void
    {
        [$owner, $store, $branch] = $this->setupStore();
        $newUser = User::factory()->create(['membership_number' => 'LY-STAFF-001']);
        $url = $this->url($store).'/staff/invitations';
        $invite = $this->actingAs($owner)->postJson($url, [
            'branch_id' => $branch->id, 'membership_number' => 'LY-STAFF-001',
            'role' => 'scheduler', 'employee_number' => 'E-104',
        ])->assertCreated();
        $this->assertDatabaseMissing('store_staff', ['store_id' => $store->id, 'user_id' => $newUser->id]);
        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/api/v1/my/staff-invitations/'.$invite->json('id').'/accept')->assertNotFound();
        $this->actingAs($newUser)->getJson('/api/v1/my/staff-invitations')->assertOk()->assertJsonCount(1);
        $this->actingAs($newUser)->postJson('/api/v1/my/staff-invitations/'.$invite->json('id').'/accept')->assertCreated();
        $this->assertDatabaseHas('store_staff', [
            'store_id' => $store->id, 'branch_id' => $branch->id,
            'employee_number' => 'E-104', 'role' => 'scheduler', 'active' => true,
        ]);
        $this->actingAs($newUser)->postJson('/api/v1/my/staff-invitations/'.$invite->json('id').'/accept')->assertStatus(409);
    }

    public function test_new_request_cannot_be_scheduled_and_other_tenant_cannot_schedule(): void
    {
        [$owner, $store, , $resource] = $this->setupStore();
        [$stranger] = $this->setupStore();
        $newService = $this->service($store, 'new');
        $url = $this->url($store).'/bookings';
        $this->actingAs($owner)->postJson($url, $this->input($newService, $resource))->assertStatus(409);
        $newService->update(['status' => 'confirmed']);
        $this->actingAs($stranger)->postJson($url, $this->input($newService, $resource))->assertNotFound();
        $this->assertDatabaseCount('appointment_bookings', 0);
    }

    public function test_booking_prevents_overlaps_but_allows_adjacent_windows(): void
    {
        [$owner, $store, , $resource] = $this->setupStore();
        $a = $this->service($store); $b = $this->service($store); $c = $this->service($store);
        $url = $this->url($store).'/bookings';
        $this->actingAs($owner)->postJson($url, $this->input($a, $resource))->assertCreated();
        $this->actingAs($owner)->postJson($url, $this->input($b, $resource, '10:30', '11:30'))->assertStatus(409);
        $this->actingAs($owner)->postJson($url, $this->input($c, $resource, '11:00', '12:00'))->assertCreated();
        $this->assertDatabaseCount('appointment_bookings', 2);
    }

    public function test_repeat_request_is_idempotent_but_different_window_conflicts(): void
    {
        [$owner, $store, , $resource] = $this->setupStore();
        $service = $this->service($store);
        $url = $this->url($store).'/bookings';
        $first = $this->actingAs($owner)->postJson($url, $this->input($service, $resource))->assertCreated();
        $this->actingAs($owner)->postJson($url, $this->input($service, $resource))
            ->assertOk()->assertJsonPath('id', $first->json('id'));
        $this->actingAs($owner)->postJson($url, $this->input($service, $resource, '12:00', '13:00'))->assertStatus(409);
        $this->assertDatabaseCount('appointment_bookings', 1);
    }

    public function test_reschedule_rechecks_resource_and_audits_actor(): void
    {
        [$owner, $store, $branch, $resource] = $this->setupStore();
        $other = BookingResource::create([
            'store_id' => $store->id,'branch_id' => $branch->id,
            'name' => 'المحطة الثانية','kind' => 'service_slot','active' => true,
        ]);
        $service = $this->service($store);
        $url = $this->url($store).'/bookings';
        $response = $this->actingAs($owner)->postJson($url, $this->input($service, $resource))->assertCreated();
        $id = $response->json('id');
        $this->actingAs($owner)->patchJson($url.'/'.$id.'/reschedule', $this->input($service, $other, '11:00', '12:00'))
            ->assertOk()->assertJsonPath('booking_resource_id', $other->id);
        $this->assertDatabaseCount('appointment_audit_logs', 2);
        $this->assertDatabaseHas('appointment_audit_logs', [
            'appointment_booking_id' => $id,'action' => 'rescheduled','employee_number' => 'OWN-'.$owner->id,
        ]);
    }

    public function test_customer_cancellation_releases_slot_and_writes_audit(): void
    {
        [$owner, $store, , $resource] = $this->setupStore();
        $first = $this->service($store); $second = $this->service($store);
        $url = $this->url($store).'/bookings';
        $this->actingAs($owner)->postJson($url, $this->input($first, $resource))->assertCreated();
        $this->actingAs($first->event->owner)->patchJson('/api/v1/requests/'.$first->id.'/cancel')->assertOk();
        $this->assertDatabaseHas('appointment_bookings', ['service_request_id' => $first->id, 'status' => 'cancelled']);
        $this->actingAs($owner)->postJson($url, $this->input($second, $resource))->assertCreated();
        $this->assertDatabaseHas('appointment_audit_logs', ['action' => 'customer_cancelled', 'employee_number' => 'CUSTOMER']);
    }

    public function test_branch_and_resource_cannot_be_deactivated_with_upcoming_bookings(): void
    {
        [$owner, $store, $branch, $resource] = $this->setupStore();
        $service = $this->service($store);
        $this->actingAs($owner)->postJson($this->url($store).'/bookings', $this->input($service, $resource))->assertCreated();
        $this->actingAs($owner)->patchJson($this->url($store).'/branches/'.$branch->id, ['active' => false])->assertStatus(409);
        $this->actingAs($owner)->patchJson($this->url($store).'/resources/'.$resource->id, ['active' => false])->assertStatus(409);
    }

    public function test_resource_from_another_store_cannot_be_used(): void
    {
        [$owner, $store] = $this->setupStore();
        [, , , $otherResource] = $this->setupStore();
        $service = $this->service($store);
        $this->actingAs($owner)->postJson($this->url($store).'/bookings', $this->input($service, $otherResource))->assertNotFound();
    }

    public function test_staff_branch_permission_does_not_cross_branches(): void
    {
        [$owner, $store, $branch] = $this->setupStore();
        $otherBranch = StoreBranch::create(['store_id' => $store->id, 'name' => 'فرع آخر', 'active' => true]);
        $staff = User::factory()->create();
        StoreStaff::create([
            'store_id'=>$store->id,'branch_id'=>$branch->id,'user_id'=>$staff->id,
            'employee_number'=>'E-007','role'=>'scheduler','active'=>true,
        ]);
        $this->actingAs($staff)->getJson($this->url($store).'/bookings?branch_id='.$otherBranch->id.'&date='.$this->date())->assertNotFound();
        $this->actingAs($staff)->getJson($this->url($store).'/bookings?branch_id='.$branch->id.'&date='.$this->date())->assertOk();
        $this->actingAs($staff)->postJson($this->url($store).'/resources', [
            'branch_id'=>$otherBranch->id,'name'=>'قاعة اجتماعات','kind'=>'room',
        ])->assertNotFound();
    }

    public function test_hall_type_cannot_use_this_booking_system(): void
    {
        [$owner, $store, $branch] = $this->setupStore('hall');
        $this->actingAs($owner)->postJson($this->url($store).'/resources', [
            'branch_id' => $branch->id, 'name' => 'مورد محجوز', 'kind' => 'room',
        ])->assertStatus(422);
    }

    public function test_invalid_or_past_appointment_is_rejected(): void
    {
        [$owner, $store, , $resource] = $this->setupStore();
        $service = $this->service($store);
        $url = $this->url($store).'/bookings';
        $this->actingAs($owner)->postJson($url, $this->input($service, $resource, '11:00', '10:00'))
            ->assertStatus(422);
        $bad = $this->input($service, $resource); $bad['date'] = '2024-01-01';
        $this->actingAs($owner)->postJson($url, $bad)->assertStatus(422);
    }
}
