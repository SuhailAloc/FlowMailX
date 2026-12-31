@extends('layouts.app')

@section('title', 'Templates')

@section('content')
    <section class="page-heading"><p class="eyebrow">CONTENT</p><h1>Message templates</h1><p class="subtext">Create reusable plain-text messages with allowlisted merge fields and explicit fallbacks.</p></section>
    @if (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin)
        <section class="card form-card">
            <h2>Save a template</h2>
            <form method="post" action="{{ route('workspace.templates.store', $workspace) }}" class="form-grid">
                @csrf
                <label>Template name<input name="name" required maxlength="160"></label>
                <label>Subject<input name="subject" required maxlength="255"></label>
                <label class="span-two">Message<textarea name="body" rows="8" required maxlength="20000"></textarea><small>Variables: &#123;&#123;first_name|there&#125;&#125;, &#123;&#123;company|our team&#125;&#125;, &#123;&#123;email&#125;&#125;. Unsupported tokens are removed from previews.</small></label>
                <button class="button primary span-two">Save template</button>
            </form>
        </section>
    @endif
    <section class="card table-card">
        <div class="section-heading"><div><h2>Saved templates</h2><p>{{ $templates->total() }} reusable drafts</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>NAME</th><th>SUBJECT</th><th>MESSAGE PREVIEW</th><th>CREATED</th></tr></thead><tbody>
            @forelse ($templates as $template)
                <tr><td><strong>{{ $template->name }}</strong></td><td>{{ $template->subject }}</td><td>{{ \Illuminate\Support\Str::limit($template->body, 90) }}</td><td>{{ $template->created_at->format('M j, Y') }}</td></tr>
            @empty
                <tr><td colspan="4" class="empty-cell">No templates yet.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $templates->links() }}</div>
    </section>
@endsection
