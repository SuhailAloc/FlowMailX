@extends('layouts.app')

@section('title', 'Overview')

@section('content')
    <section class="page-heading heading-row">
        <div><p class="eyebrow">{{ $workspace->isAgency() ? 'YOUR AGENCY' : 'YOUR COMPANY' }}</p><h1>{{ $workspace->isAgency() ? 'Agency overview' : 'Campaign workspace' }}</h1><p class="subtext">{{ $workspace->isAgency() ? 'Manage client workspaces with clear access boundaries and a separate audience for each brand.' : 'Organize permissioned audiences, create campaigns, and keep a clear activity history.' }}</p></div>
        <a class="button primary" href="{{ route('workspace.campaigns', $workspace) }}">＋ New campaign</a>
    </section>
    <section class="stat-grid">
        <article class="card stat"><span>Total contacts</span><b>{{ number_format($contactCount) }}</b><small>In this company workspace</small></article>
        <article class="card stat"><span>Permission confirmed</span><b>{{ number_format($eligibleCount) }}</b><small>Eligible for the matching purpose</small></article>
        <article class="card stat"><span>Campaigns</span><b>{{ number_format($campaignCount) }}</b><small>Drafts, sends, and simulations</small></article>
        <article class="card stat"><span>Messages sent</span><b>{{ number_format($sentCount) }}</b><small>Accepted by the configured mail transport</small></article>
        <article class="card stat"><span>In delivery queue</span><b>{{ number_format($queuedCount) }}</b><small>Waiting for a queue worker</small></article>
    </section>
    @if ($workspace->isAgency())
        <section class="card table-card">
            <div class="section-heading"><div><h2>Client workspaces</h2><p>Each client has isolated contacts, consent, campaigns, and team access.</p></div><a class="button primary" href="{{ route('workspace.clients', $workspace) }}">Manage client accounts</a></div>
            <div class="table-wrap"><table><thead><tr><th>CLIENT</th><th>STATUS</th><th>USERS</th><th>CONTACTS</th><th></th></tr></thead><tbody>
                @forelse ($clientWorkspaces as $client)
                    <tr><td><strong>{{ $client->name }}</strong></td><td><span class="badge {{ $client->status === 'active' ? 'green' : 'red' }}">{{ ucfirst($client->status) }}</span></td><td>{{ number_format($client->users_count) }}</td><td>{{ number_format($client->contacts_count) }}</td><td><a class="button small" href="{{ route('workspace.dashboard', $client) }}">Open</a></td></tr>
                @empty
                    <tr><td colspan="5" class="empty-cell">Create your first client workspace to get started.</td></tr>
                @endforelse
            </tbody></table></div>
        </section>
    @endif
    <section class="dashboard-grid">
        <article class="card">
            <div class="section-heading"><div><h2>Recent campaigns</h2><p>Drafts and recipient outcomes · {{ number_format($simulationCount) }} simulations</p></div><a class="text-link" href="{{ route('workspace.history', $workspace) }}">View history →</a></div>
            <div class="table-wrap"><table><thead><tr><th>CAMPAIGN</th><th>STATUS</th><th>RECIPIENTS</th><th>CREATED</th></tr></thead><tbody>
                @forelse ($recentCampaigns as $campaign)
                    <tr><td><strong>{{ $campaign->name }}</strong><small>{{ $campaign->subject }}</small></td><td><span class="badge {{ in_array($campaign->status, ['sent', 'simulated'], true) ? 'green' : ($campaign->status === 'failed' ? 'red' : '') }}">{{ str_replace('_', ' ', ucfirst($campaign->status)) }}</span></td><td>{{ number_format($campaign->deliveries_count) }}</td><td>{{ $campaign->created_at->format('M j, Y') }}</td></tr>
                @empty
                    <tr><td colspan="4" class="empty-cell">No campaigns yet. Create a draft after confirming audience permissions.</td></tr>
                @endforelse
            </tbody></table></div>
        </article>
        <article class="card">
            <h2>Build your audience</h2>
            <p class="muted">Every campaign rechecks consent and suppression before a recipient is queued to the mail provider.</p>
            <a class="quick-link" href="{{ route('workspace.contacts', $workspace) }}">Add or import contacts <span>→</span></a>
            <a class="quick-link" href="{{ route('workspace.groups', $workspace) }}">Organize tagged groups <span>→</span></a>
            <a class="quick-link" href="{{ route('workspace.templates', $workspace) }}">Prepare templates <span>→</span></a>
            @if ($workspace->isAgency())
                <a class="quick-link" href="{{ route('workspace.clients', $workspace) }}">Manage client workspaces <span>→</span></a>
            @endif
            <div class="callout"><strong>Delivery transparency</strong><p>Queued, sent, suppressed, and failed recipient outcomes are recorded separately. Provider acceptance does not guarantee inbox delivery.</p></div>
        </article>
    </section>
@endsection
