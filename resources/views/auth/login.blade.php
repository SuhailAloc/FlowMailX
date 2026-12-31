@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <main class="auth-card">
        <p class="eyebrow">YOUR WORKSPACE IS READY</p>
        <h2>Welcome back</h2>
        <p class="subtext">Sign in to continue building meaningful customer conversations.</p>
        <form method="post" action="{{ route('login.store') }}" class="stack-form">
            @csrf
            <label>Email address<input name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus></label>
            <label>Password<input name="password" type="password" required autocomplete="current-password"></label>
            <label class="check-line"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            <button class="button primary wide">Continue to FlowMailX <span aria-hidden="true">→</span></button>
        </form>
        <p class="fineprint">Need access? Ask your platform or company administrator to create your account.</p>
    </main>
@endsection
