@extends('layouts.app')

@section('title', 'Team access')

@section('content')
    <section class="page-heading"><p class="eyebrow">COMPANY ADMIN</p><h1>Team access</h1><p class="subtext">Create company-scoped accounts and give each person the minimum role they need.</p></section>
    <section class="two-column">
        <article class="card">
            <h2>Add a team member</h2>
            <p class="muted">Share the temporary password securely. The new user must replace it at first sign-in.</p>
            <form method="post" action="{{ route('workspace.team.store', $workspace) }}" class="form-grid">
                @csrf
                <label>Name<input name="name" required maxlength="160"></label>
                <label>Email<input name="email" type="email" required maxlength="255"></label>
                <label>Role<select name="role"><option value="editor">Editor</option><option value="viewer">Viewer</option></select></label>
                <label>Temporary password<input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
                <button class="button primary span-two">Create user account</button>
            </form>
        </article>
        <article class="card">
            <h2>Role permissions</h2>
            <div class="role-list"><p><b>Admin</b><span>Manage team access and all workspace records.</span></p><p><b>Editor</b><span>Manage contacts, templates, groups, and campaign simulations.</span></p><p><b>Viewer</b><span>Review workspace contacts, campaigns, and reports without changing them.</span></p></div>
            <div class="callout"><strong>Tenant isolation</strong><p>Server-side workspace membership is checked on every workspace route.</p></div>
        </article>
    </section>
    <section class="card table-card">
        <div class="section-heading"><div><h2>Workspace members</h2><p>Access to {{ $workspace->name }}</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>NAME</th><th>EMAIL</th><th>ROLE</th><th>STATUS</th></tr></thead><tbody>
            @forelse ($members as $member)
                <tr><td><strong>{{ $member->name }}</strong></td><td>{{ $member->email }}</td><td><span class="badge">{{ ucfirst($member->pivot->role) }}</span></td><td>{{ $member->active ? 'Active' : 'Disabled' }}</td></tr>
            @empty
                <tr><td colspan="4" class="empty-cell">No members found.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $members->links() }}</div>
    </section>
@endsection
