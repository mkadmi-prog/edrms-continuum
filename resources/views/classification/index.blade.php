@extends('layouts.app')
@section('title', __('Classification scheme'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Classification scheme') }} <x-norm key="classification" /></h1>
        <p class="muted">{{ __('Levels') }} : @foreach ($levels as $l)<span class="badge badge-level">{{ $l->depth }}. {{ $l->localized('name') }}</span> @endforeach — {{ __('folders are opened at the lowest open heading.') }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('classification.export') }}">{{ __('Export CSV') }}</a>
        @can('classification.manage')
            <a class="btn" href="{{ route('classification.levels') }}">{{ __('Levels and import') }}</a>
            <a class="btn btn-primary" href="{{ route('classification.create') }}">{{ __('New function') }}</a>
        @endcan
    </div>
</div>
<form method="get" class="card filters">
    <div class="field"><label for="q">{{ __('Search a code or a title') }}</label><input id="q" name="q" type="search" value="{{ $q }}" placeholder="2141, {{ __('recruitment') }}, التوظيف…"></div>
    <div class="field"><label for="levels">{{ __('Levels shown') }}</label>
        <select id="levels" name="levels">@for ($i = 1; $i <= max($deepest, 1); $i++)<option value="{{ $i }}" @selected($maxDepth == $i)>{{ $i }} — {{ \App\Models\ClassificationLevel::nameFor($i) }}</option>@endfor</select></div>
    <label class="check"><input type="checkbox" name="closed" value="1" @checked($showClosed)> {{ __('Closed headings') }}</label>
    <input type="hidden" name="closed" value="0" disabled>
    <div><button class="btn">{{ __('Show') }}</button></div>
</form>
<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>{{ __('Heading') }}</th><th>{{ __('Level') }}</th><th>{{ __('Retention') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Folders') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($tree as $row)
                @php($n = $row['node'])
                <tr class="{{ $n->isClosed() ? 'closed-row' : '' }}">
                    <td><div class="tree-cell"><span class="indent" style="width: {{ ($q === '' ? $row['depth'] : 0) * 22 }}px"></span><span class="mono" style="min-width:5.5rem">{{ $n->code }}</span><a href="{{ route('classification.show', $n) }}" @if ($n->depth === 1) style="font-weight:650" @endif @if (! $n->title_en || app()->getLocale() === 'ar') dir="auto" @endif>{{ $n->title() }}</a>
                        @if ($n->isCommon())<span class="badge badge-common" title="{{ __('Common heading of the national scheme') }}">{{ __('common') }}</span>@endif
                        @if ($row['has_children'] && $q === '' && $row['depth'] + 1 >= $maxDepth)<a class="muted" style="font-size:.8rem" href="{{ route('classification.show', $n) }}">▸</a>@endif
                    </div></td>
                    <td><span class="badge badge-level">{{ $n->levelName() }}</span></td>
                    <td>@if ($n->retentionRule)<span class="badge disp-{{ $n->retentionRule->final_disposition }}" title="{{ $n->retentionRule->summary() }}">{{ $n->retentionRule->active_years ?? '·' }}+{{ $n->retentionRule->semi_active_years ?? 0 }} {{ \App\Models\RetentionRule::dispositionAbbr($n->retentionRule->final_disposition) }}</span>@endif</td>
                    <td class="mono">{{ $n->orgUnit?->code ?? '' }}</td>
                    <td class="num">{{ $folderCounts[$n->id] ?? '' }}</td>
                    <td class="num">@if ($n->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@else @can('classification.manage')<a class="btn btn-sm" href="{{ route('classification.create', ['parent' => $n->id]) }}">+</a>@endcan @endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{{ $q !== '' ? __('No heading matches.') : __('The scheme is empty. Start with a business function, or load the national common scheme (Levels and import).') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
