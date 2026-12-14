@php
    $locale = app()->getLocale();
    $dir = config("edrms.locales.$locale.dir", 'ltr');
    $demo = \App\Models\Setting::flag('demo_mode');
    $demoAccounts = $demo ? \App\Models\User::query()->where('email', 'like', '%@demo.edrms')->where('is_active', true)->with(['roles', 'orgUnit'])->orderBy('id')->get() : collect();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Sign in') }} · EDRMS-Continuum</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ config('edrms.version') }}">
</head>
<body>
<div class="login-page">
    <div class="login-card">
        <div class="brand">
            <div class="brand-mark">C</div>
            <div>
                <div class="brand-name">EDRMS-Continuum</div>
                <div class="brand-sub">{{ __('Electronic documents and records management, for teaching') }}</div>
            </div>
        </div>

        @include('partials.flash')

        <form method="post" action="{{ url('/login') }}" class="stack">
            @csrf
            <div class="field">
                <label for="email">{{ __('Email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">{{ __('Password') }}</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <label class="check"><input type="checkbox" name="remember" value="1"> {{ __('Remember me') }}</label>
            <button class="btn btn-primary" style="width:100%">{{ __('Sign in') }}</button>
        </form>

        <p class="muted" style="margin-top:1rem;font-size:.8rem">
            @foreach (config('edrms.locales') as $code => $l)
                <a href="{{ route('locale', $code) }}">{{ $l['name'] }}</a>@if (! $loop->last) · @endif
            @endforeach
        </p>

        @if ($demoAccounts->isNotEmpty())
            <div class="demo-box">
                <strong>{{ __('Demonstration accounts') }}</strong> — {{ __('password') }}: <code>demo2026</code>
                <table>
                    @foreach ($demoAccounts as $a)
                        <tr><td><code>{{ $a->email }}</code></td><td>{{ $a->roles->map(fn ($r) => __($r->name))->implode(', ') }}</td></tr>
                    @endforeach
                </table>
                <div class="muted" style="margin-top:.4rem">{{ __('Fictitious data only. The demonstration is reset regularly.') }}</div>
            </div>
        @endif
    </div>
</div>
</body>
</html>
