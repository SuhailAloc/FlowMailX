<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#111b32">
    <title>@yield('title', 'Workspace') · FlowMailX</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/flowmailx-mark.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}?v={{ filemtime(public_path('assets/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/brand.css') }}?v={{ filemtime(public_path('assets/brand.css')) }}">
    <script src="{{ asset('assets/app.js') }}?v={{ filemtime(public_path('assets/app.js')) }}" defer></script>
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="{{ route('home') }}"><img class="brand-mark" src="{{ asset('assets/flowmailx-mark.svg') }}" alt=""><span>FlowMail<span class="brand-accent">X</span><small>CAMPAIGN STUDIO</small></span></a>
        <div class="workspace-chip"><span class="workspace-avatar">{{ mb_substr($workspace->name, 0, 1) }}</span><span><b>{{ $workspace->name }}</b><small>{{ request()->attributes->get('workspace_role') === 'agency_admin' ? 'Agency manager' : ucfirst(request()->attributes->get('workspace_role', 'member')) }} access</small></span></div>
        <p class="nav-label">WORKSPACE</p>
        <nav class="nav-list">
            @foreach (['dashboard' => 'Overview', 'contacts' => 'Contacts', 'groups' => 'Groups', 'templates' => 'Templates', 'campaigns' => 'Campaigns', 'history' => 'History'] as $name => $label)
                <a class="{{ request()->routeIs('workspace.' . $name) ? 'active' : '' }}" href="{{ route('workspace.' . $name, $workspace) }}">{{ $label }}</a>
            @endforeach
                @if (in_array(request()->attributes->get('workspace_role'), ['admin', 'agency_admin'], true) || auth()->user()->platform_admin)
                    <a class="{{ request()->routeIs('workspace.settings.sender*') ? 'active' : '' }}" href="{{ route('workspace.settings.sender', $workspace) }}">Sender identity</a>
                @endif
            @if ($workspace->isAgency() && request()->attributes->get('workspace_role') === 'admin')
                <a class="{{ request()->routeIs('workspace.clients*') ? 'active' : '' }}" href="{{ route('workspace.clients', $workspace) }}">Client accounts</a>
            @endif
            @if (in_array(request()->attributes->get('workspace_role'), ['admin', 'agency_admin'], true) || auth()->user()->platform_admin)
                <a class="{{ request()->routeIs('workspace.team') ? 'active' : '' }}" href="{{ route('workspace.team', $workspace) }}">Team access</a>
            @endif
        </nav>
        <div class="sidebar-bottom"><span class="status-dot"></span><span><b>{{ app(\App\Modules\Campaigns\EmailDeliveryStatus::class)->isReady($workspace) ? 'Delivery enabled' : 'Provider not connected' }}</b><small>{{ app(\App\Modules\Campaigns\EmailDeliveryStatus::class)->isReady($workspace) ? 'SMTP and queue are configured' : 'Configure SMTP to send campaigns' }}</small></span></div>
    </aside>
    <main class="main">
        <header class="topbar">
            <div class="breadcrumb">{{ $workspace->name }} <span>/</span> @yield('title', 'Workspace')</div>
            <div class="topbar-right">
                @if (request()->attributes->get('agency_parent_workspace'))
                    <a class="text-link" href="{{ route('workspace.clients', request()->attributes->get('agency_parent_workspace')) }}">Back to agency</a>
                @endif
                @if (auth()->user()->platform_admin)
                    <a class="text-link" href="{{ route('platform.workspaces') }}">Platform admin</a>
                @endif
                <a class="text-link" href="{{ route('password.edit') }}">Password</a>
                <span class="user-name">{{ auth()->user()->name }}</span>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="link-button">Sign out</button></form>
            </div>
        </header>
        @unless (app(\App\Modules\Campaigns\EmailDeliveryStatus::class)->isReady($workspace))
            <div class="safety-banner"><span>ⓘ</span><p><strong>Sending is not configured.</strong> Connect an SMTP account and database queue worker to enable real campaign delivery.</p></div>
        @endunless
        @if (session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="alert error" role="alert"><strong>Please check the form:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @yield('content')
        <footer class="footer">FlowMailX · Permission-based email marketing</footer>
    </main>
</div>
</body>
</html>
