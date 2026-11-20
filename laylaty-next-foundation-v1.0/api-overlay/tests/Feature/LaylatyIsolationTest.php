<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\EventMember;
use App\Models\EventTask;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaylatyIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_create_event(): void
    {
        $this->postJson('/api/v1/events', ['title' => 'مناسبة خاصة', 'event_type' => 'wedding'])->assertUnauthorized();
    }

    public function test_customer_cannot_read_or_edit_another_users_event(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $event = Event::create(['owner_id'=>$owner->id, 'title'=>'مناسبة سرية', 'event_type'=>'wedding']);
        $this->actingAs($stranger)->getJson('/api/v1/events/'.$event->id)->assertNotFound();
        $this->actingAs($stranger)->patchJson('/api/v1/events/'.$event->id, ['title'=>'تعديل غير مصرح'])->assertNotFound();
        $this->assertDatabaseHas('events', ['id'=>$event->id, 'title'=>'مناسبة سرية']);
    }

    public function test_customer_cannot_modify_task_from_another_event(): void
    {
        $owner = User::factory()->create();
        $eventA = Event::create(['owner_id'=>$owner->id,'title'=>'مناسبة أولى','event_type'=>'wedding']);
        $eventB = Event::create(['owner_id'=>$owner->id,'title'=>'مناسبة ثانية','event_type'=>'birthday']);
        $task = EventTask::create(['event_id'=>$eventB->id,'title'=>'حجز مصور']);
        $this->actingAs($owner)->patchJson('/api/v1/events/'.$eventA->id.'/tasks/'.$task->id, ['status'=>'completed'])->assertNotFound();
        $this->assertDatabaseHas('event_tasks',['id'=>$task->id,'status'=>'pending']);
    }

    public function test_guest_only_sees_approved_stores(): void
    {
        $owner = User::factory()->create();
        $activity = Activity::create(['slug'=>'flowers','name_ar'=>'ورود','kind'=>'product']);
        Store::create(['owner_id'=>$owner->id,'activity_id'=>$activity->id,'name'=>'متجر مخفي','slug'=>'private-shop','status'=>'pending']);
        Store::create(['owner_id'=>$owner->id,'activity_id'=>$activity->id,'name'=>'متجر ظاهر','slug'=>'public-shop','status'=>'approved']);
        $this->getJson('/api/v1/stores')->assertOk()->assertSee('public-shop')->assertDontSee('private-shop');
    }

    public function test_one_merchant_cannot_open_another_merchants_pending_store(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $activity = Activity::create(['slug'=>'flowers','name_ar'=>'ورود','kind'=>'product']);
        $store = Store::create(['owner_id'=>$owner->id,'activity_id'=>$activity->id,'name'=>'متجر خاص','slug'=>'private-store','status'=>'pending']);
        $this->actingAs($stranger)->getJson('/api/v1/my/stores/'.$store->id)->assertNotFound();
        $this->actingAs($owner)->getJson('/api/v1/my/stores/'.$store->id)->assertOk();
    }

    public function test_invitee_cannot_access_full_event_before_accepting(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $event = Event::create(['owner_id'=>$owner->id,'title'=>'زفاف خاص','event_type'=>'wedding','budget'=>90000]);
        EventInvitation::create(['event_id'=>$event->id,'invited_user_id'=>$invitee->id,'invited_by'=>$owner->id,'status'=>'pending','role'=>'collaborator']);
        $this->actingAs($invitee)->getJson('/api/v1/events/'.$event->id)->assertNotFound();
        $this->actingAs($invitee)->getJson('/api/v1/invitations')->assertOk()->assertDontSee('90000');
        $this->actingAs($invitee)->postJson('/api/v1/invitations/1/accept')->assertOk();
        $this->actingAs($invitee)->getJson('/api/v1/events/'.$event->id)->assertOk();
    }

    public function test_member_can_view_but_not_change_events_and_tasks(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $event = Event::create(['owner_id'=>$owner->id,'title'=>'مناسبة مشتركة','event_type'=>'wedding']);
        EventMember::create(['event_id'=>$event->id,'user_id'=>$member->id,'role'=>'collaborator']);
        $this->actingAs($member)->getJson('/api/v1/events/'.$event->id)->assertOk();
        $this->actingAs($member)->patchJson('/api/v1/events/'.$event->id,['title'=>'محاولة تعديل'])->assertNotFound();
        $this->actingAs($member)->postJson('/api/v1/events/'.$event->id.'/tasks',['title'=>'مهمة بدون صلاحية'])->assertNotFound();
    }

    public function test_event_owner_cannot_add_other_users_task_or_owner_id_from_input(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner)->postJson('/api/v1/events', [
            'title'=>'مناسبتي', 'event_type'=>'wedding', 'owner_id'=>$other->id,
        ])->assertCreated();
        $this->assertDatabaseHas('events', ['title'=>'مناسبتي','owner_id'=>$owner->id]);
    }

    public function test_collaborator_does_not_receive_private_budget_in_list_or_details(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $event = Event::create(['owner_id'=>$owner->id,'title'=>'زفاف','event_type'=>'wedding','budget'=>150000]);
        EventMember::create(['event_id'=>$event->id,'user_id'=>$member->id,'role'=>'collaborator']);
        $this->actingAs($member)->getJson('/api/v1/events/'.$event->id)->assertOk()->assertJsonMissingPath('budget');
        $this->actingAs($member)->getJson('/api/v1/events')->assertOk()->assertJsonMissingPath('data.0.budget');
        $this->actingAs($owner)->getJson('/api/v1/events/'.$event->id)->assertOk()->assertJsonPath('budget','150000.00');
    }

    public function test_creation_generates_tasks_using_seeded_templates(): void
    {
        $this->seed(\Database\Seeders\FoundationSeeder::class);
        $owner = User::factory()->create();
        $response = $this->actingAs($owner)->postJson('/api/v1/events', [
            'title'=>'الزفاف', 'event_type'=>'wedding', 'event_date'=>'2027-12-25',
        ])->assertCreated();
        $eventId = $response->json('id');
        $this->assertDatabaseHas('event_tasks', ['event_id'=>$eventId,'title'=>'حجز قاعة المناسبة','due_date'=>'2027-06-28']);
        $this->assertGreaterThan(5, EventTask::where('event_id', $eventId)->count());
    }

    public function test_store_document_is_private_to_its_owner(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $activity = Activity::create(['slug'=>'flowers','name_ar'=>'ورود','kind'=>'product']);
        $store = Store::create(['owner_id'=>$owner->id,'activity_id'=>$activity->id,'name'=>'ورد ليلتي','slug'=>'rose-laylaty','status'=>'pending']);
        $upload = \Illuminate\Http\UploadedFile::fake()->create('certificate.pdf', 15, 'application/pdf');
        $this->actingAs($stranger)->postJson('/api/v1/my/stores/'.$store->id.'/documents', [
            'document_type'=>'commercial_registration', 'document'=>$upload,
        ])->assertNotFound();
        $this->actingAs($owner)->postJson('/api/v1/my/stores/'.$store->id.'/documents', [
            'document_type'=>'commercial_registration',
            'document'=>\Illuminate\Http\UploadedFile::fake()->create('certificate.pdf', 15, 'application/pdf'),
        ])->assertCreated()->assertJsonMissingPath('storage_path');
        $this->assertDatabaseCount('store_documents', 1);
        $this->actingAs($stranger)->getJson('/api/v1/my/stores/'.$store->id.'/documents')->assertNotFound();
    }

    public function test_owner_cannot_spoof_store_approval_on_creation(): void
    {
        $owner = User::factory()->create();
        $activity = Activity::create(['slug'=>'flowers','name_ar'=>'ورود','kind'=>'product']);
        $this->actingAs($owner)->postJson('/api/v1/my/stores', [
            'name'=>'متجر اختبار', 'slug'=>'test-approval', 'activity_id'=>$activity->id, 'status'=>'approved',
        ])->assertCreated()->assertJsonPath('status','pending');
        $this->getJson('/api/v1/stores')->assertOk()->assertDontSee('test-approval');
    }

    public function test_reordering_cannot_include_tasks_from_another_event(): void
    {
        $owner = User::factory()->create();
        $a = Event::create(['owner_id'=>$owner->id,'title'=>'مناسبة 1','event_type'=>'wedding']);
        $b = Event::create(['owner_id'=>$owner->id,'title'=>'مناسبة 2','event_type'=>'wedding']);
        $aTask = EventTask::create(['event_id'=>$a->id,'title'=>'مهمة 1']);
        $bTask = EventTask::create(['event_id'=>$b->id,'title'=>'مهمة 2']);
        $this->actingAs($owner)->putJson('/api/v1/events/'.$a->id.'/tasks/order', [
            'task_ids'=>[$aTask->id, $bTask->id],
        ])->assertUnprocessable();
    }
}
