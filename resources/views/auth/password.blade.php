@extends('layouts.auth')

@section('title', 'Change password')

@section('content')
    <main class="auth-card">
        <p class="eyebrow">ACCOUNT SECURITY</p>
        <h1>{{ auth()->user()->must_change_password ? 'Set a new password' : 'Change your password' }}</h1>
        <p class="subtext">{{ auth()->user()->must_change_password ? 'Choose a new password to continue into your workspace.' : 'Confirm your current password, then choose a new one.' }}</p>
        <form method="post" action="{{ route('password.update') }}" class="stack-form">
            @csrf
            @method('PUT')
            @unless (auth()->user()->must_change_password)
                <label>Current password<input name="current_password" type="password" required autocomplete="current-password"></label>
            @endunless
            <label>New password<input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
            <label>Confirm password<input name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></label>
            <button class="button primary wide">Update password</button>
        </form>
    </main>
@endsection
