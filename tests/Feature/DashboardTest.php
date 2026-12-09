<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Project;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    public function test_users_with_no_visibility_are_redirected_to_own_assets(): void
    {
        // A regular user with no view grants on any HasCalendarEvents
        // adopter fails the canViewUsersAndCheckoutables gate and
        // still lands on their own /account/view-assets page, matching
        // the pre-widening behavior for people with no read access.
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertRedirect(route('view-assets'));
    }

    public function test_admin_sees_reporting_dashboard_without_legacy_cards(): void
    {
        Asset::factory()->count(2)->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertViewIs('dashboard')
            ->assertSee('id="dashboard-insights"', false)
            ->assertSee('data-insight-chart="statuses"', false)
            ->assertDontSee('Active assets, excluding archived and deleted records')
            ->assertDontSee('dashboard small-box', false)
            ->assertDontSee('dashboard-today-calendar', false)
            ->assertSee('id="dashboard-activity-table"', false)
            ->assertDontSee('id="dashLowStock"', false)
            ->assertDontSee('id="dashboard-pending-offboarding"', false)
            ->assertDontSee('wire:lazy', false);
    }

    public function test_non_admin_with_view_asset_sees_dashboard_without_top_boxes(): void
    {
        // A user with `assets.view` passes canViewUsersAndCheckoutables
        // (Asset is a HasCalendarEvents source) and gets the widget
        // section of the dashboard. The top-boxes row and the empty-
        // inventory shortcut both live behind the admin-only wrapper
        // and must not render.
        $viewer = User::factory()->viewAssets()->create();

        $response = $this->actingAs($viewer)
            ->get(route('home'))
            ->assertOk()
            ->assertViewIs('dashboard');

        // The top-box row wraps each cell in a "dashboard small-box"
        // div. Absence of that class in the rendered HTML proves the
        // admin-only region did not render.
        $response->assertDontSee('dashboard small-box', false);

        // The empty-inventory shortcut headline (only appears for
        // admins on empty installs) must also be absent for
        // non-admins regardless of inventory state.
        $response->assertDontSee(trans('general.dashboard_empty'), false);
    }

    public function test_kpi_actions_open_the_matching_inventory(): void
    {
        $viewer = User::factory()->admin()->create();
        $ready = Statuslabel::factory()->readyToDeploy()->create();
        $model = AssetModel::factory()->create();
        $attributes = ['model_id' => $model->id, 'status_id' => $ready->id];
        $available = Asset::factory()->create($attributes);
        $checkedOut = Asset::factory()->assignedToUser()->create($attributes);
        $reserved = Asset::factory()->create($attributes);
        Project::factory()->create()->assets()->attach($reserved->id, [
            'original_status_id' => $reserved->status_id, 'reserved_by' => $viewer->id,
        ]);
        Asset::factory()->assignedToUser()->create(['status_id' => Statuslabel::factory()->archived()->create()->id]);
        Asset::factory()->assignedToUser()->create($attributes)->delete();
        Asset::factory()->create(['status_id' => $ready->id]);
        $checkedOutFilters = ['status_type' => 'ActiveCheckedOut'];
        $availableFilters = ['status_type' => 'AvailableForDeployment', 'category_id' => $model->category_id];

        $this->actingAs($viewer)->get(route('home'))->assertOk()
            ->assertSee(route('hardware.index', $checkedOutFilters))
            ->assertSee(route('hardware.index', ['status_type' => 'AvailableForDeployment']));
        $this->get(route('hardware.index', $availableFilters))->assertOk()
            ->assertSee(route('api.assets.index', $availableFilters));

        $this->actingAsForApi($viewer)
            ->getJson(route('api.assets.index', $checkedOutFilters))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $checkedOut->id);
        $this->getJson(route('api.assets.index', $availableFilters))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $available->id);
    }

    public function test_overview_gauge_counts_location_and_user_checkouts_and_project_reservations_once(): void
    {
        $viewer = User::factory()->admin()->create();
        $ready = Statuslabel::factory()->readyToDeploy()->create();
        $out = Statuslabel::factory()->create(['name' => 'Out of service']);
        $parent = Asset::factory()->create(['status_id' => Statuslabel::factory()->archived()->create()->id]);
        $inventory = Asset::factory()->state(['status_id' => $ready->id]);
        $inventory->create();
        $checkedOut = $inventory->assignedToUser($viewer)->create();
        $inventory->assignedToLocation()->create();
        $reserved = $inventory->create();
        $inventory->create(['assigned_to' => $parent->id, 'assigned_type' => Asset::class]);
        $unavailable = $inventory->assignedToUser($viewer)->create(['status_id' => $out->id]);
        $project = Project::factory()->create();
        foreach ([$reserved, $checkedOut, $unavailable] as $asset) {
            $project->assets()->attach($asset->id, [
                'original_status_id' => $asset->status_id, 'reserved_by' => $viewer->id,
            ]);
        }

        $this->actingAs($viewer)->get(route('home', ['tab' => 'overview']))
            ->assertOk()
            ->assertSee('Checked Out to Locations, Users & Reserved for Projects')
            ->assertSee('aria-label="Assets deployed: 75%"', false)
            ->assertSee('3 of 4 eligible assets deployed');
    }

    public function test_province_drill_down_includes_rooms_with_an_inherited_province(): void
    {
        $viewer = User::factory()->admin()->create();
        $headOffice = Location::factory()->create(['state' => 'Gauteng', 'currency' => 'ZAR', 'location_kind' => 'head_office']);
        $district = Location::factory()->create(['state' => null, 'parent_id' => $headOffice->id, 'location_kind' => 'district']);
        $room = Location::factory()->create(['state' => null, 'currency' => 'ZAR', 'parent_id' => $district->id, 'location_kind' => 'room']);
        $other = Location::factory()->create(['state' => 'Western Cape', 'currency' => 'ZAR']);
        $ready = Statuslabel::factory()->readyToDeploy()->create();
        $inventory = Asset::factory()->state(['status_id' => $ready->id]);
        $priced = $inventory->create(['location_id' => $room->id, 'purchase_cost' => 25]);
        $inventory->create(['location_id' => $headOffice->id, 'purchase_cost' => null]);
        $inventory->create(['location_id' => $other->id, 'purchase_cost' => 50]);
        $unlocated = $inventory->create(['location_id' => null]);

        $filters = ['status_type' => 'Active', 'chart_group' => 'province', 'chart_value' => 'gauteng'];
        $this->actingAsForApi($viewer)->getJson(route('api.assets.index', $filters))
            ->assertOk()->assertJsonPath('total', 2);
        $this->getJson(route('api.assets.index', $filters + ['chart_currency' => 'ZAR']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $priced->id);
        $this->getJson(route('api.assets.index', array_replace($filters, ['chart_value' => '_unspecified'])))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $unlocated->id);
    }

    public function test_dashboard_chart_filters_match_active_assets_and_recorded_value(): void
    {
        $viewer = User::factory()->admin()->create();
        $ready = Statuslabel::factory()->readyToDeploy()->create();
        $location = Location::factory()->create(['currency' => 'ZAR']);
        $foreign = Location::factory()->create(['currency' => 'USD']);
        $model = AssetModel::factory()->for(Manufacturer::factory())->create();
        $assets = Asset::factory()->state(['status_id' => $ready->id, 'model_id' => $model->id]);
        $priced = $assets->create(['purchase_cost' => 2500, 'location_id' => $location->id]);
        $unpriced = $assets->create(['purchase_cost' => null, 'location_id' => $location->id]);
        $assets->create(['purchase_cost' => 100, 'location_id' => $foreign->id]);
        $assets->create(['purchase_cost' => 100, 'location_id' => $location->id, 'status_id' => Statuslabel::factory()->archived()->create()->id]);
        Project::factory()->create()->assets()->attach($unpriced->id, [
            'original_status_id' => $ready->id, 'reserved_by' => $viewer->id,
        ]);

        $this->actingAsForApi($viewer);
        $active = ['status_type' => 'Active'];
        $this->getJson(route('api.assets.index', $active + ['chart_group' => 'status', 'chart_value' => trans('projects.reserved_stock')]))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $unpriced->id);
        $this->getJson(route('api.assets.index', $active + ['chart_group' => 'category', 'chart_value' => $model->category_id]))
            ->assertOk()->assertJsonPath('total', 3);
        $this->getJson(route('api.assets.index', $active + ['chart_group' => 'location', 'chart_value' => $location->id]))
            ->assertOk()->assertJsonPath('total', 2);

        $valueFilters = $active + ['chart_currency' => 'ZAR'];
        foreach (['location' => $location->id, 'manufacturer' => $model->manufacturer_id, 'department' => 'none'] as $group => $value) {
            $this->getJson(route('api.assets.index', $valueFilters + ['chart_group' => $group, 'chart_value' => $value]))
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $priced->id)
                ->assertJsonPath('rows.0.dashboard_recorded_value', 'R 2,500.00');
        }
    }

    public function test_attention_links_open_filtered_asset_and_offboarding_records(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 15)->startOfDay());
        $viewer = User::factory()->admin()->create(['end_date' => null]);
        $active = Statuslabel::factory()->readyToDeploy()->create();
        $archived = Statuslabel::factory()->archived()->create();
        $holder = User::factory()->create(['end_date' => null]);
        $checkedOut = Asset::factory()->state(['assigned_to' => $holder->id, 'assigned_type' => User::class]);
        $due = $checkedOut->create(['status_id' => $active->id, 'expected_checkin' => today()]);
        $overdue = $checkedOut->create(['status_id' => $active->id, 'expected_checkin' => today()->subDay()]);
        $checkedOut->create(['status_id' => $archived->id, 'expected_checkin' => today()]);
        $checkedOut->create(['status_id' => $active->id, 'expected_checkin' => today()->addDays(14)]);
        $warranty = Asset::factory()->create(['status_id' => $active->id, 'purchase_date' => today()->subMonth()->toDateString(), 'warranty_months' => 1]);
        Asset::factory()->create(['status_id' => $archived->id, 'purchase_date' => today()->subMonth()->toDateString(), 'warranty_months' => 1]);
        $person = User::factory()->create(['end_date' => today()->addDays(13)->toDateString()]);
        User::factory()->create(['end_date' => today()->addDays(14)->toDateString()]);
        User::factory()->create(['end_date' => today()->toDateString()])->delete();

        $this->actingAs($viewer)->get(route('home'))->assertOk()
            ->assertSee(route('hardware.index', ['status_type' => 'ReturnsDue']))
            ->assertSee(route('hardware.index', ['status_type' => 'ReturnsOverdue']))
            ->assertSee(route('hardware.index', ['status_type' => 'ExpiringWarranties']))
            ->assertSee(route('users.index', ['offboarding' => 'upcoming']));
        $this->get(route('hardware.index', ['status_type' => 'ExpiringWarranties']))->assertOk()
            ->assertSee('attentionExpiringWarrantiesListingTable');
        $this->get(route('users.index', ['offboarding' => 'upcoming']))->assertOk()
            ->assertSee('upcomingOffboardingListingTable');

        $this->actingAsForApi($viewer);
        foreach (['ReturnsDue' => $due, 'ReturnsOverdue' => $overdue, 'ExpiringWarranties' => $warranty] as $filter => $asset) {
            $response = $this->getJson(route('api.assets.index', ['status_type' => $filter]))->assertOk();
            $this->assertSame(1, $response->json('total'), $filter);
            $response->assertJsonPath('rows.0.id', $asset->id);
        }
        $this->getJson(route('api.users.index', ['offboarding' => 'upcoming']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $person->id);
    }

    public function test_empty_inventory_still_renders_reporting_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('id="dashboard-insights"', false)
            ->assertDontSee(trans('general.dashboard_empty'), false);
    }

    public function test_accessory_only_viewer_sees_permission_context_instead_of_blank_dashboard(): void
    {
        $this->actingAs(User::factory()->viewAccessories()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee(trans('presentation.reporting_unavailable'))
            ->assertDontSee('id="dashboard-insights"', false)
            ->assertDontSee('dashboard small-box', false);
    }

    public function test_quick_actions_only_expose_permitted_view_links_to_scoped_viewers(): void
    {
        $response = $this->actingAs(User::factory()->viewAccessories()->create())->get(route('home'))->assertOk();
        preg_match('/<nav[^>]+id="quick-actions-panel".*?<\/nav>/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches);
        $this->assertStringContainsString(route('accessories.index'), $matches[0]);
        $this->assertStringNotContainsString(route('hardware.index'), $matches[0]);
        $this->assertStringNotContainsString('data-quick-action-group="create"', $matches[0]);
    }

    public function test_admin_quick_actions_include_existing_creation_destinations(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->get(route('home'))->assertOk();
        preg_match('/<nav[^>]+id="quick-actions-panel".*?<\/nav>/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches);
        $this->assertStringContainsString('data-quick-action-group="view"', $matches[0]);
        $this->assertStringContainsString('data-quick-action-group="create"', $matches[0]);
        foreach (['hardware', 'licenses', 'accessories', 'consumables', 'components', 'users'] as $route) {
            $this->assertStringContainsString(route($route.'.index'), $matches[0]);
            $this->assertStringContainsString(route($route.'.create'), $matches[0]);
        }
    }
}
