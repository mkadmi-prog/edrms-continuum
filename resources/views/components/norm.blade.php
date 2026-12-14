@props(['key'])
@php($norm = config("norms.$key"))
@if ($norm && \App\Models\Setting::flag('pedagogical_mode'))
    <details class="norm">
        <summary>{{ $norm['ref'] }}</summary>
        <div class="norm-body">
            <div class="ref">{{ $norm['ref'] }}</div>
            <div>{{ $norm[app()->getLocale()] ?? $norm['en'] }}</div>
            @if (app()->getLocale() !== 'fr' && isset($norm['fr']))
                <div class="fr">{{ $norm['fr'] }}</div>
            @endif
        </div>
    </details>
@endif
