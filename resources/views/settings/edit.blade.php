@extends('layouts.app')
@section('title', __('Settings'))
@section('content')
<div class="page-head">
    <div class="titles"><h1>{{ __('Settings') }}</h1></div>
</div>
<div class="grid grid-2">
    <form method="post" action="{{ route('settings.update') }}" class="card stack">
        @csrf @method('put')
        <h2>{{ __('General') }}</h2>
        <div class="field"><label class="req" for="organisation_name">{{ __('Name of the organisation') }}</label><input id="organisation_name" name="organisation_name" type="text" value="{{ old('organisation_name', $organisation) }}" required></div>
        <label class="check"><input type="checkbox" name="pedagogical_mode" value="1" @checked($pedagogical)> {{ __('Teaching mode: show the § badges explaining each standard') }}</label>
        <label class="check"><input type="checkbox" name="demo_mode" value="1" @checked($demo)> {{ __('Demonstration mode: show the demo accounts on the sign-in page and reset the demo every night') }}</label>
        <label class="check"><input type="checkbox" name="assistant_learning" value="1" @checked($learning)> {{ __('Classification assistant: learn from the decisions of archivists (switch off during an experiment)') }}</label>
        <div><button class="btn btn-primary">{{ __('Save') }}</button></div>
    </form>
    <div>
        <div class="card">
            <h2>{{ __('Technical engines') }}</h2>
            <p class="muted" style="font-size:.85rem">{{ __('Each engine sits behind an interface and is chosen in the .env file; changing it does not affect modules or data.') }}</p>
            <dl class="meta">
                <dt>{{ __('File storage') }}</dt><dd class="mono">{{ $drivers['storage'] }}</dd>
                <dt>{{ __('Search') }}</dt><dd class="mono">{{ $drivers['search'] }}</dd>
                <dt>{{ __('OCR') }}</dt><dd class="mono">{{ $drivers['ocr'] }}</dd>
                <dt>{{ __('Classification assistant') }}</dt><dd class="mono">{{ $drivers['assistant'] }}</dd>
            </dl>
        </div>
        <div class="card">
            <h2>{{ __('Usage of the hosting plan') }}</h2>
            <dl class="meta">
                <dt>{{ __('Database') }}</dt><dd>@if ($usage['database'] !== null){{ $usage['database'] }} MB / 100 MB @if ($usage['database'] > 80)<span class="badge conf-3">{{ __('near the limit') }}</span>@endif @else — @endif</dd>
                <dt>{{ __('Stored files') }}</dt><dd>{{ $usage['files'] }} ({{ round($usage['bytes'] / 1048576, 1) }} MB)</dd>
                <dt>{{ __('Audit events') }}</dt><dd>{{ $usage['events'] }}</dd>
                <dt>{{ __('Version') }}</dt><dd class="mono">EDRMS-Continuum {{ config('edrms.version') }}</dd>
            </dl>
        </div>
        <div class="card">
            <h2>{{ __('Modules') }}</h2>
            <ul class="events">
                @foreach ($modules as $m)
                    <li>{{ __($m['label']) }} @if ($m['phase'] <= 1)<span class="badge badge-open">{{ __('available') }}</span>@else<span class="badge badge-closed">{{ __('phase :n', ['n' => $m['phase']]) }}</span>@endif</li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
