@extends('layouts.app')

@section('title', 'Platform admin')

@section('content')
    <section class="page-heading"><p class="eyebrow">PLATFORM ADMIN</p><h1>Customers & access</h1><p class="subtext">Provision company and vendor workspaces, give each an administrator, and manage account status.</p></section>
    <section class="two-column platform-grid">
        <article class="card">
            <h2>Create a customer workspace</h2>
            <p class="muted">The first user becomes the company admin. Share their temporary password through a secure channel.</p>
            <form method="post" action="{{ route('platform.workspaces.store') }}" class="form-grid">
                @csrf
                <label>Company name<input name="company" required maxlength="160"></label>
                <label>Workspace type<select name="workspace_type"><option value="company">Company</option><option value="agency">Vendor / agency</option></select></label>
                <label>First user name<input name="name" required maxlength="160"></label>
                <label>Account email<input name="email" type="email" required maxlength="255"></label>
                <label>Initial role<select name="role"><option value="admin">Company admin</option><option value="editor">Editor</option><option value="viewer">Viewer</option></select></label>
                <label class="span-two">Temporary password<input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
                <button class="button primary span-two">Create workspace and account</button>
            </form>
        </article>
        <article class="card">
            <h2>Platform boundaries</h2>
            <p class="muted">Platform administration is not the same role as a company workspace admin. Customer accounts cannot read another company's records.</p>
            <div class="callout"><strong>No public self-signup</strong><p>Client accounts are created by you or a company admin. Email verification and invitation links are a later production milestone.</p></div>
        </article>
    </section>
    <section class="card table-card">
        <div class="section-heading"><div><h2>Customer workspaces</h2><p>{{ $workspaces->total() }} organizations</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>WORKSPACE</th><th>TYPE</th><th>STATUS</th><th>MEMBERS</th><th>CONTACTS</th><th>CREATED</th><th>ACTION</th></tr></thead><tbody>
            @forelse ($workspaces as $company)
                <tr>
                    <td><strong>{{ $company->name }}</strong><small>{{ $company->slug }}</small></td>
                    <td>{{ $company->isAgency() ? 'Vendor / agency' : ($company->parent_id ? 'Client' : 'Company') }}</td>
                    <td><span class="badge {{ $company->status === 'active' ? 'green' : 'red' }}">{{ ucfirst($company->status) }}</span></td>
                    <td>{{ number_format($company->users_count) }}</td>
                    <td>{{ number_format($company->contacts_count) }}</td>
                    <td>{{ $company->created_at->format('M j, Y') }}</td>
                    <td class="action-cell">
                        <a class="button small" href="{{ route('workspace.dashboard', $company) }}">Open</a>
                        <form method="post" action="{{ route('platform.workspaces.status', $company) }}" data-confirm="Change access for this company?">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="{{ $company->status === 'active' ? 'suspended' : 'active' }}">
                            <button class="button small {{ $company->status === 'active' ? 'danger' : '' }}">{{ $company->status === 'active' ? 'Suspend' : 'Reactivate' }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-cell">No customer workspaces yet.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $workspaces->links() }}</div>
    </section>
@endsection
