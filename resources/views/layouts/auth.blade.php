<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0e162a">
    <title>@yield('title', 'Sign in') · FlowMailX</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/flowmailx-mark.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/brand.css') }}">
</head>
<body class="auth-page">
    <div class="auth-shell">
        <section class="auth-story">
            <a class="auth-brand" href="{{ route('login') }}"><img src="{{ asset('assets/flowmailx-mark.svg') }}" alt=""><span>FlowMail<span class="brand-accent">X</span></span></a>
            <div class="auth-story-copy">
                <p class="auth-kicker">EMAIL MARKETING, WITH INTENTION</p>
                <h1>Make every message feel like it belongs.</h1>
                <p>Bring your audience, campaigns, and customer workspaces together in one thoughtful place.</p>
                <div class="auth-highlights">
                    <div><span>01</span><b>Know your audience</b><small>Organize contacts around clear, documented permissions.</small></div>
                    <div><span>02</span><b>Work across brands</b><small>Manage client workspaces without mixing their data.</small></div>
                    <div><span>03</span><b>Learn from every send</b><small>Keep campaign activity and recipient outcomes in view.</small></div>
                </div>
            </div>
            <div class="auth-story-foot"><span class="auth-orbit"></span>Built for teams that value trust and relevance.</div>
        </section>
        <section class="auth-main">
            <div class="auth-main-inner">
                @if (session('status'))<div class="alert success auth-alert">{{ session('status') }}</div>@endif
                @if ($errors->any())<div class="alert error auth-alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                @yield('content')
                <p class="auth-footnote">Secure workspace access · Permission-based messaging</p>
            </div>
        </section>
    </div>
</body>
</html>
