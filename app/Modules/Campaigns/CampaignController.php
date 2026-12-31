<?php

namespace App\Modules\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignAttachment;
use App\Models\Contact;
use App\Models\Workspace;
use App\Modules\Reporting\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class CampaignController extends Controller
{
    public function __construct(
        private readonly CampaignService $campaigns,
        private readonly TemplateRenderer $renderer,
        private readonly AuditLogger $audit,
        private readonly EmailDeliveryStatus $deliveryStatus,
    ) {}

    public function index(Workspace $workspace): View
    {
        $tags = $workspace->contacts()
            ->whereNotNull('tags')
            ->get(['tags'])
            ->flatMap(fn ($contact) => $contact->tags ?? [])
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('campaigns.index', [
            'workspace' => $workspace,
            'campaigns' => $workspace->campaigns()->withCount('deliveries')->latest()->paginate(20),
            'tags' => $tags,
            'templates' => $workspace->templates()->latest()->get(),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:20000'],
            'audience_tag' => ['nullable', 'string', 'max:100'],
            'permission_confirmed' => ['accepted'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt', 'max:10240'],
            'inline_images' => ['nullable', 'array', 'max:5'],
            'inline_images.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $attachments = $data['attachments'] ?? [];
        $inlineImages = $data['inline_images'] ?? [];
        preg_match_all('/\[\[inline-image-(\d+)\]\]/', $data['body'], $imageMarkers);
        $markerIndexes = array_map('intval', $imageMarkers[1]);
        sort($markerIndexes);
        $expectedMarkerIndexes = $inlineImages === [] ? [] : range(1, count($inlineImages));
        if ($markerIndexes !== $expectedMarkerIndexes) {
            throw ValidationException::withMessages([
                'inline_images' => 'Insert each selected image into the message before saving the campaign.',
            ]);
        }

        $allFiles = array_merge($attachments, $inlineImages);
        if (array_sum(array_map(fn ($file) => (int) $file->getSize(), $allFiles)) > 25 * 1024 * 1024) {
            throw ValidationException::withMessages(['attachments' => 'Combined attachments and embedded images may not exceed 25 MB.']);
        }

        $uploads = array_merge(
            array_map(fn ($file) => ['file' => $file, 'is_inline' => false], $attachments),
            array_map(fn ($file) => ['file' => $file, 'is_inline' => true], $inlineImages),
        );
        $storedPaths = [];
        try {
            foreach ($uploads as $upload) {
                $file = $upload['file'];
                $path = $file->store("workspaces/{$workspace->id}/campaign-attachments", 'local');
                if (! $path) {
                    throw new RuntimeException('An uploaded campaign file could not be stored.');
                }
                $storedPaths[] = $path;
            }

            DB::transaction(function () use ($workspace, $request, $data, $uploads, $storedPaths): void {
                $campaign = $workspace->campaigns()->create([
                    'created_by' => $request->user()->id,
                    'name' => $data['name'],
                    'subject' => $data['subject'],
                    'body' => $data['body'],
                    'audience_tag' => trim($data['audience_tag'] ?? ''),
                    'status' => 'draft',
                ]);

                foreach ($uploads as $index => $upload) {
                    $file = $upload['file'];
                    $originalName = mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255);
                    CampaignAttachment::query()->create([
                        'workspace_id' => $workspace->id,
                        'campaign_id' => $campaign->id,
                        'original_name' => $originalName,
                        'disk_path' => $storedPaths[$index],
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'size_bytes' => (int) $file->getSize(),
                        'is_inline' => $upload['is_inline'],
                    ]);
                }

                $this->audit->record($workspace, $request->user(), 'campaign_draft_created', $campaign->name);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }

        return back()->with('status', 'Campaign draft saved. Review the audience, message, and included files before delivery.');
    }

    public function show(Workspace $workspace, Campaign $campaign): View
    {
        $campaign = $workspace->campaigns()->whereKey($campaign->id)->firstOrFail();
        $recipientsQuery = $this->eligibleContacts($workspace)
            ->when($campaign->audience_tag !== '', fn ($query) => $query->whereJsonContains('tags', $campaign->audience_tag))
            ->with('latestConsent')
            ->orderBy('id');

        return view('campaigns.show', [
            'workspace' => $workspace,
            'campaign' => $campaign,
            'eligibleCount' => (clone $recipientsQuery)->count(),
            'recipients' => $recipientsQuery->limit(20)->get(),
            'renderer' => $this->renderer,
        ]);
    }

    public function simulate(Request $request, Workspace $workspace, Campaign $campaign): RedirectResponse
    {
        $campaign = $workspace->campaigns()->whereKey($campaign->id)->firstOrFail();
        $count = $this->campaigns->simulate($workspace, $campaign, $request->user());

        return back()->with('status', "Simulation complete: {$count} individual messages previewed; zero emails sent.");
    }

    public function send(Request $request, Workspace $workspace, Campaign $campaign): RedirectResponse
    {
        if (! $this->deliveryStatus->isReady($workspace)) {
            throw ValidationException::withMessages(['mail' => $this->deliveryStatus->unavailableMessage()]);
        }

        $campaign = $workspace->campaigns()->whereKey($campaign->id)->firstOrFail();
        $count = $this->campaigns->queueForDelivery($workspace, $campaign, $request->user());

        return back()->with('status', "Campaign queued for {$count} currently permissioned recipients. Individual outcomes will appear in History.");
    }

    public function schedule(Request $request, Workspace $workspace, Campaign $campaign): RedirectResponse
    {
        if (! $this->deliveryStatus->isReady($workspace)) {
            throw ValidationException::withMessages(['mail' => $this->deliveryStatus->unavailableMessage()]);
        }

        $campaign = $workspace->campaigns()->whereKey($campaign->id)->firstOrFail();
        $data = $request->validate([
            'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['required', 'timezone'],
        ]);
        $localScheduledAt = CarbonImmutable::createFromFormat(
            'Y-m-d\TH:i',
            $data['scheduled_at'],
            $data['timezone'],
        );

        if (! $localScheduledAt || ! $localScheduledAt->isFuture()) {
            throw ValidationException::withMessages([
                'scheduled_at' => 'Choose a date and time in the future.',
            ]);
        }

        $scheduledAt = $localScheduledAt->utc();
        $this->campaigns->scheduleForDelivery(
            $workspace,
            $campaign,
            $request->user(),
            $scheduledAt,
            $data['timezone'],
        );

        $displayTime = $scheduledAt->setTimezone($data['timezone'])->format('M j, Y g:i A');

        return back()->with('status', "Campaign scheduled for {$displayTime} ({$data['timezone']}). Keep the database queue worker running.");
    }

    public function cancelSchedule(Request $request, Workspace $workspace, Campaign $campaign): RedirectResponse
    {
        $campaign = $workspace->campaigns()->whereKey($campaign->id)->firstOrFail();
        $this->campaigns->cancelSchedule($workspace, $campaign, $request->user());

        return back()->with('status', 'Campaign scheduling canceled. The draft is ready to review or reschedule.');
    }

    private function eligibleContacts(Workspace $workspace)
    {
        return Contact::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', 'subscribed')
            ->whereHas('latestConsent', fn ($query) => $query
                ->where('purpose', 'marketing')
                ->where('status', 'granted'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('suppression_entries')
                ->whereColumn('suppression_entries.workspace_id', 'contacts.workspace_id')
                ->whereColumn('suppression_entries.canonical_email', 'contacts.canonical_email'));
    }
}
