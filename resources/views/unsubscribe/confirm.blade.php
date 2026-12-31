@extends('layouts.auth')

@section('title', 'Unsubscribe')

@section('content')
    <main class="auth-card">
        <p class="eyebrow">EMAIL PREFERENCES</p>
        <h2>Unsubscribe from marketing</h2>
        <p class="subtext">Confirm that you no longer want marketing email sent to {{ $contact->email }}.</p>
        <form method="post" action="{{ URL::signedRoute('unsubscribe.process', ['contact' => $contact->id]) }}" class="stack-form">
            @csrf
            <button class="button primary wide">Confirm unsubscribe</button>
        </form>
    </main>
@endsection
