<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\User;
use App\Modules\Campaigns\CampaignService;
use App\Modules\Campaigns\EmailDeliveryStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

class DispatchScheduledCampaign implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $campaignId) {}

    public function handle(CampaignService $campaigns, EmailDeliveryStatus $deliveryStatus): void
    {
        $campaign = Campaign::query()->with('workspace')->findOrFail($this->campaignId);
        if ($campaign->status !== 'scheduled') {
            return;
        }

        if ($campaign->scheduled_at?->isFuture()) {
            self::dispatch($campaign->id)->delay($campaign->scheduled_at);

            return;
        }

        if (! $deliveryStatus->isReady($campaign->workspace)) {
            throw new RuntimeException($deliveryStatus->unavailableMessage());
        }

        $actor = User::query()->findOrFail($campaign->created_by);
        $campaigns->queueForDelivery($campaign->workspace, $campaign, $actor);
    }

    public function failed(?Throwable $exception): void
    {
        Campaign::query()
            ->whereKey($this->campaignId)
            ->where('status', 'scheduled')
            ->update(['status' => 'failed', 'completed_at' => now()]);
    }
}
