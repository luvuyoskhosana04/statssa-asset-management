<?php

namespace Tests\Feature\Checkins\Ui;

use App\Events\CheckoutableCheckedIn;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\Company;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\Project;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class BulkReturnWorkspaceTest extends TestCase
{
    private function operator(): User
    {
        Event::fake([CheckoutableCheckedIn::class]);
        Mail::fake();
        $operator = User::factory()->superuser()->create();
        $this->actingAs($operator);

        return $operator;
    }

    private function assetItem(Asset $asset): array
    {
        $item = $this->postJson(route('hardware.bulkreturn.scan'), ['tag' => $asset->asset_tag])->assertOk()->json('item');

        return ['type' => 'asset', 'id' => $asset->id, 'user_id' => $item['user_id'], 'token' => $item['token'], 'qty' => 1,
            'condition' => 'good', 'status_id' => Statuslabel::factory()->create(['name' => 'Available', 'archived' => 0])->id];
    }

    private function submit(array $items, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('hardware.bulkreturn.finalize'), array_merge([
            'idempotency_key' => (string) Str::uuid(), 'office_id' => Location::factory()->create()->id, 'items' => $items,
        ], $extra));
    }

    public function test_page_renders_with_bulk_return_navigation(): void
    {
        $this->operator();
        $this->get(route('hardware.bulkcheckin.show'))->assertOk()->assertSee('Receiving office')->assertSee('Person identifier or employee number')->assertSee('bulk-checkin.js');
    }

    public function test_requires_permission_for_workspace_and_mutation(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('hardware.bulkcheckin.show'))->assertForbidden();
        $this->postJson(route('hardware.bulkreturn.finalize'), [])->assertForbidden();
        $this->postJson(route('hardware.bulkreturn.scan'), ['tag' => 'NOPE'])->assertForbidden();
    }

    public function test_lookup_does_not_check_in_and_selected_return_leaves_other_assets_assigned(): void
    {
        $this->operator();
        $holder = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($holder)->create();
        $other = Asset::factory()->assignedToUser($holder)->create();
        $item = $this->assetItem($asset);
        $this->assertEquals($holder->id, $asset->fresh()->assigned_to);
        $office = Location::factory()->create();
        $this->submit([$item], ['office_id' => $office->id])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertNull($asset->fresh()->assigned_to);
        $this->assertEquals($office->id, $asset->fresh()->rtd_location_id);
        $this->assertEquals($office->id, $asset->fresh()->location_id);
        $this->assertEquals($holder->id, $other->fresh()->assigned_to);
        Event::assertDispatched(CheckoutableCheckedIn::class, 1);
    }

    public function test_idempotent_replay_does_not_check_in_or_send_receipt_twice(): void
    {
        $this->operator();
        $item = $this->assetItem(Asset::factory()->assignedToUser()->create());
        $payload = ['idempotency_key' => (string) Str::uuid(), 'office_id' => Location::factory()->create()->id, 'items' => [$item]];
        $first = $this->postJson(route('hardware.bulkreturn.finalize'), $payload)->assertOk()->json();
        $this->postJson(route('hardware.bulkreturn.finalize'), $payload)->assertOk()->assertExactJson($first);
        $this->assertDatabaseCount('bulk_checkin_batches', 1);
        $this->assertDatabaseCount('bulk_checkin_receipts', 1);
        Event::assertDispatched(CheckoutableCheckedIn::class, 1);
    }

    public function test_stale_assignment_is_rejected_without_affecting_new_holder(): void
    {
        $this->operator();
        $asset = Asset::factory()->assignedToUser()->create();
        $item = $this->assetItem($asset);
        $newHolder = User::factory()->create();
        $asset->assigned_to = $newHolder->id;
        $asset->save();
        $this->submit([$item])->assertOk()->assertJsonPath('succeeded', 0)->assertJsonPath('items.0.ok', false);
        $this->assertEquals($newHolder->id, $asset->fresh()->assigned_to);
        $this->assertDatabaseCount('bulk_checkin_receipts', 0);
    }

    public function test_damaged_condition_requires_note_and_does_not_record_return(): void
    {
        $this->operator();
        $asset = Asset::factory()->assignedToUser()->create();
        $item = $this->assetItem($asset);
        $item['condition'] = 'damaged';
        $this->submit([$item])->assertOk()->assertJsonPath('succeeded', 0);
        $this->assertNotNull($asset->fresh()->assigned_to);
    }

    public function test_room_must_be_below_the_receiving_office(): void
    {
        $this->operator();
        $asset = Asset::factory()->assignedToUser()->create();
        $item = $this->assetItem($asset);
        $item['room_id'] = Location::factory()->create()->id;
        $this->submit([$item])->assertOk()->assertJsonPath('succeeded', 0);
        $this->assertNotNull($asset->fresh()->assigned_to);
    }

    public function test_receiving_office_and_room_are_recorded_separately(): void
    {
        $this->operator();
        $asset = Asset::factory()->assignedToUser()->create();
        $item = $this->assetItem($asset);
        $office = Location::factory()->create();
        $room = Location::factory()->create(['parent_id' => $office->id]);
        $item['room_id'] = $room->id;
        $this->submit([$item], ['office_id' => $office->id])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertEquals($office->id, $asset->fresh()->rtd_location_id);
        $this->assertEquals($room->id, $asset->fresh()->location_id);
    }

    public function test_project_asset_returns_to_reserved_status_without_releasing_reservation(): void
    {
        $this->operator();
        $reserved = Statuslabel::factory()->create(['name' => 'Reserved - Project', 'archived' => 0]);
        $project = Project::factory()->create(['reservation_status_id' => $reserved->id]);
        $asset = Asset::factory()->assignedToUser()->create();
        DB::table('project_asset')->insert(['project_id' => $project->id, 'asset_id' => $asset->id, 'original_status_id' => $asset->status_id, 'reserved_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        $item = $this->assetItem($asset);
        $this->submit([$item])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertEquals($reserved->id, $asset->fresh()->status_id);
        $this->assertDatabaseHas('project_asset', ['project_id' => $project->id, 'asset_id' => $asset->id]);
    }

    public function test_person_lookup_and_mixed_return_keep_unselected_holdings(): void
    {
        $this->operator();
        $holder = User::factory()->create(['employee_num' => 'RETURN-DEMO']);
        $first = AccessoryCheckout::factory()->create(['assigned_to' => $holder->id]);
        $other = AccessoryCheckout::factory()->create(['assigned_to' => $holder->id]);
        $seat = LicenseSeat::factory()->assignedToUser($holder)->create();
        $items = $this->postJson(route('hardware.bulkreturn.person'), ['identifier' => 'RETURN-DEMO'])->assertOk()->json('items');
        $selected = collect($items)->filter(fn ($item) => $item['type'] === 'license' || $item['id'] === $first->id)->map(fn ($item) => array_merge($item, ['qty' => 1]))->values()->all();
        $this->submit($selected)->assertOk()->assertJsonPath('succeeded', 2);
        $this->assertDatabaseMissing('accessories_checkout', ['id' => $first->id]);
        $this->assertDatabaseHas('accessories_checkout', ['id' => $other->id, 'assigned_to' => $holder->id]);
        $this->assertNull($seat->fresh()->assigned_to);
    }

    public function test_duplicate_items_are_rejected_before_any_return(): void
    {
        $this->operator();
        $asset = Asset::factory()->assignedToUser()->create();
        $item = $this->assetItem($asset);
        $this->submit([$item, $item])->assertUnprocessable();
        $this->assertNotNull($asset->fresh()->assigned_to);
    }

    public function test_foreign_company_asset_cannot_be_scanned(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $company = Company::factory()->create();
        $actor = User::factory()->checkinAssets()->forCompany($company)->create();
        $asset = Asset::factory()->assignedToUser()->create(['company_id' => Company::factory()->create()->id]);
        $this->actingAs($actor)->postJson(route('hardware.bulkreturn.scan'), ['tag' => $asset->asset_tag])->assertNotFound();
    }

    public function test_receipt_and_batch_are_private_to_the_operator(): void
    {
        $this->operator();
        $item = $this->assetItem(Asset::factory()->assignedToUser()->create());
        $result = $this->submit([$item])->assertOk()->json();
        $this->actingAs(User::factory()->superuser()->create());
        $this->get(route('hardware.bulkcheckin.show', ['batch' => $result['batch_id']]))->assertNotFound();
        $this->postJson(route('hardware.bulkreturn.retry', $result['receipts'][0]['id']))->assertNotFound();
    }

    public function test_partial_failure_only_records_successful_returns(): void
    {
        $this->operator();
        $good = Asset::factory()->assignedToUser()->create();
        $bad = Asset::factory()->assignedToUser()->create();
        $first = $this->assetItem($good);
        $second = $this->assetItem($bad);
        $second['token'] = str_repeat('0', 64);
        $result = $this->submit([$first, $second])->assertOk()->assertJsonPath('succeeded', 1)->json();
        $this->assertNull($good->fresh()->assigned_to);
        $this->assertNotNull($bad->fresh()->assigned_to);
        $this->assertCount(1, $result['receipts'][0]['details']['items']);
        $this->assertEquals($good->id, $result['receipts'][0]['details']['items'][0]['id']);
    }

    public function test_a_reused_batch_key_with_different_items_is_rejected(): void
    {
        $this->operator();
        $payload = ['idempotency_key' => (string) Str::uuid(), 'office_id' => Location::factory()->create()->id,
            'items' => [$this->assetItem(Asset::factory()->assignedToUser()->create())]];
        $this->postJson(route('hardware.bulkreturn.finalize'), $payload)->assertOk();
        $payload['office_id'] = Location::factory()->create()->id;
        $this->postJson(route('hardware.bulkreturn.finalize'), $payload)->assertUnprocessable();
        $this->assertDatabaseCount('bulk_checkin_batches', 1);
    }

    public function test_location_transfers_are_not_treated_as_person_returns(): void
    {
        $this->operator();
        $asset = Asset::factory()->create(['assigned_type' => Location::class, 'assigned_to' => Location::factory()->create()->id]);
        $this->postJson(route('hardware.bulkreturn.scan'), ['tag' => $asset->asset_tag])->assertUnprocessable();
        $this->assertNotNull($asset->fresh()->assigned_to);
    }

    public function test_project_accessory_partial_return_preserves_project_stock_total(): void
    {
        $actor = $this->operator();
        $holder = User::factory()->create(['employee_num' => 'PROJECT-RETURN']);
        $project = Project::factory()->create();
        $accessory = \App\Models\Accessory::factory()->create();
        DB::table('project_accessory_allocations')->insert(['project_id' => $project->id, 'accessory_id' => $accessory->id, 'qty' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('project_accessory_holdings')->insertGetId(['project_id' => $project->id, 'accessory_id' => $accessory->id, 'holder_type' => 'user', 'holder_id' => $holder->id, 'qty' => 3, 'qty_returned' => 0, 'checked_out_on' => now()->toDateString(), 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        $item = $this->postJson(route('hardware.bulkreturn.person'), ['identifier' => 'PROJECT-RETURN'])->assertOk()->json('items.0');
        $item['qty'] = 2;
        $item['condition'] = 'good';
        $this->submit([$item])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertDatabaseHas('project_accessory_holdings', ['id' => $id, 'qty' => 3, 'qty_returned' => 2]);
        $this->assertDatabaseHas('project_accessory_allocations', ['project_id' => $project->id, 'accessory_id' => $accessory->id, 'qty' => 5]);
    }
}
