<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CatalogItem;
use App\Models\Event;
use App\Models\EventMember;
use App\Models\EventTask;
use App\Models\ServiceRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LaylatyCommerceTest extends TestCase
{
    use RefreshDatabase;

    private function venue(string $status = 'approved', string $kind = 'service'): array
    {
        $owner = User::factory()->create();
        $activity = Activity::create([
            'name_ar' => 'خدمات المناسبة',
            'slug' => 'category-'.Str::lower(Str::random(12)),
            'kind' => $kind,
        ]);
        $store = Store::create([
            'owner_id' => $owner->id, 'activity_id' => $activity->id,
            'name' => 'متجر ليلتي', 'slug' => 'store-'.Str::lower(Str::random(12)),
            'status' => $status,
        ]);
        $item = $store->catalogItems()->create([
            'name' => 'خدمة مناسبة', 'item_type' => 'service',
            'indicative_price' => 350, 'active' => true,
        ]);
        return [$owner, $store, $item];
    }

    private function placeRequest(User $customer, Store $store, CatalogItem $item, Event $event, ?EventTask $task = null): ServiceRequest
    {
        return ServiceRequest::create([
            'customer_id' => $customer->id,
            'store_id' => $store->id,
            'catalog_item_id' => $item->id,
            'event_id' => $event->id,
            'event_task_id' => $task?->id,
            'client_request_id' => (string) Str::uuid(),
            'status' => 'new',
        ]);
    }

    public function test_only_approved_store_exposes_catalog(): void
    {
        [, $approved, $item] = $this->venue();
        [, $pending] = $this->venue('pending');
        $this->getJson('/api/v1/stores/'.$approved->slug)->assertOk()->assertJsonPath('catalog.data.0.name', $item->name);
        $this->getJson('/api/v1/stores/'.$pending->slug)->assertNotFound();
        $item->update(['active' => false]);
        $this->getJson('/api/v1/stores/'.$approved->slug)->assertOk()->assertJsonCount(0, 'catalog.data');
    }

    public function test_owner_can_manage_catalog_but_other_store_cannot(): void
    {
        [$owner, $store, $item] = $this->venue();
        [$other, $otherStore] = $this->venue();
        $this->actingAs($other)->patchJson('/api/v1/my/stores/'.$store->id.'/catalog/'.$item->id,
            ['active' => false])->assertNotFound();
        $this->actingAs($owner)->patchJson('/api/v1/my/stores/'.$otherStore->id.'/catalog/'.$item->id,
            ['active' => false])->assertNotFound();
        $this->actingAs($owner)->patchJson('/api/v1/my/stores/'.$store->id.'/catalog/'.$item->id,
            ['active' => false])->assertOk();
    }

    public function test_request_requires_event_owner_approved_store_and_matching_task(): void
    {
        [, $store, $item] = $this->venue();
        $customer = User::factory()->create();
        $collaborator = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'مناسبتي', 'event_type' => 'wedding']);
        EventMember::create(['user_id' => $collaborator->id, 'event_id' => $event->id, 'role' => 'collaborator']);
        $foreign = Event::create(['owner_id' => $collaborator->id, 'title' => 'أخرى', 'event_type' => 'wedding']);
        $foreignTask = EventTask::create(['event_id' => $foreign->id, 'title' => 'مهمة أخرى']);
        $input = ['client_request_id' => (string) Str::uuid(), 'event_id' => $event->id, 'catalog_item_id' => $item->id];
        $this->actingAs($collaborator)->postJson('/api/v1/requests', $input)->assertNotFound();
        $this->actingAs($customer)->postJson('/api/v1/requests', $input + ['event_task_id' => $foreignTask->id])->assertNotFound();
        $this->actingAs($customer)->postJson('/api/v1/requests', $input)->assertCreated();
        $store->update(['status' => 'pending']);
        $this->actingAs($customer)->postJson('/api/v1/requests',
            ['client_request_id' => (string) Str::uuid(), 'event_id' => $event->id, 'catalog_item_id' => $item->id])
            ->assertNotFound();
    }

    public function test_request_idempotency_replays_and_detects_conflicts(): void
    {
        [, , $item] = $this->venue();
        $customer = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'مناسبتي', 'event_type' => 'wedding']);
        $key = (string) Str::uuid();
        $payload = ['event_id' => $event->id, 'catalog_item_id' => $item->id, 'client_request_id' => $key];
        $first = $this->actingAs($customer)->postJson('/api/v1/requests', $payload)->assertCreated();
        $this->actingAs($customer)->postJson('/api/v1/requests', $payload)
            ->assertOk()->assertJsonPath('id', $first->json('id'));
        $this->assertDatabaseCount('service_requests', 1);
        $this->actingAs($customer)->postJson('/api/v1/requests', array_merge($payload, ['notes' => 'مختلفة']))
            ->assertStatus(409);
    }

    public function test_merchant_status_transitions_are_guarded_and_complete_linked_task(): void
    {
        [$merchant, $store, $item] = $this->venue();
        $customer = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'زفاف', 'event_type' => 'wedding']);
        $task = EventTask::create(['event_id' => $event->id, 'title' => 'اختيار ورد']);
        $request = $this->placeRequest($customer, $store, $item, $event, $task);
        $stranger = User::factory()->create();
        $statusUrl = '/api/v1/my/stores/'.$store->id.'/requests/'.$request->id.'/status';
        $this->actingAs($stranger)->patchJson($statusUrl, ['status' => 'confirmed'])->assertNotFound();
        $this->actingAs($merchant)->patchJson($statusUrl, ['status' => 'completed'])->assertStatus(409);
        $this->actingAs($merchant)->patchJson($statusUrl, ['status' => 'confirmed'])->assertOk();
        $this->assertDatabaseHas('event_tasks', [
            'id' => $task->id, 'status' => 'completed', 'completed_by_request_id' => $request->id,
        ]);
        $this->actingAs($merchant)->patchJson($statusUrl, ['status' => 'in_progress'])->assertOk();
        $this->actingAs($merchant)->patchJson($statusUrl, ['status' => 'completed'])->assertOk();
        $this->actingAs($customer)->patchJson('/api/v1/requests/'.$request->id.'/cancel')->assertStatus(409);
    }

    public function test_cancelled_confirmed_request_reopens_only_its_auto_completed_task(): void
    {
        [$merchant, $store, $item] = $this->venue();
        $customer = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'زفاف', 'event_type' => 'wedding']);
        $task = EventTask::create(['event_id' => $event->id, 'title' => 'مهمة']);
        $request = $this->placeRequest($customer, $store, $item, $event, $task);
        $url = '/api/v1/my/stores/'.$store->id.'/requests/'.$request->id.'/status';
        $this->actingAs($merchant)->patchJson($url, ['status' => 'confirmed'])->assertOk();
        $this->actingAs($customer)->patchJson('/api/v1/requests/'.$request->id.'/cancel')->assertOk();
        $this->assertDatabaseHas('event_tasks', ['id' => $task->id, 'status' => 'pending', 'completed_by_request_id' => null]);
        $this->actingAs($merchant)->patchJson($url, ['status' => 'confirmed'])->assertStatus(409);
    }

    public function test_other_customer_cannot_cancel_a_request_and_other_store_cannot_manage_it(): void
    {
        [$merchant, $store, $item] = $this->venue();
        [$otherMerchant, $otherStore] = $this->venue();
        $customer = User::factory()->create();
        $stranger = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'زفاف', 'event_type' => 'wedding']);
        $request = $this->placeRequest($customer, $store, $item, $event);
        $this->actingAs($stranger)->patchJson('/api/v1/requests/'.$request->id.'/cancel')->assertNotFound();
        $this->actingAs($otherMerchant)->patchJson(
            '/api/v1/my/stores/'.$otherStore->id.'/requests/'.$request->id.'/status',
            ['status' => 'confirmed'],
        )->assertNotFound();
        $this->assertDatabaseHas('service_requests', ['id' => $request->id, 'status' => 'new']);
    }

    public function test_cancelling_one_request_preserves_task_completed_by_another_accepted_request(): void
    {
        [$merchant, $store, $item] = $this->venue();
        $customer = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'زفاف', 'event_type' => 'wedding']);
        $task = EventTask::create(['event_id' => $event->id, 'title' => 'حجز خدمة']);
        $first = $this->placeRequest($customer, $store, $item, $event, $task);
        $second = $this->placeRequest($customer, $store, $item, $event, $task);
        foreach ([$first, $second] as $candidate) {
            $this->actingAs($merchant)->patchJson(
                '/api/v1/my/stores/'.$store->id.'/requests/'.$candidate->id.'/status',
                ['status' => 'confirmed'],
            )->assertOk();
        }
        $this->actingAs($customer)->patchJson('/api/v1/requests/'.$first->id.'/cancel')->assertOk();
        $this->assertDatabaseHas('event_tasks', [
            'id' => $task->id,
            'status' => 'completed',
            'completed_by_request_id' => $second->id,
        ]);
    }

    public function test_halls_cannot_be_booked_using_service_requests(): void
    {
        [, , $item] = $this->venue('approved', 'hall');
        $customer = User::factory()->create();
        $event = Event::create(['owner_id' => $customer->id, 'title' => 'زفاف', 'event_type' => 'wedding']);
        $this->actingAs($customer)->postJson('/api/v1/requests', [
            'client_request_id' => (string) Str::uuid(), 'event_id' => $event->id, 'catalog_item_id' => $item->id,
        ])->assertStatus(422);
    }
}
