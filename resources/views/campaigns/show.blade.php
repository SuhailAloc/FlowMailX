@extends('layouts.app')

@section('title', 'Campaign review')

@section('content')
    <section class="page-heading heading-row">
        <div><p class="eyebrow">CAMPAIGN REVIEW</p><h1>{{ $campaign->name }}</h1><p class="subtext">{{ $campaign->audience_tag ?: 'All workspace contacts' }} · {{ number_format($eligibleCount) }} currently eligible</p></div>
        <a class="button secondary" href="{{ route('workspace.campaigns', $workspace) }}">← All campaigns</a>
    </section>
    <section class="two-column">
        <article class="card">
            <p class="eyebrow">FINAL MESSAGE CONTENT</p>
            <h2>{{ $campaign->subject }}</h2>
            @php
                $messagePreview = $campaign->body;
                foreach ($campaign->attachments->where('is_inline', true)->values() as $index => $inlineImage) {
                    $messagePreview = str_replace(
                        '[[inline-image-' . ($index + 1) . ']]',
                        '[Image: ' . $inlineImage->original_name . ']',
                        $messagePreview,
                    );
                }
            @endphp
            <pre class="message-preview full-preview">{{ $messagePreview }}</pre>
        </article>
        <article class="card">
            <p class="eyebrow">AUDIENCE & DELIVERY MODE</p>
            <div class="review-stat"><b>{{ number_format($eligibleCount) }}</b><span>eligible right now</span></div>
            <p class="muted">Only contacts with a current marketing consent grant and subscribed status are included. Consent is checked again as this simulation is created.</p>
            @if ($campaign->attachments->where('is_inline', false)->isNotEmpty())
                <div class="attachment-list"><strong>Files attached</strong>@foreach ($campaign->attachments->where('is_inline', false) as $attachment)<span>{{ $attachment->original_name }} <small>{{ number_format($attachment->size_bytes / 1024, 0) }} KB</small></span>@endforeach</div>
            @endif
            @if ($campaign->attachments->where('is_inline', true)->isNotEmpty())
                <div class="attachment-list"><strong>Images shown in message</strong>@foreach ($campaign->attachments->where('is_inline', true) as $inlineImage)<span>{{ $inlineImage->original_name }} <small>{{ number_format($inlineImage->size_bytes / 1024, 0) }} KB</small></span>@endforeach</div>
            @endif
            @if (app(\App\Modules\Campaigns\EmailDeliveryStatus::class)->isReady($workspace))
                <div class="callout delivery-ready"><strong>Live delivery is configured</strong><p>Eligible messages will be queued to the configured SMTP provider. Consent and suppression are rechecked by the worker before each send.</p></div>
                @if ($campaign->status === 'draft' && (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin))
                    <form method="post" action="{{ route('workspace.campaigns.send', [$workspace, $campaign]) }}" data-confirm="Queue this campaign for up to {{ number_format($eligibleCount) }} permissioned recipients? Once accepted by the mail provider, messages cannot be recalled.">@csrf<button class="button primary wide">Queue campaign delivery</button></form>
                    <form method="post" action="{{ route('workspace.campaigns.schedule', [$workspace, $campaign]) }}" class="schedule-form">
                        @csrf
                        <label>Send at<input type="datetime-local" name="scheduled_at" data-schedule-datetime value="{{ old('scheduled_at') }}" required></label>
                        <input type="hidden" name="timezone" value="UTC" data-schedule-timezone>
                        <small data-schedule-timezone-label>Time is shown in UTC until your browser timezone is detected.</small>
                        <button class="button secondary wide">Schedule campaign</button>
                    </form>
                @endif
            @else
                <div class="callout"><strong>Sending is not connected yet</strong><p>Set MAIL_MAILER=smtp, configure a verified sender and SMTP host, set FLOWMAILX_LIVE_EMAIL=true, then run a database queue worker.</p><a class="text-link" href="{{ route('workspace.settings.sender', $workspace) }}">Review sender identity →</a></div>
            @endif
            @if ($campaign->status === 'scheduled' && $campaign->scheduled_at)
                <div class="callout scheduled-callout">
                    <strong>Campaign scheduled</strong>
                    <p>{{ $campaign->scheduled_at->setTimezone($campaign->scheduled_timezone ?: 'UTC')->format('M j, Y g:i A') }} ({{ $campaign->scheduled_timezone ?: 'UTC' }})</p>
                    <p>The database queue worker must stay running. Recipients’ current consent and suppression status will be checked when it sends.</p>
                </div>
                @if (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin)
                    <form method="post" action="{{ route('workspace.campaigns.cancel-schedule', [$workspace, $campaign]) }}" data-confirm="Cancel this scheduled send and return the campaign to draft?">
                        @csrf
                        <button class="button secondary wide">Cancel scheduled send</button>
                    </form>
                @endif
            @endif
            @if ($campaign->status === 'draft' && (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin))
                <form method="post" action="{{ route('workspace.campaigns.simulate', [$workspace, $campaign]) }}" data-confirm="Create local preview records for the eligible contacts? No email will be sent.">@csrf<button class="button secondary wide">Run simulation instead</button></form>
            @elseif ($campaign->status === 'scheduled')
                <p class="fineprint">Cancel the scheduled send above if you need to change the audience or message.</p>
            @elseif (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) && in_array($campaign->status, ['queued', 'sending'], true))
                <p class="fineprint">Delivery is in progress. See History for the per-recipient status.</p>
            @elseif ($campaign->status === 'simulated')
                <p class="fineprint">Simulation completed {{ $campaign->simulated_at?->format('M j, Y H:i') }} UTC. See History for personalized recipient previews.</p>
            @elseif ($campaign->completed_at)
                <p class="fineprint">Delivery work completed {{ $campaign->completed_at->format('M j, Y H:i') }} UTC. Provider acceptance is not the same as inbox delivery.</p>
            @endif
        </article>
    </section>
    <section class="card table-card">
        <div class="section-heading"><div><h2>Personalized recipient preview</h2><p>First {{ number_format($recipients->count()) }} of {{ number_format($eligibleCount) }} currently eligible</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>RECIPIENT</th><th>PERSONALIZED SUBJECT</th><th>PERSONALIZED MESSAGE</th></tr></thead><tbody>
            @forelse ($recipients as $contact)
                @php($personalizedPreview = $renderer->render($campaign->body, $contact))
                @foreach ($campaign->attachments->where('is_inline', true)->values() as $index => $inlineImage)
                    @php($personalizedPreview = str_replace('[[inline-image-' . ($index + 1) . ']]', '[Image: ' . $inlineImage->original_name . ']', $personalizedPreview))
                @endforeach
                <tr><td>{{ $contact->email }}</td><td>{{ $renderer->render($campaign->subject, $contact) }}</td><td><pre class="message-preview">{{ $personalizedPreview }}</pre></td></tr>
            @empty
                <tr><td colspan="3" class="empty-cell">No currently eligible contacts in this audience. Review permission evidence before simulating.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
@endsection
