@extends('layouts.app')

@section('title', 'Contacts')

@section('content')
    <section class="page-heading"><p class="eyebrow">YOUR AUDIENCE</p><h1>Contacts</h1><p class="subtext">Every person here has preferences and a story. Keep their details and permissions together, so each message feels welcome.</p></section>
    @if (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin)
        <section class="two-column">
            <article class="card">
                <h2>Add a contact</h2>
                <form method="post" action="{{ route('workspace.contacts.store', $workspace) }}" class="form-grid">
                    @csrf
                    <label>Email address<input type="email" name="email" required></label>
                    <label>Tags <small>Comma-separated</small><input name="tags" placeholder="newsletter, customers"></label>
                    <label>First name<input name="first_name"></label>
                    <label>Last name<input name="last_name"></label>
                    <label class="span-two">Company<input name="company"></label>
                    <label class="check-line span-two"><input type="checkbox" name="permission_confirmed" value="1"> I have documented marketing permission for this contact.</label>
                    <label class="span-two">Permission source<input name="consent_source" placeholder="Website signup form"></label>
                    <button class="button primary span-two">Add contact</button>
                </form>
            </article>
            <article class="card">
                <h2>Import Excel or CSV</h2>
                <p class="muted">Up to 20,000 rows from the first worksheet. Start with <code>email</code>; optional columns include first_name, last_name, company, tags, status, consent_source, consented_at.</p>
                <div class="import-template-links">
                    <a class="button secondary sample-download" href="{{ route('workspace.contacts.import-template', $workspace) }}" download="FlowMailX-contacts-import-template.xlsx">Download Excel template (.xlsx)</a>
                    <a class="button secondary sample-download" href="{{ route('workspace.contacts.import-template.csv', $workspace) }}" download="FlowMailX-contacts-import-template.csv">Download CSV template (.csv)</a>
                </div>
                <form method="post" action="{{ route('workspace.contacts.import', $workspace) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="file-picker contact-import-picker">
                        <input id="contacts-csv" class="file-input" type="file" name="csv" aria-label="Choose Excel or CSV file" accept=".xlsx,.csv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain" required>
                        <span class="selected-file" data-file-name aria-live="polite">No file selected</span>
                    </div>
                    <p class="fineprint">The sample row is fictional and marked unknown. Only subscribed rows with a valid source and consent timestamp become eligible. Import never sends mail and does not reactivate unsubscribed contacts.</p>
                    <button class="button secondary">Import contacts</button>
                </form>
            </article>
        </section>
    @endif
    <section class="card table-card">
        <div class="section-heading"><div><h2>Contact directory</h2><p>{{ number_format($contacts->total()) }} contacts</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>CONTACT</th><th>TAGS</th><th>PERMISSION</th><th>CONSENT SOURCE</th><th></th></tr></thead><tbody>
            @forelse ($contacts as $contact)
                @php($consent = $contact->latestConsent)
                <tr>
                    <td><strong>{{ trim($contact->first_name . ' ' . $contact->last_name) ?: $contact->email }}</strong><small>{{ $contact->email }}</small></td>
                    <td>{{ implode(', ', $contact->tags ?? []) ?: '—' }}</td>
                    <td><span class="badge {{ $contact->isMarketingEligible() ? 'green' : '' }}">{{ $contact->isMarketingEligible() ? 'Subscribed' : ucfirst($contact->status) . ' / ineligible' }}</span></td>
                    <td>{{ $consent?->status === 'granted' ? $consent->source : 'No active permission' }}</td>
                    <td>
                        @if ($contact->status !== 'unsubscribed' && (in_array(request()->attributes->get('workspace_role'), ['admin', 'editor', 'agency_admin'], true) || auth()->user()->platform_admin))
                            <form method="post" action="{{ route('workspace.contacts.suppress', [$workspace, $contact]) }}" data-confirm="Suppress this contact from future marketing campaigns?">@csrf<button class="button small danger">Suppress</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-cell">No contacts yet. Add someone or import an Excel or CSV file.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $contacts->links() }}</div>
    </section>
@endsection
