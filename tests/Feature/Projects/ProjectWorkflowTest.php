<?php

namespace Tests\Feature\Projects;

use App\Actions\Projects\SendProjectIssueNoticeAction;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Company;
use App\Models\Project;
use App\Models\Statuslabel;
use App\Models\User;
use App\Notifications\ProjectIssueAcceptanceNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProjectWorkflowTest extends TestCase
{
    public function test_project_dispatches_show_only_receipts_the_viewer_can_open(): void
    {
        $owner = User::factory()->viewAssets()->checkoutAssets()->create();
        $other = User::factory()->viewAssets()->checkoutAssets()->create();
        $project = Project::factory()->create();
        $location = \App\Models\Location::factory()->create();

        foreach ([$owner, $other] as $user) {
            DB::table('bulk_checkout_batches')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'created_by' => $user->id,
                'request_hash' => str_repeat('0', 64),
                'mode' => 'location',
                'target_type' => \App\Models\Location::class,
                'target_id' => $location->id,
                'target_name' => $location->name,
                'project_id' => $project->id,
                'source' => '{}',
                'items' => json_encode([['name' => 'Dispatch equipment '.$user->id, 'quantity' => 2, 'status' => 'In Transit']]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $url = route('projects.show', [$project, 'tab' => 'dispatches']);
        $this->actingAs($owner)->get($url)->assertOk()
            ->assertSee('Dispatch equipment '.$owner->id)->assertDontSee('Dispatch equipment '.$other->id);
        $this->actingAs(User::factory()->viewAssets()->create())->get($url)->assertForbidden();
    }

    public function test_historical_project_members_remain_visible_without_becoming_eligible_for_checkout(): void
    {
        [, $project, $worker, , $session] = $this->context();
        $project->members()->attach($worker);
        $worker->delete();
        $this->getJson(route('projects.index', ['table' => 1]))->assertOk()->assertJsonFragment(['members_count' => 1]);
        $this->get(route('projects.show', [$project, 'tab' => 'people']))->assertOk()
            ->assertSee($worker->display_name)->assertSee(trans('general.deleted'));
        $this->postJson(route('projects.issue.lookup-employee', $session), ['barcode' => $worker->employee_num])
            ->assertJsonPath('status', 'error');
    }

    public function test_project_accessory_allocations_report_quantity_and_require_accessory_permission(): void
    {
        $project = Project::factory()->create();
        $accessory = \App\Models\Accessory::factory()->create();
        $location = \App\Models\Location::factory()->create(['name' => 'Accessory allocation office']);
        $project->accessories()->attach($accessory, ['qty' => 3, 'reference' => 'LEGACY-ALLOC-1', 'from_location_id' => $location->id]);
        $order = \App\Models\Order::create(['order_number' => 'PROJECT-ACCESSORY-ORDER', 'currency' => 'ZAR']);
        $accessory->orderItems()->create(['order_id' => $order->id, 'qty' => 10, 'price' => 25]);
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson(route('projects.index', ['table' => 1]))->assertOk()->assertJsonFragment(['accessories_count' => 3])
            ->assertJsonPath('rows.0.purchase_values', ['R 75.00']);
        $this->get(route('projects.show', [$project, 'tab' => 'accessories']))->assertOk()
            ->assertSee($accessory->name)->assertSee('LEGACY-ALLOC-1');
        $this->get(route('projects.show', [$project, 'tab' => 'locations']))->assertOk()->assertSee($location->name);
        $this->get(route('projects.index', ['tab' => 'analytics']))->assertOk()
            ->assertViewHas('analytics', fn ($data) => $data['accessories'] === 3 && $data['value'] === 7500);
        $this->actingAs(User::factory()->viewAssets()->create());
        $this->getJson(route('projects.index', ['table' => 1]))->assertOk()->assertJsonMissingPath('rows.0.accessories_count');
        $this->get(route('projects.show', [$project, 'tab' => 'accessories']))->assertForbidden();
    }

    public function test_project_accessory_reporting_respects_company_scope(): void
    {
        $own = Company::factory()->create();
        $other = Company::factory()->create();
        $project = Project::factory()->create(['company_id' => $own->id]);
        $visible = \App\Models\Accessory::factory()->create(['company_id' => $own->id, 'name' => 'Visible project accessory']);
        $hidden = \App\Models\Accessory::factory()->create(['company_id' => $other->id, 'name' => 'Other company accessory']);
        $project->accessories()->attach($visible, ['qty' => 2]);
        $project->accessories()->attach($hidden, ['qty' => 9]);
        $this->settings->enableMultipleFullCompanySupport();
        $this->actingAs(User::factory()->viewAssets()->viewAccessories()->forCompany($own->id)->create());
        $this->getJson(route('projects.index', ['table' => 1]))->assertOk()->assertJsonFragment(['accessories_count' => 2]);
        $this->get(route('projects.show', [$project, 'tab' => 'accessories']))->assertOk()
            ->assertSee($visible->name)->assertDontSee($hidden->name);
    }

    public function test_analytics_separates_currencies_and_reports_missing_costs(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $project = Project::factory()->create();
        foreach ([['ZAR', 123.45], ['USD', 20], ['ZAR', null]] as [$currency, $cost]) {
            $location = \App\Models\Location::factory()->create(['currency' => $currency]);
            $asset = Asset::factory()->create(['purchase_cost' => $cost, 'location_id' => $location->id]);
            $project->assets()->attach($asset, ['original_status_id' => $asset->status_id, 'reserved_by' => auth()->id()]);
        }
        $this->getJson(route('projects.index', ['table' => 1]))->assertOk()
            ->assertJsonPath('rows.0.purchase_values', ['USD 20.00', 'R 123.45']);
        $this->get(route('projects.index', ['tab' => 'analytics', 'currency' => 'ZAR']))->assertOk()
            ->assertSee(trans('projects.analytics_tab'))->assertSee('<span>R</span> 123.45', false)
            ->assertDontSee('id="analytics-currency"', false)
            ->assertViewHas('analytics', fn ($data) => $data['value'] === 12345 && $data['assets'] === 3 && $data['missing_costs'] === 1 && $data['currencies'] === ['USD', 'ZAR']);
        $this->get(route('projects.index', ['tab' => 'analytics', 'currency' => 'USD']))->assertOk()
            ->assertViewHas('analytics', fn ($data) => $data['value'] === 2000 && $data['currency'] === 'USD');
    }

    public function test_analytics_counts_operational_statuses_for_allocated_assets_only(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $project = Project::factory()->create();
        foreach (['Lost or stolen', 'Unavailable - Damaged', 'Being repaired', 'In Transit', 'Ready to Deploy'] as $name) {
            $status = Statuslabel::where('name', $name)->first() ?? Statuslabel::factory()->create(['name' => $name]);
            $asset = Asset::factory()->create(['status_id' => $status->id]);
            $project->assets()->attach($asset, ['original_status_id' => $status->id, 'reserved_by' => auth()->id()]);
        }
        Asset::factory()->create(['status_id' => Statuslabel::where('name', 'In Transit')->firstOrFail()->id]);

        $this->get(route('projects.index', ['tab' => 'analytics']))
            ->assertOk()
            ->assertViewHas('analytics', fn ($analytics) => $analytics['exceptions'] === ['lost' => 1, 'damaged' => 2, 'transit' => 1])
            ->assertDontSeeText('Purchase cost, not LOGIS book value.')
            ->assertDontSeeText('Value by project')
            ->assertDontSeeText('All allocated assets, across currencies.');
    }

    public function test_analytics_renders_empty_state_and_requires_permission(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('projects.index', ['tab' => 'analytics']))
            ->assertOk()->assertSee(trans('projects.analytics_empty'))->assertViewHas('analytics', fn ($data) => $data['assets'] === 0 && $data['value'] === 0);
        $this->actingAs(User::factory()->create())->get(route('projects.index', ['tab' => 'analytics']))->assertForbidden();
    }

    public function test_portfolio_location_filter_scopes_directory_values_and_csv(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $project = Project::factory()->create();
        $office = \App\Models\Location::factory()->create(['currency' => 'ZAR']);
        $otherOffice = \App\Models\Location::factory()->create(['currency' => 'ZAR']);
        $ready = Statuslabel::factory()->readyToDeploy()->create();
        foreach ([[$office, 12], [$otherOffice, 70]] as [$location, $amount]) {
            $asset = Asset::factory()->create(['location_id' => $location->id, 'purchase_cost' => $amount, 'status_id' => $ready->id, 'assigned_to' => null]);
            $project->assets()->attach($asset, ['original_status_id' => $asset->status_id, 'reserved_by' => $user->id]);
        }

        $scope = ['office' => $office->id, 'currency' => 'ZAR'];
        $this->get(route('projects.index', ['tab' => 'analytics'] + $scope))
            ->assertOk()->assertViewHas('analytics', fn ($data) => $data['assets'] === 1 && $data['value'] === 1200);
        $this->getJson(route('projects.index', ['table' => 1] + $scope))
            ->assertOk()->assertJsonPath('rows.0.assets_count', 1)->assertJsonPath('rows.0.available_assets_count', 1)
            ->assertJsonPath('rows.0.purchase_values', ['R 12.00']);
        $this->get(route('projects.index', ['tab' => 'analytics', 'export' => 1] + $scope))
            ->assertOk()->assertDownload('project-portfolio.csv');
    }

    public function test_reference_project_views_use_sample_data_without_creating_records(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([[], ['tab' => 'analytics'], ['screen' => 'project'], ['screen' => 'office']] as $view) {
            $this->get(route('projects.index', ['sample' => 1] + $view))
                ->assertOk()->assertSee('Sample data')->assertSee('Consumer Price Collection 2026');
        }
        $this->assertDatabaseCount('projects', 0);
        $this->assertDatabaseCount('assets', 0);
    }

    public function test_analytics_excludes_other_companies(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $visible = Company::factory()->create();
        $hidden = Company::factory()->create();
        $user = User::factory()->viewAssets()->create();
        $user->companies()->attach($visible);
        $project = Project::factory()->create(['company_id' => $visible->id]);
        $other = Project::factory()->create(['company_id' => $hidden->id, 'name' => 'Private project analytics']);
        $asset = Asset::factory()->create(['company_id' => $hidden->id, 'purchase_cost' => 999]);
        $other->assets()->attach($asset, ['original_status_id' => $asset->status_id, 'reserved_by' => $user->id]);
        $this->actingAs($user)->get(route('projects.index', ['tab' => 'analytics']))->assertOk()
            ->assertDontSee('Private project analytics')->assertViewHas('analytics', fn ($data) => $data['projects'] === 1 && $data['assets'] === 0 && $data['value'] === 0);
    }

    public function test_analytics_distinguishes_pending_acceptance_from_overdue_issued_assets(): void
    {
        [, $project, $worker, $asset] = $this->context();
        $location = \App\Models\Location::factory()->create(['currency' => 'ZAR']);
        $asset->update(['purchase_cost' => 88, 'location_id' => $location->id]);
        $session = DB::table('project_issue_sessions')->where('project_id', $project->id)->first()->id;
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $project->update(['start_date' => today()->subYear(), 'end_date' => today()->subDay()]);
        $url = route('projects.index', ['tab' => 'analytics', 'currency' => 'ZAR']);
        $this->get($url)->assertOk()->assertViewHas('analytics', fn ($data) => $data['stages']['awaiting'] === 1 && $data['pending_returns'] === 0 && $data['at_risk'] === 0);
        $issue = DB::table('project_issues')->where('session_id', $session)->first();
        CheckoutAcceptance::findOrFail($issue->acceptance_id)->forceFill(['accepted_at' => now()])->save();
        $this->get($url)->assertOk()->assertViewHas('analytics', fn ($data) => $data['stages']['issued'] === 1 && $data['overdue'] === 1 && $data['at_risk'] === 8800);
    }

    private function context(): array
    {
        $manager = User::factory()->admin()->create();
        $project = Project::factory()->create();
        $worker = User::factory()->create(['employee_num' => 'EMP-001', 'email' => 'employee@example.test']);
        $asset = Asset::factory()->create();
        $this->actingAs($manager)->post(route('projects.issue.start'), ['project_id' => $project->id])->assertSessionHasNoErrors();
        $session = DB::table('project_issue_sessions')->where('created_by', $manager->id)->first()->id;

        return [$manager, $project, $worker, $asset, $session];
    }

    private function data(User $worker, Asset $asset, Project $project): array
    {
        return ['worker' => 'STATSSA-EMP-'.$worker->id, 'asset' => $asset->asset_tag, 'expected_checkin' => $project->end_date->toDateString(), 'reviewed' => 1, 'note' => 'Charger included'];
    }

    public function test_asset_search_filters_inventory_and_never_allocates(): void
    {
        [$manager, $project, $worker, $asset, $session] = $this->context();
        $asset->update(['asset_tag' => 'SEARCH-0001', 'serial' => 'SERIAL-SEARCH', 'name' => 'Field tablet']);
        $url = route('projects.issue.search-assets', $session);
        foreach (['SEARCH-0001', 'SERIAL-SEARCH', 'Field tablet', $asset->model->name] as $term) {
            $this->getJson($url.'?'.http_build_query(['q' => $term]))->assertOk()->assertJsonFragment(['asset_tag' => 'SEARCH-0001']);
        }
        $this->getJson($url.'?q=NO-MATCH-XYZ')->assertOk()->assertJsonCount(0, 'results');
        $this->getJson($url.'?q='.str_repeat('x', 256))->assertJsonPath('status', 'error');
        $this->assertDatabaseCount('project_issues', 0);
        $this->assertNull($asset->fresh()->assigned_to);
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $this->getJson($url.'?q=SEARCH-0001')->assertOk()->assertJsonCount(0, 'results');
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson($url)->assertNotFound();
        $this->actingAs($manager);
        DB::table('project_issue_sessions')->where('id', $session)->update(['closed_at' => now()]);
        $this->getJson($url)->assertStatus(409);
    }

    public function test_directory_is_readonly_even_for_managers(): void
    {
        [$manager, $project] = $this->context();
        $this->get(route('projects.index'))->assertOk()
            ->assertSee('projectsListingTable')
            ->assertDontSee('href="'.route('projects.create').'"', false)
            ->assertDontSee('href="'.route('projects.edit', $project).'"', false);
        $this->getJson(route('projects.index', ['table' => 1]))->assertOk()->assertJsonFragment(['name' => $project->name]);
        $this->get(route('projects.show', $project))->assertOk();
        $this->get(route('projects.create'))->assertForbidden();
        $this->get(route('projects.edit', $project))->assertForbidden();
        $this->post(route('projects.store'), [])->assertForbidden();
        $this->put(route('projects.update', $project), [])->assertForbidden();
        $this->post(route('projects.members.store', $project), ['user_id' => $manager->id])->assertForbidden();
        $this->delete(route('projects.members.remove', [$project, $manager->id]))->assertForbidden();
        $this->assertDatabaseCount('projects', 1);
    }

    public function test_project_views_and_scan_endpoints_require_permissions(): void
    {
        [, $project, , , $session] = $this->context();
        $this->actingAs(User::factory()->create());
        foreach (['projects.index' => [], 'projects.show' => [$project], 'projects.issue.index' => [], 'projects.issue.show' => [$session], 'projects.issue.audit' => [$session]] as $route => $args) {
            $this->get(route($route, $args))->assertForbidden();
        }
        $this->postJson(route('projects.issue.lookup-employee', $session), ['barcode' => 'EMP-001'])->assertForbidden();
        $this->postJson(route('projects.issue.lookup-asset', $session), ['barcode' => 'ANY'])->assertForbidden();
        $this->getJson(route('projects.issue.search-assets', $session))->assertForbidden();
    }

    public function test_scans_identify_real_directory_employee_and_inventory_without_allocating(): void
    {
        [, , $worker, $asset, $session] = $this->context();
        $this->get(route('projects.issue.show', $session))->assertOk()->assertSee('role="combobox"', false)->assertSee('id="issue-worker-list"', false)->assertDontSee(trans('projects.preview_help'))->assertDontSee(trans('projects.session_records'));
        $this->postJson(route('projects.issue.lookup-employee', $session), ['barcode' => $worker->employee_num])->assertOk()->assertJsonPath('name', $worker->display_name);
        $this->postJson(route('projects.issue.lookup-employee', $session), ['barcode' => 'STATSSA-EMP-'.$worker->id])->assertOk();
        $this->postJson(route('projects.issue.lookup-asset', $session), ['barcode' => $asset->serial])->assertOk()->assertJsonPath('asset_tag', $asset->asset_tag)->assertJsonPath('model', $asset->model->name)->assertJsonPath('condition', 'not_recorded');
        $this->postJson(route('projects.issue.lookup-employee', $session), ['barcode' => 'NOT-KNOWN'])->assertJsonPath('status', 'error');
        $this->postJson(route('projects.issue.lookup-asset', $session), ['barcode' => 'NOT-KNOWN'])->assertJsonPath('status', 'error');
        $this->assertNull($asset->fresh()->assigned_to);
        $this->assertDatabaseCount('project_issues', 0);
        $this->assertDatabaseCount('project_asset', 0);
    }

    public function test_issue_records_recipient_return_and_snapshot_and_blocks_duplicate_issue(): void
    {
        [, $project, $worker, $asset, $session] = $this->context();
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors()->assertRedirect(route('projects.issue.show', $session));
        $issue = DB::table('project_issues')->first();
        $this->assertEquals($worker->id, $asset->fresh()->assigned_to);
        $this->assertNull($issue->handover_declared_at);
        $this->assertNull($issue->confirmed_by);
        $this->assertNotEmpty(json_decode($issue->asset_snapshot, true)['planned_handover_at']);
        $this->assertNull($issue->handed_over_at);
        $this->assertEquals($project->end_date->toDateString(), $issue->expected_checkin);
        $this->assertEquals($asset->serial, json_decode($issue->asset_snapshot, true)['serial']);
        $this->assertFalse($asset->fresh()->availableForCheckout());
        $this->get(route('projects.issue.index', ['tab' => 'allocations']))->assertOk()->assertSee($worker->display_name)->assertSee(trans('projects.pending_acceptance'));
        $this->postJson(route('projects.issue.lookup-asset', $session), ['barcode' => $asset->asset_tag])->assertJsonPath('status', 'error');
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasErrors('asset');
        $this->assertDatabaseCount('project_issues', 1);
    }

    public function test_employee_acceptance_keeps_asset_reserved_and_requires_separate_handover(): void
    {
        [$manager, $project, $worker, $asset, $session] = $this->context();
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->first();
        $this->post(route('projects.issue.handover', [$session, $issue->id]))->assertSessionHasErrors('asset');
        $acceptance = CheckoutAcceptance::findOrFail($issue->acceptance_id);
        // The issuing official cannot supply the employee response.
        $this->get(route('account.accept.item', $acceptance->id))->assertRedirect();
        $this->actingAs($worker)->get(route('account.accept.item', $acceptance->id))->assertOk();
        $acceptance->accept(null);
        $this->assertNull(DB::table('project_issues')->where('id', $issue->id)->value('handed_over_at'));
        $this->actingAs($manager);
        $this->get(route('projects.issue.audit', $session))->assertOk()->assertSee(trans('projects.handover_planned'))->assertSee('action="'.route('projects.issue.handover', [$session, $issue->id]).'"', false);
        $this->post(route('projects.issue.handover', [$session, $issue->id]))->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('project_issues')->where('id', $issue->id)->value('handed_over_at'));
        $this->assertFalse($asset->fresh()->availableForCheckout());
        $this->assertDatabaseHas('project_events', ['project_id' => $project->id, 'action' => 'accepted']);
    }

    public function test_rejection_returns_asset_to_available_stock_and_new_issue_can_proceed(): void
    {
        [$manager, $project, $worker, $asset, $session] = $this->context();
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->first();
        $acceptance = CheckoutAcceptance::findOrFail($issue->acceptance_id);
        $this->actingAs($worker)->post(route('account.store-acceptance', $acceptance), ['asset_acceptance' => 'declined', 'note' => 'Wrong device'])->assertSessionHas('success');
        $this->actingAs($manager);
        $this->assertNull($asset->fresh()->assigned_to);
        $this->assertTrue($asset->fresh()->availableForCheckout());
        $this->assertDatabaseMissing('project_asset', ['asset_id' => $asset->id]);
        $this->assertNotNull(DB::table('project_issues')->where('id', $issue->id)->value('cancelled_at'));
        $this->get(route('projects.issue.audit', $session))->assertOk()->assertSee(trans('projects.rejected_status'));
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_issues', 2);
    }

    public function test_other_sessions_and_other_projects_cannot_issue_a_pending_asset(): void
    {
        [, $project,$worker,$asset,$session] = $this->context();
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $otherProject = Project::factory()->create();
        $this->post(route('projects.issue.start'), ['project_id' => $otherProject->id]);
        $other = DB::table('project_issue_sessions')->where('project_id', $otherProject->id)->first()->id;
        $this->post(route('projects.issue.store', $other), $this->data($worker, $asset, $otherProject))->assertSessionHasErrors('asset');
        $this->assertDatabaseCount('project_issues', 1);
    }

    public function test_required_return_date_and_review_fail_without_reserving(): void
    {
        [, $project,$worker,$asset,$session] = $this->context();
        $data = $this->data($worker, $asset, $project);
        foreach (['expected_checkin', 'reviewed'] as $field) {
            $bad = $data;
            unset($bad[$field]);
            $this->post(route('projects.issue.store', $session), $bad)->assertSessionHasErrors($field);
        }
        $data['expected_checkin'] = $project->end_date->addDay()->toDateString();
        $this->post(route('projects.issue.store', $session), $data)->assertSessionHasErrors('expected_checkin');
        $this->assertDatabaseCount('project_asset', 0);
        $this->assertDatabaseCount('project_issues', 0);
    }

    public function test_audit_snapshots_survive_inventory_edits_and_are_visible_to_other_issuers(): void
    {
        [, $project,$worker,$asset,$session] = $this->context();
        $original = $asset->serial;
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $asset->serial = 'CHANGED-SERIAL';
        $asset->save();
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('projects.issue.show', $session))->assertNotFound();
        $this->get(route('projects.issue.audit', $session))->assertOk()->assertSee($original)->assertSee($worker->display_name);
    }

    public function test_notice_targets_selected_employee_with_acceptance_link_and_status(): void
    {
        Notification::fake();
        [, $project,$worker,$asset,$session] = $this->context();
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->first();
        SendProjectIssueNoticeAction::run($issue->id);
        Notification::assertSentTo($worker, ProjectIssueAcceptanceNotification::class, function ($notification) use ($issue) {
            return $notification->acceptanceId === $issue->acceptance_id;
        });
        $this->assertContains(DB::table('project_issues')->value('notification_status'), ['demo_logged', 'sent']);
    }

    public function test_project_column_filters_cover_all_rows_and_combine_conditions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Project::factory()->count(21)->create(['name' => 'A directory project', 'status' => 'active']);
        $target = Project::factory()->create(['name' => 'Z final project', 'status' => 'ended']);
        $url = route('projects.index', ['table' => 1]);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 22);
        $filters = ['name' => ['op' => 'in', 'values' => [$target->name]], 'status' => ['op' => 'in', 'values' => [trans('projects.ended')]]];
        $this->getJson($url.'&'.http_build_query(['limit' => 1, 'column_filters' => json_encode($filters)]))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.name', $target->name);
        $filters['assets_count'] = ['op' => 'gt', 'value' => '0'];
        $this->getJson($url.'&'.http_build_query(['column_filters' => json_encode($filters)]))->assertOk()->assertJsonPath('total', 0);
        $this->getJson($url.'&column_filter_field=status')->assertOk()->assertJsonFragment(['values' => [trans('projects.active'), trans('projects.ended')]]);
        $this->getJson($url.'&'.http_build_query(['column_filters' => json_encode(['private_field' => ['op' => 'blank']])]))->assertJsonPath('status', 'error');
        $this->actingAs(User::factory()->create());
        $this->getJson($url)->assertForbidden();
        $this->getJson($url.'&column_filter_meta=1')->assertForbidden();
    }

    public function test_directory_filters_and_project_details_use_the_same_allocated_inventory(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $project = Project::factory()->create(['status' => 'active', 'start_date' => today()->subMonth(), 'end_date' => today()->addDays(14)]);
        $later = Project::factory()->create(['status' => 'active', 'end_date' => today()->addDays(15)]);
        Project::factory()->create(['status' => 'ended', 'end_date' => today()->addDays(2)]);
        $office = \App\Models\Location::factory()->create(['name' => 'Project test office', 'currency' => 'ZAR']);
        $employee = User::factory()->create(['location_id' => $office->id, 'jobtitle' => 'Field Supervisor']);
        $asset = Asset::factory()->create(['location_id' => $office->id, 'purchase_cost' => 120.50, 'assigned_to' => $employee->id,
            'assigned_type' => User::class, 'expected_checkin' => today()->subDay()]);
        $project->members()->attach($employee);
        $project->assets()->attach($asset, ['original_status_id' => $asset->status_id, 'reserved_by' => auth()->id()]);

        $this->getJson(route('projects.index', ['table' => 1, 'show' => 'ending']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('rows.0.code', $project->code);
        $this->getJson(route('projects.index', ['table' => 1, 'show' => 'attention', 'project_status' => 'active']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('rows.0.code', $project->code)
            ->assertJsonPath('rows.0.assets_count', 1)->assertJsonPath('rows.0.offices_count', 1)
            ->assertJsonPath('rows.0.available_assets_count', 0)
            ->assertJsonPath('rows.0.attention_count', 1)->assertJsonPath('rows.0.assets_by_status.0.count', 1)
            ->assertJsonPath('rows.0.purchase_values.0', 'R 120.50');
        $this->getJson(route('projects.index', ['table' => 1, 'show' => 'attention', 'project_status' => 'planned']))
            ->assertOk()->assertJsonPath('total', 0);
        $this->get(route('projects.show', [$project, 'tab' => 'locations']))->assertOk()
            ->assertSee($office->name)->assertSee('R 120.50');
        $this->get(route('projects.show', [$project, 'tab' => 'assets', 'stage' => 'attention', 'search' => $asset->asset_tag]))
            ->assertOk()->assertSee($asset->asset_tag)->assertSee($employee->display_name)->assertSee(trans('projects.overdue'));
        $officeExport = $this->get(route('projects.show', [$project, 'tab' => 'assets', 'office' => $office->id, 'export' => 1]));
        $officeExport->assertDownload('project-office-assets.csv');
        $this->assertStringContainsString($asset->asset_tag, $officeExport->streamedContent());
        $this->get(route('projects.show', [$project, 'tab' => 'people', 'employee' => $employee->id]))->assertOk()
            ->assertSee($employee->display_name)->assertSee('Field Supervisor')->assertSee('R 120.50');
        $this->get(route('projects.show', [$later, 'tab' => 'people', 'employee' => $employee->id]))->assertNotFound();
        $this->get(route('projects.index', ['tab' => 'analytics']))->assertOk()
            ->assertSee(trans('projects.analytics_project_status'))
            ->assertViewHas('analytics', fn ($analytics) => $analytics['project_statuses'] == ['active' => 2, 'ended' => 1]);
    }

    public function test_audit_can_start_another_issue_for_the_same_project(): void
    {
        [$manager, $project, , , $original] = $this->context();
        $this->get(route('projects.issue.audit', $original))->assertOk()
            ->assertSee(trans('projects.issue_another'))
            ->assertSee('action="'.route('projects.issue.start').'"', false)
            ->assertSee('name="project_id" value="'.$project->id.'"', false);
        $this->post(route('projects.issue.start'), ['project_id' => $project->id])->assertSessionHasNoErrors();
        $newSession = DB::table('project_issue_sessions')->where('created_by', $manager->id)->where('id', '!=', $original)->sole();
        $this->assertSame($project->id, (int) $newSession->project_id);
        $this->assertDatabaseHas('project_issue_sessions', ['id' => $original, 'closed_at' => null]);
        $this->get(route('projects.issue.show', $newSession->id))->assertOk()->assertSee('id="issue-worker"', false);
    }

    public function test_company_scope_hides_other_projects_and_employees(): void
    {
        $own = Company::factory()->create();
        $other = Company::factory()->create();
        $visible = Project::factory()->create(['company_id' => $own->id]);
        $hidden = Project::factory()->create(['company_id' => $other->id]);
        $this->settings->enableMultipleFullCompanySupport();
        $this->actingAs(User::factory()->viewAssets()->forCompany($own->id)->create());
        $this->getJson(route('projects.index', ['table' => 1]))->assertOk()->assertJsonFragment(['name' => $visible->name])->assertJsonMissing(['name' => $hidden->name])->assertJsonMissingPath('rows.0.members_count');
        $this->getJson(route('projects.index', ['table' => 1, 'column_filter_meta' => 1]))->assertOk()->assertJsonMissingPath('columns.members_count');
        $this->get(route('projects.show', $hidden))->assertRedirect(route('projects.index'));
    }

    public function test_three_step_flow_shows_notification_status_after_sending(): void
    {
        Notification::fake();
        [, $project, $worker, $asset, $session] = $this->context();
        $this->get(route('projects.issue.show', $session))->assertOk()->assertDontSee('data-issue-panel="3"', false)->assertDontSee('id="issue-handed-over"', false)->assertSee(trans('projects.cancel_issue'));
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertRedirect(route('projects.issue.show', $session));
        $issue = DB::table('project_issues')->first();
        DB::table('project_issues')->where('id', $issue->id)->update(['notification_status' => 'sent']);
        $this->get(route('projects.issue.show', $session))->assertOk()->assertSee(trans('projects.acceptance_email_sent'))->assertSee(trans('projects.acceptance_resume'))->assertDontSee('id="issue-accepted"', false)->assertDontSee('id="issue-handed-over"', false);
        DB::table('project_issues')->where('id', $issue->id)->update(['notification_status' => 'failed']);
        $this->get(route('projects.issue.show', $session))->assertOk()->assertSee(trans('projects.acceptance_email_waiting'))->assertDontSee(trans('projects.acceptance_email_sent'));
    }

    public function test_cancel_empty_session_closes_it_and_blocks_further_issue(): void
    {
        [, $project, $worker, $asset, $session] = $this->context();
        $this->post(route('projects.issue.cancel', $session))->assertRedirect(route('projects.issue.index'));
        $this->assertNotNull(DB::table('project_issue_sessions')->where('id', $session)->value('closed_at'));
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertStatus(409);
        $this->assertNull($asset->fresh()->assigned_to);
    }

    public function test_cancel_pending_issue_restores_inventory_and_stops_old_acceptance_link(): void
    {
        [$manager, $project, $worker, $asset, $session] = $this->context();
        $location = $asset->location_id;
        $status = $asset->status_id;
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->first();
        $this->post(route('projects.issue.cancel', $session))->assertSessionHasNoErrors();
        $this->assertNull($asset->fresh()->assigned_to);
        $this->assertSame($location, $asset->fresh()->location_id);
        $this->assertSame($status, $asset->fresh()->status_id);
        $this->assertTrue($asset->fresh()->availableForCheckout());
        $this->assertNotNull(DB::table('project_issues')->value('cancelled_at'));
        $this->assertFalse(CheckoutAcceptance::find($issue->acceptance_id)->isPending());
        $this->actingAs($worker)->post(route('account.store-acceptance', $issue->acceptance_id), ['asset_acceptance' => 'accepted'])->assertRedirect();
        $this->assertNull($asset->fresh()->assigned_to);
        $this->actingAs($manager)->post(route('projects.issue.cancel', $session))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('project_events', 2);
    }

    public function test_cancel_keeps_earlier_project_reservation_and_can_follow_acceptance(): void
    {
        [, $project, $worker, $asset, $session] = $this->context();
        $project->assets()->attach($asset->id, ['original_status_id' => $asset->status_id, 'reserved_by' => auth()->id()]);
        $this->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->first();
        CheckoutAcceptance::find($issue->acceptance_id)->accept(null);
        $this->post(route('projects.issue.cancel', $session))->assertSessionHasNoErrors();
        $this->assertNull($asset->fresh()->assigned_to);
        $this->assertDatabaseHas('project_asset', ['asset_id' => $asset->id, 'project_id' => $project->id]);
        $this->assertFalse($asset->fresh()->availableForCheckout());
        $this->get(route('projects.issue.audit', $session))->assertOk()->assertSee(trans('projects.issue_cancelled_status'));
    }

    public function test_cancel_does_not_undo_completed_handover_and_rejects_other_issuer(): void
    {
        [$manager, $project, $worker, $asset, $session] = $this->context();
        $this->actingAs(User::factory()->create())->post(route('projects.issue.cancel', $session))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post(route('projects.issue.cancel', $session))->assertNotFound();
        $this->actingAs($manager)->post(route('projects.issue.store', $session), $this->data($worker, $asset, $project))->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->first();
        CheckoutAcceptance::find($issue->acceptance_id)->accept(null);
        $this->post(route('projects.issue.handover', [$session, $issue->id]))->assertSessionHasNoErrors();
        $this->post(route('projects.issue.cancel', $session))->assertSessionHasNoErrors();
        $this->assertEquals($worker->id, $asset->fresh()->assigned_to);
        $this->assertNull(DB::table('project_issues')->value('cancelled_at'));
    }
}
