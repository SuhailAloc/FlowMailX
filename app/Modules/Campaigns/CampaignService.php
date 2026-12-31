<?php

namespace App\Modules\Campaigns;

use App\Jobs\DispatchScheduledCampaign;
use App\Jobs\SendCampaignDelivery;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Delivery;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignService
{
    public function __construct(
        private readonly TemplateRenderer $renderer,
        private readonly AuditLogger $audit,
    ) {}

    public function simulate(Workspace $workspace, Campaign $campaign, User $actor): int
    {
        return DB::transaction(function () use ($workspace, $campaign, $actor): int {
            $locked = Campaign::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($campaign->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['campaign' => 'This campaign is no longer a draft.']);
            }

            $contacts = Contact::query()
                ->where('workspace_id', $workspace->id)
                ->where('status', 'subscribed')
                ->whereHas('latestConsent', fn ($query) => $query
                    ->where('purpose', 'marketing')
                    ->where('status', 'granted'))
                ->whereNotExists(fn ($query) => $query
                    ->selectRaw('1')
                    ->from('suppression_entries')
                    ->whereColumn('suppression_entries.workspace_id', 'contacts.workspace_id')
                    ->whereColumn('suppression_entries.canonical_email', 'contacts.canonical_email'))
                ->with('latestConsent')
                ->when($locked->audience_tag !== '', fn ($query) => $query->whereJsonContains('tags', $locked->audience_tag))
                ->orderBy('id');
            $accepted = 0;
            $contacts->chunkById(500, function ($batch) use ($workspace, $locked, &$accepted): void {
                foreach ($batch as $contact) {
                    if (! $contact->isMarketingEligible() || $this->isSuppressed($contact)) {
                        continue;
                    }

                    Delivery::query()->create([
                        'workspace_id' => $workspace->id,
                        'campaign_id' => $locked->id,
                        'contact_id' => $contact->id,
                        'recipient_email' => $contact->email,
                        'status' => 'simulated',
                        'personalized_subject' => $this->renderer->render($locked->subject, $contact),
                        'personalized_body' => $this->renderer->render($locked->body, $contact),
                    ]);
                    $accepted++;
                }
            });

            $locked->update(['status' => 'simulated', 'simulated_at' => now()]);
            $this->audit->record($workspace, $actor, 'campaign_simulated', "Campaign {$locked->id}; recipients: {$accepted}");

            return $accepted;
        });
    }

    public function queueForDelivery(Workspace $workspace, Campaign $campaign, User $actor): int
    {
        return DB::transaction(function () use ($workspace, $campaign, $actor): int {
            $locked = Campaign::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($campaign->id)
                ->lockForUpdate()
                ->firstOrFail();

            $scheduledAndDue = $locked->status === 'scheduled'
                && $locked->scheduled_at !== null
                && ! $locked->scheduled_at->isFuture();

            if ($locked->status !== 'draft' && ! $scheduledAndDue) {
                throw ValidationException::withMessages(['campaign' => 'Only a draft campaign can be sent.']);
            }

            $count = 0;
            $this->eligibleContacts($workspace)
                ->with('latestConsent')
                ->orderBy('id')
                ->chunkById(500, function ($batch) use ($workspace, $locked, &$count): void {
                    foreach ($batch as $contact) {
                        if (! $contact->isMarketingEligible() || $this->isSuppressed($contact)) {
                            continue;
                        }

                        $delivery = Delivery::query()->create([
                            'workspace_id' => $workspace->id,
                            'campaign_id' => $locked->id,
                            'contact_id' => $contact->id,
                            'recipient_email' => $contact->email,
                            'status' => 'queued',
                            'personalized_subject' => $this->renderer->render($locked->subject, $contact),
                            'personalized_body' => $this->renderer->render($locked->body, $contact),
                        ]);
                        SendCampaignDelivery::dispatch($delivery->id);
                        $count++;
                    }
                });

            if ($count === 0) {
                throw ValidationException::withMessages(['campaign' => 'There are no currently permissioned contacts in this audience.']);
            }

            $locked->update(['status' => 'queued', 'queued_at' => now()]);
            $this->audit->record($workspace, $actor, 'campaign_queued', "Campaign {$locked->id}; recipients: {$count}");

            return $count;
        });
    }

    public function scheduleForDelivery(
        Workspace $workspace,
        Campaign $campaign,
        User $actor,
        CarbonImmutable $scheduledAt,
        string $timezone,
    ): void {
        DB::transaction(function () use ($workspace, $campaign, $actor, $scheduledAt, $timezone): void {
            $locked = Campaign::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($campaign->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['campaign' => 'Only a draft campaign can be scheduled.']);
            }

            if (! $scheduledAt->isFuture()) {
                throw ValidationException::withMessages(['scheduled_at' => 'Choose a date and time in the future.']);
            }

            $locked->update([
                'status' => 'scheduled',
                'scheduled_at' => $scheduledAt,
                'scheduled_timezone' => $timezone,
            ]);
            DispatchScheduledCampaign::dispatch($locked->id)->delay($scheduledAt);
            $this->audit->record(
                $workspace,
                $actor,
                'campaign_scheduled',
                "Campaign {$locked->id}; scheduled for {$scheduledAt->toIso8601String()}",
            );
        });
    }

    public function cancelSchedule(Workspace $workspace, Campaign $campaign, User $actor): void
    {
        DB::transaction(function () use ($workspace, $campaign, $actor): void {
            $locked = Campaign::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($campaign->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'scheduled') {
                throw ValidationException::withMessages(['campaign' => 'Only a scheduled campaign can be canceled.']);
            }

            $locked->update([
                'status' => 'draft',
                'scheduled_at' => null,
                'scheduled_timezone' => null,
            ]);
            $this->audit->record($workspace, $actor, 'campaign_schedule_canceled', "Campaign {$locked->id}");
        });
    }

    private function eligibleContacts(Workspace $workspace): Builder
    {
        return Contact::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', 'subscribed')
            ->whereHas('latestConsent', fn ($query) => $query
                ->where('purpose', 'marketing')
                ->where('status', 'granted'));
    }

    private function isSuppressed(Contact $contact): bool
    {
        return DB::table('suppression_entries')
            ->where('workspace_id', $contact->workspace_id)
            ->where('canonical_email', $contact->canonical_email)
            ->exists();
    }
}
