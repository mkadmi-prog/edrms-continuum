{{-- Inline preview of a file: $url, $name, optional $download --}}
@php($kind = \App\Support\Preview::kind($name))
<div class="card preview no-print">
    <div class="card-head"><h2>{{ __('Preview') }}</h2><span class="muted" style="font-size:.85rem">{{ $name }}</span>@isset($download)<a href="{{ $download }}">{{ __('Download') }}</a>@endisset</div>
    @if ($kind === 'pdf')
        <iframe src="{{ $url }}#view=FitH" title="{{ $name }}" loading="lazy"></iframe>
    @elseif ($kind === 'image')
        <img src="{{ $url }}" alt="{{ $name }}" loading="lazy">
    @elseif ($kind === 'text')
        <iframe src="{{ $url }}" title="{{ $name }}" class="text" loading="lazy"></iframe>
    @else
        <p class="muted">{{ __('This format cannot be displayed in the browser. Download the file to open it.') }}</p>
    @endif
</div>
