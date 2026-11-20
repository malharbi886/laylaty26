<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Event;
use App\Models\Store;
use App\Models\StoreBooking;
use App\Models\StoreItem;
use App\Models\StoreOrder;
use App\Models\StoreStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaylatyMerchantOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function storeFor(User $owner, string $slug, string $kind = 'product'): Store
    {
        $activity = Activity::create(['slug' => $slug.'-activity','name_ar' => 'نشاط اختبار','kind' => $kind]);
        return Store::create(['owner_id' => $owner->id, 'activity_id' => $activity->id,
            'name' => 'متجر '.$slug, 'slug' => $slug, 'status' => 'approved']);
    }

    public function test_cross_store_item_update_is_denied(): void
    {
        $merchantA = User::factory()->create();
        $merchantB = User::factory()->create();
        $a = $this->storeFor($merchantA, 'store-a');
        $b = $this->storeFor($merchantB, 'store-b');
        $item = StoreItem::create(['store_id' => $b->id, 'type' => 'product','name' => 'منتج سري','price' => 20]);
        $this->actingAs($merchantA)->patchJson("/api/v1/my/stores/{$a->id}/items/{$item->id}", ['price'=> 1])
            ->assertNotFound();
        $this->assertDatabaseHas('store_items', ['id'=>$item->id, 'price'=>'20.00']);
    }

    public function test_employee_cannot_modify_catalog_but_manager_can(): void
    {
        $owner = User::factory()->create();
        $worker = User::factory()->create();
        $store = $this->storeFor($owner, 'store-team');
        StoreStaff::create(['store_id' => $store->id,'user_id' => $worker->id,'role' => 'employee','active'=>true]);
        $url = "/api/v1/my/stores/{$store->id}/items";
        $this->actingAs($worker)->postJson($url, ['type'=>'product','name'=>'منتج','price'=>40])->assertNotFound();
        StoreStaff::where('store_id', $store->id)->where('user_id', $worker->id)->update(['role'=>'manager']);
        $this->actingAs($worker)->postJson($url, ['type'=>'product','name'=>'منتج','price'=>40])->assertCreated();
    }

    public function test_halls_do_not_create_pos_catalog_items_or_orders(): void
    {
        $owner = User::factory()->create();
        $customer = User::factory()->create();
        $hall = $this->storeFor($owner, 'hall-store', 'hall');
        $this->actingAs($owner)->postJson("/api/v1/my/stores/{$hall->id}/items",
            ['type'=>'service','name'=>'حجز قاعة'])->assertStatus(409);
        $this->actingAs($customer)->postJson("/api/v1/stores/{$hall->id}/orders",
            ['lines'=>[['item_id'=>1,'quantity'=>1]]])->assertStatus(409);
    }

    public function test_customer_cannot_submit_other_store_item_in_order(): void
    {
        $owner = User::factory()->create();
        $customer = User::factory()->create();
        $a = $this->storeFor($owner, 'order-a');
        $b = $this->storeFor($owner, 'order-b');
        $item = StoreItem::create(['store_id'=>$b->id,'type'=>'product','name'=>'ورد','price'=>100]);
        $this->actingAs($customer)->postJson("/api/v1/stores/{$a->id}/orders",
            ['lines'=>[['item_id'=>$item->id,'quantity'=>1]]])->assertUnprocessable();
        $this->assertDatabaseCount('store_orders', 0);
    }

    public function test_order_state_machine_rejects_skipping_steps(): void
    {
        $owner = User::factory()->create();
        $customer = User::factory()->create();
        $store = $this->storeFor($owner, 'order-state');
        $item = StoreItem::create(['store_id'=>$store->id,'type'=>'product','name'=>'باقة','price'=>50]);
        $orderId = $this->actingAs($customer)->postJson("/api/v1/stores/{$store->id}/orders",
            ['lines'=>[['item_id'=>$item->id,'quantity'=>2]]])->assertCreated()
            ->assertJsonPath('quoted_total','100.00')->json('id');
        $url = "/api/v1/my/stores/{$store->id}/orders/{$orderId}/status";
        $this->actingAs($owner)->patchJson($url, ['status'=>'delivered'])->assertStatus(409);
        $this->actingAs($owner)->patchJson($url, ['status'=>'confirmed'])->assertOk();
        $this->assertDatabaseHas('store_orders', ['id'=>$orderId,'status'=>'confirmed']);
    }

    public function test_order_event_must_belong_to_customer(): void
    {
        $owner = User::factory()->create();
        $customer = User::factory()->create();
        $store = $this->storeFor($owner, 'order-event');
        $event = Event::create(['owner_id'=>$owner->id,'title'=>'مناسبة','event_type'=>'wedding']);
        $item = StoreItem::create(['store_id'=>$store->id,'type'=>'product','name'=>'ورد','price'=>50]);
        $this->actingAs($customer)->postJson("/api/v1/stores/{$store->id}/orders",
            ['event_id'=>$event->id, 'lines'=>[['item_id'=>$item->id,'quantity'=>1]]])->assertNotFound();
    }

    public function test_booking_confirm_blocks_overlapping_appointments(): void
    {
        $owner = User::factory()->create();
        $customer = User::factory()->create();
        $store = $this->storeFor($owner, 'booking-hall','hall');
        $base = ['starts_at'=>'2030-01-01 18:00:00','ends_at'=>'2030-01-01 22:00:00'];
        $first = $this->actingAs($customer)->postJson("/api/v1/stores/{$store->id}/bookings", $base)
            ->assertCreated()->json('id');
        $second = $this->actingAs($customer)->postJson("/api/v1/stores/{$store->id}/bookings", $base)
            ->assertCreated()->json('id');
        $url = "/api/v1/my/stores/{$store->id}/bookings/";
        $this->actingAs($owner)->patchJson($url.$first.'/status', ['status'=>'confirmed'])->assertOk();
        $this->actingAs($owner)->patchJson($url.$second.'/status', ['status'=>'confirmed'])->assertStatus(409);
        $this->assertDatabaseHas('store_bookings', ['id'=>$second,'status'=>'requested']);
    }

    public function test_another_merchant_cannot_see_orders_or_bookings(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $store = $this->storeFor($owner, 'private-operations');
        $this->actingAs($stranger)->getJson("/api/v1/my/stores/{$store->id}/orders")->assertNotFound();
        $this->actingAs($stranger)->getJson("/api/v1/my/stores/{$store->id}/bookings")->assertNotFound();
    }
}
