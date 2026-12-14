@php
    $locale = app()->getLocale();
    $dir = config("edrms.locales.$locale.dir", 'ltr');
    $user = auth()->user();
    $pedago = \App\Models\Setting::flag('pedagogical_mode');
    $is = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'active' : '';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'EDRMS-Continuum') · EDRMS-Continuum</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ config('edrms.version') }}">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark">C</div>
            <div>
                <div class="brand-name">EDRMS-Continuum</div>
                <div class="brand-sub">{{ __('Records management, for teaching') }}</div>
            </div>
        </div>

        <nav class="nav">
            <a href="{{ route('dashboard') }}" class="{{ $is('dashboard') }}">{{ __('Dashboard') }}</a>

            <div class="nav-group">{{ __('Records') }}</div>
            <a href="{{ route('documents.index') }}" class="{{ $is('documents.*') }}">{{ __('Documents and records') }}</a>
            <a href="{{ route('folders.index') }}" class="{{ $is('folders.*') }}">{{ __('Folders') }}</a>
            <a href="{{ route('classification.index') }}" class="{{ $is('classification.*') }}">{{ __('Classification scheme') }}</a>
            <a class="disabled">{{ __('Retention schedule') }} <span class="soon">{{ __('phase') }} 2</span></a>
            <a class="disabled">{{ __('Mail register') }} <span class="soon">{{ __('phase') }} 3</span></a>
            <a class="disabled">{{ __('Workflows') }} <span class="soon">{{ __('phase') }} 3</span></a>

            @if ($user->can('org.manage') || $user->can('users.manage'))
                <div class="nav-group">{{ __('Organisation') }}</div>
                @can('org.manage')<a href="{{ route('org-units.index') }}" class="{{ $is('org-units.*') }}">{{ __('Units') }}</a>@endcan
                @can('users.manage')<a href="{{ route('users.index') }}" class="{{ $is('users.*') }}">{{ __('Users and roles') }}</a>@endcan
            @endif

            <div class="nav-group">{{ __('Evidence') }}</div>
            @can('audit.view')
                <a href="{{ route('audit.index') }}" class="{{ $is('audit.index') }}">{{ __('Audit trail') }}</a>
            @endcan
            <a href="{{ route('audit.mine') }}" class="{{ $is('audit.mine') }}">{{ __('My activity') }}</a>

            @if ($user->can('doctypes.manage') || $user->can('settings.manage'))
                <div class="nav-group">{{ __('Administration') }}</div>
                @can('doctypes.manage')<a href="{{ route('document-types.index') }}" class="{{ $is('document-types.*') }}">{{ __('Document types') }}</a>@endcan
                @can('settings.manage')<a href="{{ route('settings.edit') }}" class="{{ $is('settings.*') }}">{{ __('Settings') }}</a>@endcan
            @endif
        </nav>
    </aside>

    <div class="main">
        <header class="topbar">
            <span class="org">{{ \App\Models\Setting::get('organisation_name') }}</span>
            <span class="spacer"></span>
            <span class="lang">
                @foreach (config('edrms.locales') as $code => $l)
                    <a href="{{ route('locale', $code) }}" class="{{ $code === $locale ? 'on' : '' }}">{{ $l['name'] }}</a>
                @endforeach
            </span>
            <div class="who">
                <div>{{ $user->name }}</div>
                <div class="roles">{{ $user->roles->map(fn ($r) => __($r->name))->implode(', ') }} · {{ $user->orgUnit?->code ?? '—' }}</div>
            </div>
            <form method="post" action="{{ route('logout') }}" class="inline">@csrf<button class="btn btn-sm">{{ __('Sign out') }}</button></form>
        </header>

        @if ($pedago)
            <div class="pedago-strip">{{ __('Teaching mode is on: the § badges explain which standard each function applies.') }}</div>
        @endif

        <main class="content">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
