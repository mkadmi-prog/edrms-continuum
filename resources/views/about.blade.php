@php
    $locale = app()->getLocale();
    $dir = config("edrms.locales.$locale.dir", 'ltr');
    $p = config('edrms.product');
    $version = config('edrms.version');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('About') }} · EDRMS-Continuum</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ $version }}">
</head>
<body>
<div class="login-page">
    <svg class="login-rings" viewBox="0 0 600 600" aria-hidden="true">
        <circle cx="300" cy="300" r="290"/><circle cx="300" cy="300" r="215"/><circle cx="300" cy="300" r="140"/><circle cx="300" cy="300" r="65"/>
        <path d="M300 0v600M0 300h600"/>
    </svg>
    <div class="login-card stack" style="width:min(760px,100%)">
        <div class="about-hero">
            @include('partials.logo', ['size' => 72])
            <div>
                <h1 style="margin:0">EDRMS-Continuum <span class="muted" style="font-size:1rem;font-weight:400">v{{ $version }}</span></h1>
                <div class="brand-sub" dir="rtl" lang="ar" style="font-size:1.05rem">{{ $p['name_ar'] }}</div>
                <div class="muted">{{ __('Electronic documents and records management, for teaching') }}</div>
            </div>
        </div>

        <dl class="meta">
            <dt>{{ __('Author') }}</dt>
            <dd><strong>{{ $p['author'] }}</strong> · <span dir="rtl" lang="ar">{{ $p['author_ar'] }}</span><br><a href="{{ $p['author_url'] }}" target="_blank" rel="noopener">{{ str_replace('https://', '', $p['author_url']) }}</a></dd>
            <dt>{{ __('Purpose') }}</dt>
            <dd>{{ __('A complete, working EDRMS built to teach records management: every function shows the standard it applies.') }}</dd>
            <dt>{{ __('Standards') }}</dt>
            <dd>ISO 15489-1:2016 · MoReq2010 · ISO 23081 · ISO 14721 (OAIS) · ISO 16175 · ISO/IEC 27001 · PREMIS · {{ __('Omani law 60/2007 and the common scheme and retention schedule of the NRAA (2012)') }}</dd>
            <dt>{{ __('Name') }}</dt>
            <dd>{{ __('"Continuum" refers to the records continuum model (Frank Upward): records are managed as one continuous whole, from creation to archives. The four rings of the logo are its four dimensions: create, capture, organise, pluralise.') }}</dd>
            <dt>{{ __('Licence') }}</dt>
            <dd>{{ __('Free and open-source software') }} ({{ $p['license'] }}) · <a href="{{ $p['repository'] }}" target="_blank" rel="noopener">GitHub</a></dd>
        </dl>

        <div>
            <strong>{{ __('How to cite') }}</strong>
            <div class="cite">Mkadmi, A. ({{ $p['year'] }}). EDRMS-Continuum: {{ $p['name_fr'] }} / {{ $p['name_ar'] }} (Version {{ $version }}) [Computer software]. {{ $p['repository'] }}</div>
        </div>

        <p class="muted" style="font-size:.8rem;margin:0">© {{ $p['year'] }} {{ $p['author'] }}. {{ __('The demonstration data are fictitious.') }}</p>
        <div><a class="btn" href="{{ auth()->check() ? route('dashboard') : route('login') }}">← {{ auth()->check() ? __('Dashboard') : __('Sign in') }}</a></div>
    </div>
</div>
</body>
</html>
