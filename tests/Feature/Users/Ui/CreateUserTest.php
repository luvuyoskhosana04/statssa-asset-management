<?php

namespace Tests\Feature\Users\Ui;

use App\Models\Group;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CreateUserTest extends TestCase
{
    public function test_permission_required_to_create_user()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('users.create'))
            ->assertForbidden();
    }

    public function test_page_renders()
    {
        $this->actingAs(User::factory()->createUsers()->create())
            ->get(route('users.create'))
            ->assertOk()
            ->assertSee('HR employment information')
            ->assertSee('Job Title Description');

    }

    public function test_hr_information_is_saved_and_an_existing_id_number_is_not_exposed_in_the_form()
    {
        $admin = User::factory()->superuser()->create();
        $idNumber = '0000000000001';
        $form = [
            'first_name' => 'QA Test',
            'username' => 'qa-hr-record',
            'hr_information' => [
                'employment_type' => 'contractor',
                'contract_start_date' => '2026-12-01',
            ],
            'id_number' => $idNumber,
        ];

        $this->actingAs($admin)
            ->post(route('users.store'), $form)
            ->assertSessionHasNoErrors();

        $user = User::where('username', 'qa-hr-record')->firstOrFail();
        $this->assertSame($form['hr_information'], $user->hr_information);
        $this->assertSame($idNumber, $user->id_number);
        $this->assertNotSame($idNumber, $user->getRawOriginal('id_number'));
        $this->assertArrayNotHasKey('id_number', $user->toArray());

        $this->get(route('users.edit', $user))
            ->assertOk()
            ->assertSee('An ID number is on file.')
            ->assertDontSee($idNumber);

        $form['id_number'] = '';
        $form['hr_information'] = ['employment_type' => 'permanent'];
        $this->put(route('users.update', $user), $form)->assertSessionHasNoErrors();
        $user->refresh();

        $this->assertSame('permanent', $user->hr_information['employment_type']);
        $this->assertSame('2026-12-01', $user->hr_information['contract_start_date']);
        $this->assertSame($idNumber, $user->id_number);
    }

    public function test_validation_errors_do_not_flash_the_id_number()
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->from(route('users.create'))
            ->post(route('users.store'), [
                'id_number' => 'invalid-input',
                'hr_information' => ['employment_type' => 'other'],
            ])
            ->assertSessionHasErrors(['id_number', 'hr_information.employment_type'])
            ->assertSessionMissing('_old_input.id_number');
    }

    public function test_can_create_user()
    {
        Notification::fake();

        $response = $this->actingAs(User::factory()->createUsers()->viewUsers()->create())
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'first_name' => 'Test First Name',
                'last_name' => 'Test Last Name',
                'username' => 'testuser',
                'password' => 'testpassword1235!!',
                'password_confirmation' => 'testpassword1235!!',
                'activated' => '1',
                'email' => 'foo@example.org',
                'notes' => 'Test Note',
            ])
            ->assertSessionHasNoErrors()
            ->assertStatus(302)
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'first_name' => 'Test First Name',
            'last_name' => 'Test Last Name',
            'username' => 'testuser',
            'activated' => '1',
            'email' => 'foo@example.org',
            'notes' => 'Test Note',

        ]);
        Notification::assertNothingSent();
        $this->followRedirects($response)->assertSee('Success');

    }

    public function test_can_create_and_notify_user()
    {

        Notification::fake();

        $response = $this->actingAs(User::factory()->createUsers()->viewUsers()->create())
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'first_name' => 'Test First Name',
                'last_name' => 'Test Last Name',
                'username' => 'testuser',
                'password' => 'testpassword1235!!',
                'password_confirmation' => 'testpassword1235!!',
                'send_welcome' => '1',
                'activated' => '1',
                'email' => 'foo@example.org',
                'notes' => 'Test Note',
            ])
            ->assertSessionHasNoErrors()
            ->assertStatus(302)
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'first_name' => 'Test First Name',
            'last_name' => 'Test Last Name',
            'username' => 'testuser',
            'activated' => '1',
            'email' => 'foo@example.org',
            'notes' => 'Test Note',
        ]);

        $user = User::where('username', 'testuser')->first();
        Notification::assertSentTo($user, WelcomeNotification::class);
        $this->followRedirects($response)->assertSee('Success');

    }

    public function test_non_admin_cannot_grant_admin_or_superuser_permissions_when_creating_user_via_ui()
    {
        $response = $this->actingAs(User::factory()->createUsers()->viewUsers()->create())
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'first_name' => 'Taylor',
                'last_name' => 'Tester',
                'username' => 'taylor-create-ui',
                'password' => 'testpassword1235!!',
                'password_confirmation' => 'testpassword1235!!',
                'permission' => [
                    'admin' => '1',
                    'superuser' => '1',
                    'users.view' => '1',
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertStatus(302)
            ->assertRedirect(route('users.index'));

        $createdUser = User::where('username', 'taylor-create-ui')->firstOrFail();
        $decoded = (array) $createdUser->decodePermissions();

        $this->assertArrayNotHasKey('admin', $decoded, 'Non-admin user should not be able to grant admin during create');
        $this->assertArrayNotHasKey('superuser', $decoded, 'Non-admin user should not be able to grant superuser during create');
        $this->assertEquals(1, $decoded['users.view'] ?? null, 'Non-privileged permissions should still be createable');
        $this->followRedirects($response)->assertSee('Success');
    }

    public function test_non_admin_cannot_assign_groups_when_creating_user_via_ui()
    {
        $group = Group::factory()->create(['permissions' => json_encode(['superuser' => '1'])]);

        $this->actingAs(User::factory()->createUsers()->viewUsers()->create())
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'first_name' => 'Group',
                'last_name' => 'Escalation',
                'username' => 'group-escalation-ui',
                'password' => 'testpassword1235!!',
                'password_confirmation' => 'testpassword1235!!',
                'groups' => [$group->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertStatus(302);

        $createdUser = User::where('username', 'group-escalation-ui')->firstOrFail();
        $this->assertEmpty($createdUser->groups, 'Non-admin should not be able to assign groups during user create');
    }

    public function test_superuser_can_assign_groups_when_creating_user_via_ui()
    {
        $group = Group::factory()->create(['name' => 'Test Privileged Group']);

        $this->actingAs(User::factory()->superuser()->create())
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'first_name' => 'Group',
                'last_name' => 'Member',
                'username' => 'group-member-ui',
                'password' => 'testpassword1235!!',
                'password_confirmation' => 'testpassword1235!!',
                'groups' => [$group->id],
            ])
            ->assertSessionHasNoErrors()
            ->assertStatus(302);

        $createdUser = User::where('username', 'group-member-ui')->firstOrFail();
        $this->assertTrue($createdUser->groups->contains($group->id), 'Superuser should be able to assign groups during user create');
    }

    public function test_admin_cannot_grant_superuser_permission_when_creating_user_via_ui()
    {
        $response = $this->actingAs(User::factory()->admin()->createUsers()->viewUsers()->create())
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'first_name' => 'Alex',
                'last_name' => 'Admin',
                'username' => 'alex-create-ui',
                'password' => 'testpassword1235!!',
                'password_confirmation' => 'testpassword1235!!',
                'permission' => [
                    'admin' => '1',
                    'superuser' => '1',
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertStatus(302)
            ->assertRedirect(route('users.index'));

        $createdUser = User::where('username', 'alex-create-ui')->firstOrFail();
        $decoded = (array) $createdUser->decodePermissions();

        $this->assertSame('1', (string) ($decoded['admin'] ?? null), 'Admin should be able to grant admin during create');
        $this->assertArrayNotHasKey('superuser', $decoded, 'Admin should not be able to grant superuser during create');
        $this->followRedirects($response)->assertSee('Success');
    }
}
