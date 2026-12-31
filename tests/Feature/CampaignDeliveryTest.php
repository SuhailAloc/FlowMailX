<?php

namespace Tests\Feature;

use App\Jobs\DispatchScheduledCampaign;
use App\Jobs\SendCampaignDelivery;
use App\Mail\CampaignMessage;
use App\Models\Campaign;
use App\Models\CampaignAttachment;
use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\Delivery;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Campaigns\CampaignService;
use App\Modules\Campaigns\EmailDeliveryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CampaignDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_attachment_is_private_and_queued_delivery_sends_only_permissioned_contacts(): void
    {
        $this->enableFakeSmtp();
        Storage::fake('local');
        Queue::fake();
        Mail::fake();
        [$user, $workspace] = $this->makeWorkspace();
        $eligible = $this->makeContact($workspace, 'eligible@example.test', true);
        $this->makeContact($workspace, 'unknown@example.test', false);

        $this->actingAs($user)
            ->post(route('workspace.campaigns.store', $workspace), [
                'name' => 'Product launch',
                'subject' => 'A note for {{first_name|you}}',
                'body' => 'Here is the launch information.',
                'permission_confirmed' => '1',
                'attachments' => [UploadedFile::fake()->createWithContent('launch-notes.txt', 'Launch details')],
            ])
            ->assertRedirect();

        $campaign = Campaign::query()->firstOrFail();
        $attachment = CampaignAttachment::query()->firstOrFail();
        $this->assertSame('launch-notes.txt', $attachment->original_name);
        Storage::disk('local')->assertExists($attachment->disk_path);
        $this->get(route('workspace.campaigns.show', [$workspace, $campaign]))
            ->assertOk()
            ->assertSee('launch-notes.txt');

        $this->actingAs($user)
            ->post(route('workspace.campaigns.send', [$workspace, $campaign]))
            ->assertRedirect();

        $delivery = Delivery::query()->firstOrFail();
        $this->assertSame($eligible->id, $delivery->contact_id);
        $this->assertSame('queued', $delivery->status);
        $this->assertSame('queued', $campaign->fresh()->status);
        $this->assertDatabaseCount('deliveries', 1);
        Queue::assertPushed(SendCampaignDelivery::class, 1);
        Mail::assertNothingOutgoing();

        (new SendCampaignDelivery($delivery->id))->handle(app(EmailDeliveryStatus::class));

        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertSame('sent', $campaign->fresh()->status);
        Mail::assertSent(CampaignMessage::class, fn (CampaignMessage $mail): bool => count($mail->attachments()) === 1);
    }

    public function test_inline_campaign_image_is_embedded_in_html_and_not_sent_as_a_regular_attachment(): void
    {
        $this->enableFakeSmtp();
        Storage::fake('local');
        Queue::fake();
        Mail::fake();
        [$user, $workspace] = $this->makeWorkspace();
        $this->makeContact($workspace, 'inline@example.test', true);

        $this->actingAs($user)
            ->post(route('workspace.campaigns.store', $workspace), [
                'name' => 'Image announcement',
                'subject' => 'A visual update',
                'body' => "Here is the image:\n\n[[inline-image-1]]",
                'permission_confirmed' => '1',
                'inline_images' => [UploadedFile::fake()->image('announcement.png', 100, 80)],
                'attachments' => [UploadedFile::fake()->createWithContent('details.txt', 'More information')],
            ])
            ->assertRedirect();

        $campaign = Campaign::query()->firstOrFail();
        $this->assertDatabaseHas('campaign_attachments', [
            'campaign_id' => $campaign->id,
            'original_name' => 'announcement.png',
            'is_inline' => true,
        ]);
        $this->assertDatabaseHas('campaign_attachments', [
            'campaign_id' => $campaign->id,
            'original_name' => 'details.txt',
            'is_inline' => false,
        ]);

        $this->actingAs($user)
            ->post(route('workspace.campaigns.send', [$workspace, $campaign]))
            ->assertRedirect();
        $delivery = Delivery::query()->firstOrFail();
        (new SendCampaignDelivery($delivery->id))->handle(app(EmailDeliveryStatus::class));

        Mail::assertSent(CampaignMessage::class, function (CampaignMessage $mail): bool {
            $this->assertCount(1, $mail->attachments());
            $html = $mail->render();
            $this->assertMatchesRegularExpression('/src="(?:cid:|data:image\/png;base64,)/', $html);
            $this->assertStringNotContainsString('[[inline-image-1]]', $html);

            return true;
        });
    }

    public function test_inline_image_upload_requires_a_matching_body_marker(): void
    {
        Storage::fake('local');
        [$user, $workspace] = $this->makeWorkspace();

        $this->actingAs($user)
            ->from(route('workspace.campaigns', $workspace))
            ->post(route('workspace.campaigns.store', $workspace), [
                'name' => 'Missing marker',
                'subject' => 'A visual update',
                'body' => 'No image marker here.',
                'permission_confirmed' => '1',
                'inline_images' => [UploadedFile::fake()->image('announcement.png', 100, 80)],
            ])
            ->assertRedirect(route('workspace.campaigns', $workspace))
            ->assertSessionHasErrors('inline_images');

        $this->assertDatabaseCount('campaigns', 0);
        $this->assertDatabaseCount('campaign_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_campaign_schedule_converts_user_timezone_and_queues_deliveries_only_when_due(): void
    {
        $this->enableFakeSmtp();
        Queue::fake();
        Mail::fake();
        [$user, $workspace] = $this->makeWorkspace();
        $this->makeContact($workspace, 'scheduled@example.test', true);
        $campaign = $workspace->campaigns()->create([
            'created_by' => $user->id,
            'name' => 'Scheduled launch',
            'subject' => 'A scheduled note',
            'body' => 'A message.',
            'status' => 'draft',
        ]);
        $localScheduledAt = CarbonImmutable::now('America/Los_Angeles')->addDays(2)->startOfMinute();

        $this->actingAs($user)
            ->get(route('workspace.campaigns.show', [$workspace, $campaign]))
            ->assertOk()
            ->assertSee('Send at')
            ->assertSee('name="scheduled_at"', false)
            ->assertSee('data-schedule-timezone', false);

        $this->actingAs($user)
            ->post(route('workspace.campaigns.schedule', [$workspace, $campaign]), [
                'scheduled_at' => $localScheduledAt->format('Y-m-d\TH:i'),
                'timezone' => 'America/Los_Angeles',
            ])
            ->assertRedirect();

        $scheduledCampaign = $campaign->fresh();
        $this->assertSame('scheduled', $scheduledCampaign->status);
        $this->assertSame('America/Los_Angeles', $scheduledCampaign->scheduled_timezone);
        $this->assertSame($localScheduledAt->utc()->toDateTimeString(), $scheduledCampaign->scheduled_at->toDateTimeString());
        $this->assertDatabaseCount('deliveries', 0);
        Queue::assertPushed(DispatchScheduledCampaign::class, 1);

        $scheduledCampaign->update(['scheduled_at' => now()->subMinute()]);
        (new DispatchScheduledCampaign($scheduledCampaign->id))->handle(
            app(CampaignService::class),
            app(EmailDeliveryStatus::class),
        );

        $this->assertSame('queued', $scheduledCampaign->fresh()->status);
        $this->assertDatabaseCount('deliveries', 1);
        Queue::assertPushed(SendCampaignDelivery::class, 1);
        Mail::assertNothingOutgoing();
    }

    public function test_schedule_persists_a_database_job_with_the_selected_availability_time(): void
    {
        $this->enableFakeSmtp();
        [$user, $workspace] = $this->makeWorkspace();
        $campaign = $workspace->campaigns()->create([
            'created_by' => $user->id,
            'name' => 'Database queued schedule',
            'subject' => 'A scheduled note',
            'body' => 'A message.',
            'status' => 'draft',
        ]);
        $scheduledAt = CarbonImmutable::now('UTC')->addDay()->startOfMinute();

        $this->actingAs($user)
            ->post(route('workspace.campaigns.schedule', [$workspace, $campaign]), [
                'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i'),
                'timezone' => 'UTC',
            ])
            ->assertRedirect();

        $queuedJob = DB::table('jobs')->first();
        $this->assertNotNull($queuedJob);
        $this->assertSame($scheduledAt->timestamp, (int) $queuedJob->available_at);
        $this->assertSame('scheduled', $campaign->fresh()->status);
    }

    public function test_canceling_a_scheduled_campaign_prevents_its_delayed_job_from_sending(): void
    {
        $this->enableFakeSmtp();
        Queue::fake();
        [$user, $workspace] = $this->makeWorkspace();
        $this->makeContact($workspace, 'canceled@example.test', true);
        $campaign = $workspace->campaigns()->create([
            'created_by' => $user->id,
            'name' => 'Canceled schedule',
            'subject' => 'Do not send',
            'body' => 'A message.',
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->post(route('workspace.campaigns.schedule', [$workspace, $campaign]), [
                'scheduled_at' => now()->addHour()->format('Y-m-d\TH:i'),
                'timezone' => 'UTC',
            ])
            ->assertRedirect();
        $this->post(route('workspace.campaigns.cancel-schedule', [$workspace, $campaign]))
            ->assertRedirect();

        $canceledCampaign = $campaign->fresh();
        $this->assertSame('draft', $canceledCampaign->status);
        $this->assertNull($canceledCampaign->scheduled_at);
        (new DispatchScheduledCampaign($campaign->id))->handle(
            app(CampaignService::class),
            app(EmailDeliveryStatus::class),
        );

        $this->assertDatabaseCount('deliveries', 0);
        Queue::assertNotPushed(SendCampaignDelivery::class);
    }

    public function test_send_button_cannot_use_log_mailer_as_a_fake_success(): void
    {
        config(['mail.live_delivery_enabled' => false, 'mail.default' => 'log']);
        Queue::fake();
        [$user, $workspace] = $this->makeWorkspace();
        $campaign = $workspace->campaigns()->create([
            'created_by' => $user->id,
            'name' => 'Blocked send',
            'subject' => 'Do not send',
            'body' => 'This must remain a draft.',
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->from(route('workspace.campaigns.show', [$workspace, $campaign]))
            ->post(route('workspace.campaigns.send', [$workspace, $campaign]))
            ->assertRedirect(route('workspace.campaigns.show', [$workspace, $campaign]))
            ->assertSessionHasErrors('mail');

        $this->assertSame('draft', $campaign->fresh()->status);
        $this->assertDatabaseCount('deliveries', 0);
        Queue::assertNothingPushed();
    }

    public function test_worker_rechecks_marketing_permission_before_smtp_handoff(): void
    {
        $this->enableFakeSmtp();
        Mail::fake();
        [, $workspace] = $this->makeWorkspace();
        $contact = $this->makeContact($workspace, 'withdrawn@example.test', true);
        $campaign = $workspace->campaigns()->create([
            'created_by' => $workspace->users()->firstOrFail()->id,
            'name' => 'Permission check',
            'subject' => 'Hello',
            'body' => 'A message.',
            'status' => 'queued',
        ]);
        $delivery = Delivery::query()->create([
            'workspace_id' => $workspace->id,
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'recipient_email' => $contact->email,
            'status' => 'queued',
            'personalized_subject' => 'Hello',
            'personalized_body' => 'A message.',
        ]);
        $contact->update(['status' => 'unsubscribed']);
        $contact->consentEvents()->create([
            'workspace_id' => $workspace->id,
            'purpose' => 'marketing',
            'status' => 'withdrawn',
            'source' => 'test',
            'occurred_at' => now(),
        ]);

        (new SendCampaignDelivery($delivery->id))->handle(app(EmailDeliveryStatus::class));

        $this->assertSame('suppressed', $delivery->fresh()->status);
        Mail::assertNothingOutgoing();
    }

    private function enableFakeSmtp(): void
    {
        config([
            'mail.live_delivery_enabled' => true,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.flowmailx.test',
            'mail.mailers.smtp.port' => 587,
            'mail.from.address' => 'mailer@flowmailx.com',
            'queue.default' => 'database',
            'queue.connections.database.connection' => null,
        ]);
    }

    private function makeWorkspace(): array
    {
        $user = User::query()->create([
            'name' => 'Workspace admin',
            'email' => 'admin@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        return [$user, $workspace];
    }

    private function makeContact(Workspace $workspace, string $email, bool $grant): Contact
    {
        $contact = $workspace->contacts()->create([
            'email' => $email,
            'canonical_email' => $email,
            'status' => $grant ? 'subscribed' : 'unknown',
            'tags' => [],
        ]);

        if ($grant) {
            ConsentEvent::query()->create([
                'workspace_id' => $workspace->id,
                'contact_id' => $contact->id,
                'purpose' => 'marketing',
                'status' => 'granted',
                'source' => 'signup form',
                'occurred_at' => now(),
            ]);
        }

        return $contact;
    }
}
