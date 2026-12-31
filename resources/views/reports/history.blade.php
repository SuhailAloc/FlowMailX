@extends('layouts.app')

@section('title', 'History')

@section('content')
    <section class="page-heading"><p class="eyebrow">REPORTING</p><h1>Campaign history</h1><p class="subtext">Follow each recipient through the queue and provider handoff. A provider acceptance is not proof of inbox delivery.</p></section>
    <section class="card table-card">
        <div class="table-wrap"><table><thead><tr><th>CAMPAIGN</th><th>RECIPIENT</th><th>STATUS</th><th>PERSONALIZED SUBJECT</th><th>MESSAGE PREVIEW</th><th>RECORDED</th></tr></thead><tbody>
            @forelse ($deliveries as $delivery)
                <tr><td><strong>{{ $delivery->campaign?->name }}</strong><small>{{ $delivery->campaign?->subject }}</small></td><td>{{ $delivery->recipient_email }}</td><td><span class="badge {{ in_array($delivery->status, ['sent', 'simulated'], true) ? 'green' : ($delivery->status === 'failed' ? 'red' : '') }}">{{ ucfirst($delivery->status) }}</span>@if ($delivery->failure_reason)<small>{{ $delivery->failure_reason }}</small>@endif</td><td>{{ $delivery->personalized_subject }}</td><td><details><summary>View preview</summary><pre class="message-preview">{{ $delivery->personalized_body }}</pre></details></td><td>{{ ($delivery->sent_at ?? $delivery->created_at)->format('M j, Y H:i') }} UTC</td></tr>
            @empty
                <tr><td colspan="6" class="empty-cell">No campaign activity yet.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $deliveries->links() }}</div>
    </section>
    @if (request()->user()->platform_admin)
        <section class="card table-card"><div class="section-heading"><div><h2>Workspace audit trail</h2><p>Recent administrative actions</p></div></div><div class="table-wrap"><table><thead><tr><th>ACTOR</th><th>ACTION</th><th>DETAIL</th><th>TIME</th></tr></thead><tbody>
            @forelse ($auditLogs as $log)
                <tr><td>{{ $log->actor?->name ?? 'System' }}</td><td>{{ $log->action }}</td><td>{{ $log->detail }}</td><td>{{ $log->created_at->format('M j, Y H:i') }}</td></tr>
            @empty
                <tr><td colspan="4" class="empty-cell">No audit entries yet.</td></tr>
            @endforelse
        </tbody></table></div></section>
    @endif
@endsection
