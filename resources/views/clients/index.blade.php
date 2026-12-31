@extends('layouts.app')

@section('title', 'Client accounts')

@section('content')
    <section class="page-heading"><p class="eyebrow">VENDOR WORKSPACES</p><h1>Client accounts</h1><p class="subtext">Create a separate workspace for each client. Client data stays isolated; your agency admins can work inside the client workspace.</p></section>
    <section class="two-column">
        <article class="card">
            <h2>Create a client workspace</h2>
            <p class="muted">Set up the client’s first company administrator. They will be asked to change their temporary password at first sign-in.</p>
            <form method="post" action="{{ route('workspace.clients.store', $workspace) }}" class="form-grid">
                @csrf
                <label>Client company<input name="company" required maxlength="160" value="{{ old('company') }}"></label>
                <label>Administrator name<input name="name" required maxlength="160" value="{{ old('name') }}"></label>
                <label class="span-two">Administrator email<input name="email" type="email" required maxlength="255" value="{{ old('email') }}"></label>
                <label class="span-two">Temporary password<input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
                <button class="button primary span-two">Create client workspace</button>
            </form>
        </article>
        <article class="card">
            <h2>How agency access works</h2>
            <div class="role-list">
                <p><b>Isolated data</b><span>Each client has separate contacts, consent records, templates, campaigns, and reports.</span></p>
                <p><b>Agency managers</b><span>Agency administrators can open and manage their client workspaces.</span></p>
                <p><b>Client administrators</b><span>Each client controls its own team accounts and roles.</span></p>
            </div>
            <div class="callout"><strong>Client ownership</strong><p>Creating a client workspace does not copy contacts or campaign data from the agency.</p></div>
        </article>
    </section>
    <section class="card table-card">
        <div class="section-heading"><div><h2>Client workspaces</h2><p>{{ $clients->total() }} client accounts</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>CLIENT</th><th>STATUS</th><th>USERS</th><th>CONTACTS</th><th>CREATED</th><th>ACTION</th></tr></thead><tbody>
            @forelse ($clients as $client)
                <tr>
                    <td><strong>{{ $client->name }}</strong><small>{{ $client->slug }}</small></td>
                    <td><span class="badge {{ $client->status === 'active' ? 'green' : 'red' }}">{{ ucfirst($client->status) }}</span></td>
                    <td>{{ number_format($client->users_count) }}</td>
                    <td>{{ number_format($client->contacts_count) }}</td>
                    <td>{{ $client->created_at->format('M j, Y') }}</td>
                    <td><a class="button small" href="{{ route('workspace.dashboard', $client) }}">Open workspace</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-cell">Create your first client workspace to get started.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $clients->links() }}</div>
    </section>
@endsection
