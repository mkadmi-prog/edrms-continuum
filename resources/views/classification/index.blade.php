@extends('layouts.app')
@section('title', __('Classification scheme'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Classification scheme') }} <x-norm key="classification" /></h1>
        <p class="muted">{{ __('Functions, then activities, then transactions. Folders are opened under activities and transactions.') }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('classification.export') }}">{{ __('Export CSV') }}</a>
        <a class="btn" href="{{ route('classification.index', ['closed' => $showClosed ? 0 : 1]) }}">{{ $showClosed ? __('Hide closed headings') : __('Show closed headings') }}</a>
        @can('classification.manage')<a class="btn btn-primary" href="{{ route('classification.create') }}">{{ __('New function') }}</a>@endcan
    </div>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>{{ __('Heading') }}</th><th>{{ __('Level') }}</th><th>{{ __('Responsible unit') }}</th><th>{{ __('Confidentiality') }}</th><th class="num">{{ __('Folders') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($tree as $row)
                @php($n = $row['node'])
                <tr class="{{ $n->isClosed() ? 'closed-row' : '' }}">
                    <td><div class="tree-cell"><span class="indent" style="width: {{ $row['depth'] * 24 }}px"></span><span class="mono" style="min-width:5.5rem">{{ $n->code }}</span><a href="{{ route('classification.show', $n) }}" @if ($n->level === 'function') style="font-weight:650" @endif>{{ $n->title() }}</a></div></td>
                    <td><span class="badge badge-level">{{ __(ucfirst($n->level)) }}</span></td>
                    <td class="mono">{{ $n->orgUnit?->code ?? '—' }}</td>
                    <td><x-conf :level="$n->confidentiality" /></td>
                    <td class="num">{{ $folderCounts[$n->id] ?? '' }}</td>
                    <td class="num">@if ($n->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@elseif ($n->childLevel())@can('classification.manage')<a class="btn btn-sm" href="{{ route('classification.create', ['parent' => $n->id]) }}">+ {{ __(ucfirst($n->childLevel())) }}</a>@endcan @endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{{ __('The scheme is empty. Start with a business function.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
