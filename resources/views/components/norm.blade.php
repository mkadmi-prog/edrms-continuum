@props(['key'])
@php($norm = config("norms.$key"))
@if ($norm && \App\Models\Setting::flag('pedagogical_mode') && ! session('hide_norms', false))
    <details class="norm">
        <summary>{{ $norm['ref'] }}</summary>
        <div class="norm-body">
            <div class="ref">{{ $norm['ref'] }}</div>
            <div>{{ $norm[app()->getLocale()] ?? $norm['en'] }}</div>
        </div>
    </details>
@endif
