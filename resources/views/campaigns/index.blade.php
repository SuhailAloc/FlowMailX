@extends('layouts.app')

@section('title', 'Campaigns')

@section('content')
    <section class="page-heading"><p class="eyebrow">CAMPAIGNS</p><h1>Campaigns</h1><p class="subtext">Create a polished message, add images inside the message or attach files, then review and queue delivery.</p></section>
    @if (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin)
        <section class="card form-card">
            <h2>Create a campaign draft</h2>
            <form method="post" enctype="multipart/form-data" action="{{ route('workspace.campaigns.store', $workspace) }}" class="form-grid">
                @csrf
                <label>Campaign name<input name="name" required maxlength="160" placeholder="Customer community update"></label>
                <label>Audience group<select name="audience_tag"><option value="">All workspace contacts</option>@foreach ($tags as $tag)<option value="{{ $tag }}">{{ $tag }}</option>@endforeach</select></label>
                @if ($templates->isNotEmpty())
                    <label class="span-two">Start from a saved template<select class="template-picker"><option value="">Write a new campaign</option>@foreach ($templates as $template)<option value="{{ $template->id }}" data-subject="{{ $template->subject }}" data-body="{{ $template->body }}">{{ $template->name }}</option>@endforeach</select></label>
                @endif
                <label class="span-two">Subject<input name="subject" required maxlength="255" autocomplete="off"></label>
                <label class="span-two">Message<textarea name="body" rows="7" required maxlength="20000" placeholder="Hi &#123;&#123;first_name|there&#125;&#125;,&#10;&#10;A message for &#123;&#123;company|your team&#125;&#125;."></textarea><small>Use &#123;&#123;first_name|there&#125;&#125;, &#123;&#123;last_name|&#125;&#125;, &#123;&#123;company|your team&#125;&#125;, or &#123;&#123;email&#125;&#125;.</small></label>
                <label class="span-two file-picker">Images inside the message<input class="inline-image-input" type="file" name="inline_images[]" multiple accept="image/jpeg,image/png,image/gif,image/webp"><small>Choose up to 5 images (5 MB each), then insert them where they should appear in the message.</small></label>
                <div class="span-two inline-image-tools">
                    <button class="button secondary" type="button" data-insert-inline-images disabled>Insert selected images at cursor</button>
                    <span data-inline-image-status aria-live="polite">No inline images selected.</span>
                </div>
                <div class="span-two inline-image-previews" data-inline-image-preview></div>
                <label class="span-two file-picker">File attachments<input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt"><small>Up to 5 attachments; 10 MB per file. Images attached here appear as downloadable files; use the field above to place images in the message body.</small></label>
                <label class="check-line span-two"><input type="checkbox" name="permission_confirmed" value="1" required> I reviewed this audience and will only message people with documented permission.</label>
                <button class="button primary span-two">Save campaign</button>
            </form>
        </section>
    @endif
    <section class="campaign-stack">
        @forelse ($campaigns as $campaign)
            @php
                $currentEligible = \App\Models\Contact::query()
                    ->where('workspace_id', $workspace->id)
                    ->where('status', 'subscribed')
                    ->whereHas('latestConsent', fn ($query) => $query->where('purpose', 'marketing')->where('status', 'granted'))
                    ->when($campaign->audience_tag !== '', fn ($query) => $query->whereJsonContains('tags', $campaign->audience_tag))
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('suppression_entries')->whereColumn('suppression_entries.workspace_id', 'contacts.workspace_id')->whereColumn('suppression_entries.canonical_email', 'contacts.canonical_email'))
                    ->count();
            @endphp
            <article class="card campaign-card">
                <div class="campaign-head"><div><h2>{{ $campaign->name }}</h2><p>{{ $campaign->subject }} · {{ $campaign->audience_tag ?: 'All contacts' }}</p></div><span class="badge {{ in_array($campaign->status, ['sent', 'simulated'], true) ? 'green' : ($campaign->status === 'failed' ? 'red' : '') }}">{{ str_replace('_', ' ', ucfirst($campaign->status)) }}</span></div>
                <div class="campaign-metrics"><span><b>{{ number_format($currentEligible) }}</b> currently eligible</span><span><b>{{ number_format($campaign->deliveries_count) }}</b> recipient records</span><span><b>{{ $campaign->attachments()->count() }}</b> files and images</span><span><b>{{ $campaign->created_at->format('M j, Y') }}</b> created</span></div>
                @if ($campaign->status === 'draft')
                    <p class="fineprint">Consent and suppression are rechecked immediately before each recipient is sent.</p>
                    <a class="button {{ in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin ? 'primary' : 'secondary' }}" href="{{ route('workspace.campaigns.show', [$workspace, $campaign]) }}">Review campaign</a>
                @elseif ($campaign->status === 'scheduled' && $campaign->scheduled_at)
                    <p class="fineprint">Scheduled for {{ $campaign->scheduled_at->setTimezone($campaign->scheduled_timezone ?: 'UTC')->format('M j, Y g:i A') }} ({{ $campaign->scheduled_timezone ?: 'UTC' }}).</p>
                    <a class="button secondary" href="{{ route('workspace.campaigns.show', [$workspace, $campaign]) }}">Review scheduled campaign</a>
                @else
                    <p class="fineprint">{{ $campaign->status === 'simulated' ? 'Simulation only. No emails were sent.' : 'Recipient outcomes are recorded individually in History.' }}</p>
                    <a class="button secondary" href="{{ route('workspace.campaigns.show', [$workspace, $campaign]) }}">View report</a>
                @endif
            </article>
        @empty
            <article class="card empty-card"><h2>No campaigns yet</h2><p>Create a campaign draft after adding permissioned contacts.</p></article>
        @endforelse
    </section>
    <div class="pagination">{{ $campaigns->links() }}</div>
@endsection
