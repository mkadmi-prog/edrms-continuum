@extends('layouts.app')
@section('title', $hold->reference)
@section('content')
<div class="page-head">
    <div class="titles"><div class="breadcrumb"><a href="{{ route('holds.index') }}">{{ __('Legal holds') }}</a></div>
        <h1><span class="mono">{{ $hold->reference }}</span> {{ $hold->title }}</h1>
        @if ($hold->isActive())<span class="stage stage-hold">{{ __('Active') }}</span>@else<span class="badge badge-closed">{{ __('Released') }}</span>@endif</div>
</div>
<div class="grid grid-side">
    <div class="card">
        <h2>{{ __('Folders under hold') }}</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Heading') }}</th><th>{{ __('Lifecycle') }}</th></tr></thead>
            <tbody>
            @forelse ($hold->folders as $f)
                <tr><td class="mono">{{ $f->reference }}</td><td><a href="{{ route('folders.show', $f) }}">{{ $f->title }}</a></td><td class="mono">{{ $f->classification->code }}</td><td><x-stage :folder="$f" /></td></tr>
            @empty
                <tr><td colspan="4" class="muted">{{ __('No folder yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if ($hold->isActive())@can('holds.manage')
            <form method="post" action="{{ route('holds.folders', $hold) }}" class="stack">@csrf
                <div class="field"><label for="folders">{{ __('Add folders (references)') }}</label><textarea id="folders" name="folders" required></textarea></div>
                <div><button class="btn">{{ __('Add') }}</button></div>
            </form>
        @endcan @endif
    </div>
    <div>
        <div class="card"><dl class="meta">
            <dt>{{ __('Reason') }}</dt><dd>{{ $hold->reason }}</dd>
            <dt>{{ __('Placed') }}</dt><dd>{{ $hold->placed_at->format('Y-m-d H:i') }} — {{ $hold->placer?->name }}</dd>
            @if (! $hold->isActive())<dt>{{ __('Released') }}</dt><dd>{{ $hold->released_at->format('Y-m-d H:i') }} — {{ $hold->releaser?->name }}<div class="muted">{{ $hold->release_reason }}</div></dd>@endif
        </dl></div>
        @if ($hold->isActive())@can('holds.manage')
            <div class="card"><h3>{{ __('Release the hold') }}</h3>
                <form method="post" action="{{ route('holds.release', $hold) }}" class="stack">@csrf
                    <div class="field"><label class="req" for="release_reason">{{ __('Reason') }}</label><input id="release_reason" name="release_reason" required placeholder="{{ __('e.g. final judgment delivered') }}"></div>
                    <button class="btn btn-danger">{{ __('Release') }}</button>
                </form></div>
        @endcan @endif
    </div>
</div>
@endsection
