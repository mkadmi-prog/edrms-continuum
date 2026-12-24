@php
    $locale = app()->getLocale();
    $dir = config("edrms.locales.$locale.dir", 'ltr');
    $user = auth()->user();
    $pedago = \App\Models\Setting::flag('pedagogical_mode');
    $pedagoHidden = session('hide_norms', false);
    $is = fn (string ...$patterns) => request()->routeIs(...$patterns) ? 'active' : '';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'EDRMS-Continuum') · EDRMS-Continuum</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ config('edrms.version') }}">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            @include('partials.logo', ['size' => 38, 'bg' => '#ffffff'])
            <div>
                <div class="brand-name">EDRMS-Continuum</div>
                <div class="brand-sub" dir="rtl" lang="ar">{{ config('edrms.product.name_ar') }}</div>
            </div>
        </div>

        <nav class="nav">
            <a href="{{ route('dashboard') }}" class="{{ $is('dashboard') }}">{{ __('Dashboard') }}</a>

            <div class="nav-group">{{ __('Records') }}</div>
            <a href="{{ route('documents.index') }}" class="{{ $is('documents.*') }}">{{ __('Documents and records') }}</a>
            <a href="{{ route('folders.index') }}" class="{{ $is('folders.*') }}">{{ __('Folders') }}</a>
            <a href="{{ route('classification.index') }}" class="{{ $is('classification.*') }}">{{ __('Classification scheme') }}</a>
            <a href="{{ route('retention.index') }}" class="{{ $is('retention.*') }}">{{ __('Retention schedule') }}</a>
            @can('assistant.use')<a href="{{ route('assistant.index') }}" class="{{ $is('assistant.*') }}">{{ __('Classification assistant') }}</a>@endcan
            @can('disposition.view')
                <a href="{{ route('disposition.index') }}" class="{{ $is('disposition.*') }}">{{ __('Disposition') }}@php($dueCount = \App\Models\Folder::query()->due()->count())@if ($dueCount) <span class="soon">{{ $dueCount }}</span>@endif</a>
                <a href="{{ route('holds.index') }}" class="{{ $is('holds.*') }}">{{ __('Legal holds') }}</a>
            @endcan
            <div class="nav-group">{{ __('Mail and workflows') }}</div>
            @php($taskCount = \App\Models\WorkflowTask::query()->for($user)->count())
            <a href="{{ route('workflow.tasks') }}" class="{{ $is('workflow.tasks') }}">{{ __('My tasks') }}@if ($taskCount) <span class="soon hot">{{ $taskCount }}</span>@endif</a>
            @php($overdue = \App\Models\MailItem::query()->visibleTo($user)->overdue()->count())
            <a href="{{ route('mail.index') }}" class="{{ $is('mail.*') }}">{{ __('Mail register') }}@if ($overdue) <span class="soon hot" title="{{ __('Overdue replies') }}">{{ $overdue }}</span>@endif</a>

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

            @if ($user->can('doctypes.manage') || $user->can('settings.manage') || $user->can('workflow.manage'))
                <div class="nav-group">{{ __('Administration') }}</div>
                @can('doctypes.manage')<a href="{{ route('document-types.index') }}" class="{{ $is('document-types.*') }}">{{ __('Document types') }}</a>@endcan
                @can('workflow.manage')<a href="{{ route('workflow.templates') }}" class="{{ $is('workflow.templates*') }}">{{ __('Approval circuits') }}</a>@endcan
                @can('settings.manage')<a href="{{ route('settings.edit') }}" class="{{ $is('settings.*') }}">{{ __('Settings') }}</a>@endcan
            @endif
        </nav>

        <a class="signature" href="{{ route('about') }}" title="{{ __('About EDRMS-Continuum') }}">
            @include('partials.logo', ['size' => 18])
            <span>EDRMS-Continuum v{{ config('edrms.version') }}<br>© {{ config('edrms.product.author') }}</span>
        </a>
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
            <div class="pedago-strip">
                @if ($pedagoHidden)
                    {{ __('The § explanations are hidden for you.') }}
                    <form method="post" action="{{ route('teaching-mode') }}" class="inline">@csrf<button class="linkish">{{ __('Show them') }}</button></form>
                @else
                    {{ __('Teaching mode is on: the § badges explain which standard each function applies.') }}
                    <form method="post" action="{{ route('teaching-mode') }}" class="inline">@csrf<button class="linkish">{{ __('Hide them for me') }}</button></form>
                @endif
            </div>
        @endif

        <main class="content">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
