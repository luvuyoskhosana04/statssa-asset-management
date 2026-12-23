<?php

namespace Tests\Feature\PredefinedKits\Ui;

use App\Models\User;
use Tests\TestCase;

class CreatePredefinedKitTest extends TestCase
{
    public function test_page_renders()
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('kits.create'))
            ->assertOk();
    }

    public function test_saving_confirms_the_created_kit_by_name()
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->followingRedirects()
            ->post(route('kits.store'), ['name' => 'Field equipment kit'])
            ->assertOk()
            ->assertSee('Kit “Field equipment kit” was created.');
    }
}
