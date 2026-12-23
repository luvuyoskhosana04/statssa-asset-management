<?php

namespace Tests\Feature\PredefinedKits\Ui;

use App\Models\Accessory;
use App\Models\AssetModel;
use App\Models\Consumable;
use App\Models\License;
use App\Models\PredefinedKit;
use App\Models\User;
use Tests\TestCase;

class UpdatePredefinedKitTest extends TestCase
{
    public function test_page_renders()
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('kits.edit', PredefinedKit::factory()->create()->id))
            ->assertOk()
            ->assertSee('id="kitModelsTable"', false)
            ->assertSee('id="kitLicensesTable"', false)
            ->assertSee('id="kitConsumablesTable"', false)
            ->assertSee('id="kitAccessoriesTable"', false);
    }

    public function test_kit_contents_can_open_their_existing_edit_forms()
    {
        $kit = PredefinedKit::factory()->create();
        $this->actingAs(User::factory()->superuser()->create());

        foreach ([
            'models' => AssetModel::factory()->create(),
            'licenses' => License::factory()->create(),
            'consumables' => Consumable::factory()->create(),
            'accessories' => Accessory::factory()->create(),
        ] as $type => $entry) {
            $kit->{$type}()->attach($entry->id, ['quantity' => 2]);

            $this->get(route('kits.'.$type.'.edit', [$kit, $entry]))
                ->assertOk()
                ->assertSee('name="quantity"', false);
        }
    }

    public function test_stock_snapshot_returns_current_kit_contents_without_the_editor()
    {
        $kit = PredefinedKit::factory()->create();
        $accessory = Accessory::factory()->create(['name' => 'Test kit keyboard']);
        $kit->accessories()->attach($accessory->id, ['quantity' => 2]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('kits.edit', ['kit' => $kit, 'snapshot' => 'stock']))
            ->assertOk()
            ->assertHeader('X-Kit-Snapshot', 'stock')
            ->assertSee('Test kit keyboard')
            ->assertDontSee('id="kitModelsTable"', false);
    }
}
