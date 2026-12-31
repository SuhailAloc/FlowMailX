<?php

namespace App\Jobs;

use App\Mail\CampaignMessage;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Delivery;
use App\Modules\Campaigns\EmailDeliveryStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendCampaignDelivery implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public int $deliveryId) {}

    public function handle(EmailDeliveryStatus $deliveryStatus): void
    {
        $delivery = Delivery::query()
            ->with(['campaign.workspace', 'campaign.attachments', 'contact.latestConsent'])
            ->findOrFail($this->deliveryId);

        if (!$deliveryStatus->isReady($delivery->campaign->workspace)) {
            throw new \RuntimeException($deliveryStatus->unavailableMessage());
        }

        $claimed = Delivery::query()
            ->whereKey($this->deliveryId)
            ->where('status', 'queued')
            ->update(['status' => 'sending', 'sending_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        $delivery->refresh()->load(['campaign.workspace', 'campaign.attachments', 'contact.latestConsent']);
        $contact = $delivery->contact;

        if (!$contact || !$contact->isMarketingEligible() || $this->isSuppressed($contact)) {
            $delivery->update(['status' => 'suppressed']);
            $this->refreshCampaignStatus($delivery->campaign);

            return;
        }

        Mail::to($delivery->recipient_email)->send(new CampaignMessage($delivery));
        $delivery->update(['status' => 'sent', 'sent_at' => now(), 'failure_reason' => null]);
        $this->refreshCampaignStatus($delivery->campaign);
    }

    public function failed(?Throwable $exception): void
    {
        $delivery = Delivery::query()->with('campaign')->find($this->deliveryId);
        if (!$delivery || !in_array($delivery->status, ['queued', 'sending'], true)) {
            return;
        }

        $delivery->update([
            'status' => 'failed',
            'failed_at' => now(),
            'failure_reason' => 'SMTP delivery failed. Check the server mail log.',
        ]);
        $this->refreshCampaignStatus($delivery->campaign);
    }

    private function isSuppressed(Contact $contact): bool
    {
        return DB::table('suppression_entries')
            ->where('workspace_id', $contact->workspace_id)
            ->where('canonical_email', $contact->canonical_email)
            ->exists();
    }

    private function refreshCampaignStatus(Campaign $campaign): void
    {
        $campaign->loadCount([
            'deliveries as active_deliveries_count' => fn ($query) => $query->whereIn('status', ['queued', 'sending']),
            'deliveries as sent_deliveries_count' => fn ($query) => $query->where('status', 'sent'),
            'deliveries as failed_deliveries_count' => fn ($query) => $query->where('status', 'failed'),
        ]);

        if ($campaign->active_deliveries_count > 0) {
            $campaign->update(['status' => 'sending']);

            return;
        }

        if ($campaign->sent_deliveries_count > 0 && $campaign->failed_deliveries_count > 0) {
            $status = 'partially_sent';
        } elseif ($campaign->sent_deliveries_count > 0) {
            $status = 'sent';
        } elseif ($campaign->failed_deliveries_count > 0) {
            $status = 'failed';
        } else {
            $status = 'completed';
        }

        $campaign->update(['status' => $status, 'completed_at' => now()]);
    }
}
