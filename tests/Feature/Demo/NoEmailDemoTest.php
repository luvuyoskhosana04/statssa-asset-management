<?php

namespace Tests\Feature\Demo;

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Project;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NoEmailDemoTest extends TestCase
{
    public function test_default_and_explicit_mailers_cannot_deliver(): void
    {
        config(['demo.no_email' => true, 'mail.mailers.smtp.transport' => 'array']);
        foreach (['array', 'smtp'] as $mailer) {
            Mail::mailer($mailer)->raw('Demo body', fn ($message) => $message->to('nobody@example.test')->subject('Demo'));
            $this->assertCount(0, Mail::mailer($mailer)->getSymfonyTransport()->messages());
        }
    }

    public function test_mail_notifications_cannot_deliver(): void
    {
        config(['demo.no_email' => true]);
        $user = User::factory()->create();
        $user->notify(new class extends Notification
        {
            public function via($notifiable): array
            {
                return ['mail'];
            }

            public function toMail($notifiable): MailMessage
            {
                throw new \RuntimeException('The demo must stop mail before rendering it.');
            }
        });
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_page_renders_and_response_is_explicitly_a_demo(): void
    {
        $admin = User::factory()->admin()->create();
        $record = CheckoutAcceptance::factory()->pending()->create();
        $this->actingAs($admin)->get(route('demo.acceptances'))->assertOk()->assertSee(trans('demo.acceptance_help'));
        $this->post(route('demo.acceptances.respond', $record), ['response' => 'accepted'])
            ->assertRedirect(route('demo.acceptances'))->assertSessionHas('success', trans('demo.response_saved'));
        $this->assertNotNull($record->fresh()->accepted_at);
        $this->assertStringContainsString('DEMO ONLY', $record->fresh()->note);
        $this->assertEmpty($record->fresh()->signature_filename);
        $this->post(route('demo.acceptances.respond', $record), ['response' => 'accepted'])->assertStatus(409);
    }

    public function test_requires_permission_and_does_not_work_outside_demo(): void
    {
        $record = CheckoutAcceptance::factory()->pending()->create();
        $this->actingAs(User::factory()->create())->get(route('demo.acceptances'))->assertForbidden();
        $this->post(route('demo.acceptances.respond', $record), ['response' => 'accepted'])->assertForbidden();
        config(['demo.no_email' => false]);
        $this->actingAs(User::factory()->admin()->create())->get(route('demo.acceptances'))->assertNotFound();
        $this->post(route('demo.acceptances.respond', $record), ['response' => 'accepted'])->assertNotFound();
        $this->assertNull($record->fresh()->accepted_at);
    }

    public function test_stale_assignment_cannot_be_accepted(): void
    {
        $record = CheckoutAcceptance::factory()->pending()->create();
        $record->checkoutable->forceFill(['assigned_to' => User::factory()->create()->id])->saveOrFail();
        $this->actingAs(User::factory()->admin()->create())->post(route('demo.acceptances.respond', $record), ['response' => 'accepted'])->assertStatus(409);
        $this->assertNull($record->fresh()->accepted_at);
    }

    public function test_decline_remains_available_in_app(): void
    {
        $record = CheckoutAcceptance::factory()->pending()->create();
        $this->actingAs(User::factory()->admin()->create())->post(route('demo.acceptances.respond', $record), ['response' => 'declined'])->assertRedirect(route('demo.acceptances'));
        $this->assertNotNull($record->fresh()->declined_at);
        $this->assertNull($record->checkoutable->fresh()->assigned_to);
    }

    public function test_email_only_actions_report_disabled_instead_of_sent(): void
    {
        User::factory()->admin()->create();
        $this->postJson(route('password.email'), ['email' => 'nobody@example.test'])->assertStatus(409)->assertJsonPath('message', trans('demo.email_disabled'));
    }

    public function test_issuing_allows_employee_without_email_and_does_not_imply_handover(): void
    {
        $admin = User::factory()->admin()->create();
        $project = Project::factory()->create();
        $worker = User::factory()->create(['employee_num' => 'DEMO-001', 'email' => null]);
        $asset = Asset::factory()->create();
        $this->actingAs($admin)->post(route('projects.issue.start'), ['project_id' => $project->id])->assertSessionHasNoErrors();
        $session = DB::table('project_issue_sessions')->where('created_by', $admin->id)->first()->id;
        $this->postJson(route('projects.issue.lookup-employee', $session), ['barcode' => $worker->employee_num])->assertOk()->assertJsonPath('email', null);
        $this->post(route('projects.issue.store', $session), ['worker' => $worker->employee_num, 'asset' => $asset->asset_tag, 'expected_checkin' => $project->end_date->toDateString(), 'reviewed' => 1])->assertSessionHasNoErrors();
        $issue = DB::table('project_issues')->where('session_id', $session)->first();
        $this->assertNotNull($issue);
        \App\Actions\Projects\SendProjectIssueNoticeAction::run($issue->id);
        $this->assertSame('demo_logged', DB::table('project_issues')->where('id', $issue->id)->value('notification_status'));
        $this->post(route('demo.acceptances.respond', $issue->acceptance_id), ['response' => 'accepted'])->assertRedirect(route('demo.acceptances'));
        $this->assertNull(DB::table('project_issues')->where('id', $issue->id)->value('handed_over_at'));
    }
}
