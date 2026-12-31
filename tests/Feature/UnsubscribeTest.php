<?php

namespace Tests\Feature;

use App\Models\ConsentEvent;
use App\Models\Contact;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UnsubscribeTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_unsubscribe_records_withdrawal_and_suppresses_contact(): void
    {
        [$workspace, $contact] = $this->makeSubscribedContact();
        $url = URL::signedRoute('unsubscribe.process', ['contact' => $contact->id]);

        $this->post($url)->assertOk()->assertSee('You’re unsubscribed');

        $this->assertSame('unsubscribed', $contact->fresh()->status);
        $this->assertDatabaseHas('consent_events', [
            'workspace_id' => $workspace->id,
            'contact_id' => $contact->id,
            'status' => 'withdrawn',
            'source' => 'email_unsubscribe',
        ]);
        $this->assertDatabaseHas('suppression_entries', [
            'workspace_id' => $workspace->id,
            'canonical_email' => $contact->canonical_email,
        ]);
    }

    public function test_unsigned_unsubscribe_request_is_rejected(): void
    {
        [, $contact] = $this->makeSubscribedContact();

        $this->post(route('unsubscribe.process', $contact))->assertForbidden();
        $this->assertSame('subscribed', $contact->fresh()->status);
    }

    private function makeSubscribedContact(): array
    {
        $workspace = Workspace::query()->create([
            'name' => 'Northstar',
            'slug' => 'northstar',
            'status' => 'active',
        ]);
        $contact = $workspace->contacts()->create([
            'email' => 'subscriber@example.test',
            'canonical_email' => 'subscriber@example.test',
            'status' => 'subscribed',
            'tags' => [],
        ]);
        ConsentEvent::query()->create([
            'workspace_id' => $workspace->id,
            'contact_id' => $contact->id,
            'purpose' => 'marketing',
            'status' => 'granted',
            'source' => 'signup form',
            'occurred_at' => now(),
        ]);

        return [$workspace, $contact];
    }
}
