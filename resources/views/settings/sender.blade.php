@extends('layouts.app')

@section('title', 'Sender identity')

@section('content')
    <section class="page-heading"><p class="eyebrow">SENDING SETUP</p><h1>Sender identity</h1><p class="subtext">Set the name and verified email address recipients will see for this workspace.</p></section>
    <section class="two-column">
        <article class="card">
            <h2>Workspace sender</h2>
            <p class="muted">These values are used for campaigns in {{ $workspace->name }}. Leave both blank to use the platform defaults.</p>
            <form method="post" action="{{ route('workspace.settings.sender.update', $workspace) }}" class="form-grid">
                @csrf
                @method('PATCH')
                <label class="span-two">Sender name<input name="sender_name" maxlength="160" value="{{ old('sender_name', $workspace->sender_name) }}" placeholder="{{ $workspace->name }}"></label>
                <label class="span-two">Sender email<input name="sender_email" type="email" maxlength="255" value="{{ old('sender_email', $workspace->sender_email) }}" placeholder="{{ config('mail.from.address') }}"></label>
                <button class="button primary span-two">Save sender identity</button>
            </form>
        </article>
        <article class="card">
            <h2>Before sending</h2>
            <div class="role-list">
                <p><b>Verify the address</b><span>Add and verify this sender with the SMTP provider. The app cannot verify domain ownership for you.</span></p>
                <p><b>Keep credentials private</b><span>SMTP host and credentials belong in the server’s private environment configuration, never in campaign content.</span></p>
                <p><b>Use a real public URL</b><span>Unsubscribe links use APP_URL and must point to the deployed HTTPS site.</span></p>
            </div>
            <div class="callout"><strong>Provider approval matters</strong><p>A valid sender address alone does not grant permission to send from its domain or guarantee delivery.</p></div>
        </article>
    </section>
@endsection
