<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CampaignSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulation_records_only_contacts_with_current_marketing_permission_in_that_workspace(): void
    {
        Mail::fake();
        [$user, $workspace] = $this->makeWorkspace('northstar');
        $eligible = $this->makeContact($workspace, 'eligible@example.test', 'subscribed', true);
        $this->makeContact($workspace, 'unknown@example.test', 'unknown', false);
        $this->makeContact($workspace, 'unsubscribed@example.test', 'unsubscribed', false);
        [, $otherWorkspace] = $this->makeWorkspace('other-company');
        $this->makeContact($otherWorkspace, 'other@example.test', 'subscribed', true);

        $campaign = $workspace->campaigns()->create([
            'created_by' => $user->id,
            'name' => 'Welcome',
            'subject' => 'Hello {{first_name|there}}',
            'body' => 'Hello {{first_name|there}} from {{company|our team}}',
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->post(route('workspace.campaigns.simulate', [$workspace, $campaign]))
            ->assertRedirect();

        $this->assertDatabaseCount('deliveries', 1);
        $this->assertDatabaseHas('deliveries', [
            'workspace_id' => $workspace->id,
            'contact_id' => $eligible->id,
            'recipient_email' => 'eligible@example.test',
            'personalized_subject' => 'Hello there',
            'status' => 'simulated',
        ]);
        $this->assertDatabaseMissing('deliveries', ['recipient_email' => 'other@example.test']);
        $this->assertDatabaseHas('campaigns', ['id' => $campaign->id, 'status' => 'simulated']);
        Mail::assertNothingOutgoing();
    }

    public function test_member_cannot_open_another_company_workspace(): void
    {
        [$user] = $this->makeWorkspace('northstar');
        [, $otherWorkspace] = $this->makeWorkspace('other-company');

        $this->actingAs($user)
            ->get(route('workspace.dashboard', $otherWorkspace))
            ->assertForbidden();
    }

    public function test_viewer_cannot_create_a_campaign(): void
    {
        [, $workspace] = $this->makeWorkspace('northstar');
        $viewer = User::query()->create([
            'name' => 'Read-only reviewer',
            'email' => 'viewer@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace->users()->attach($viewer->id, ['role' => 'viewer']);

        $this->actingAs($viewer)
            ->post(route('workspace.campaigns.store', $workspace), [
                'name' => 'Blocked campaign',
                'subject' => 'Hello',
                'body' => 'This should not be saved.',
                'permission_confirmed' => '1',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('campaigns', 0);
    }

    private function makeWorkspace(string $slug): array
    {
        $user = User::query()->create([
            'name' => 'Workspace admin',
            'email' => $slug . '@example.test',
            'password' => 'a-strong-password-here',
            'active' => true,
        ]);
        $workspace = Workspace::query()->create([
            'name' => $slug,
            'slug' => $slug,
            'status' => 'active',
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        return [$user, $workspace];
    }

    private function makeContact(Workspace $workspace, string $email, string $status, bool $grant): Contact
    {
        $contact = $workspace->contacts()->create([
            'email' => $email,
            'canonical_email' => $email,
            'first_name' => '',
            'company' => '',
            'tags' => [],
            'status' => $status,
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
