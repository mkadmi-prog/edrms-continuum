@extends('layouts.app')
@section('title', $node->label())
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('classification.index') }}">{{ __('Classification scheme') }}</a>@foreach ($ancestors as $a) › <a href="{{ route('classification.show', $a) }}">{{ $a->code }}</a>@endforeach</div>
        <h1><span class="mono">{{ $node->code }}</span> {{ $node->title() }}</h1>
        <span class="badge badge-level">{{ __(ucfirst($node->level)) }}</span>
        @if ($node->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@else<span class="badge badge-open">{{ __('Open') }}</span>@endif
        <x-conf :level="$node->confidentiality" />
    </div>
    <div class="actions">
        @if ($node->acceptsFolders())@can('folders.create')<a class="btn btn-primary" href="{{ route('folders.create', ['heading' => $node->id]) }}">{{ __('Open a folder here') }}</a>@endcan @endif
        @can('classification.manage')
            @if (! $node->isClosed() && $node->childLevel())<a class="btn" href="{{ route('classification.create', ['parent' => $node->id]) }}">+ {{ __(ucfirst($node->childLevel())) }}</a>@endif
            <a class="btn" href="{{ route('classification.edit', $node) }}">{{ __('Edit') }}</a>
        @endcan
    </div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card">
            <dl class="meta">
                <dt>{{ __('English') }}</dt><dd>{{ $node->title_en }}</dd>
                <dt>{{ __('French') }}</dt><dd>{{ $node->title_fr ?: '—' }}</dd>
                <dt>{{ __('Arabic') }}</dt><dd dir="rtl">{{ $node->title_ar ?: '—' }}</dd>
                <dt>{{ __('Description') }}</dt><dd>{{ $node->description ?: '—' }}</dd>
                <dt>{{ __('Scope note') }}</dt><dd>{{ $node->scope_note ?: '—' }}</dd>
                <dt>{{ __('Responsible unit') }}</dt><dd>{{ $node->orgUnit?->label() ?? '—' }}</dd>
                <dt>{{ __('Retention rule') }}</dt><dd class="muted">{{ __('Linked in phase 2 (retention schedule).') }}</dd>
                @if ($node->isClosed())<dt>{{ __('Closed') }}</dt><dd>{{ $node->closed_at->format('Y-m-d') }} — {{ $node->closed_reason }}</dd>@endif
            </dl>
        </div>

        @if ($node->children->isNotEmpty())
            <div class="card">
                <h2>{{ __('Sub-headings') }}</h2>
                <ul class="events">@foreach ($node->children as $c)<li><span class="mono">{{ $c->code }}</span> <a href="{{ route('classification.show', $c) }}">{{ $c->title() }}</a> @if ($c->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@endif</li>@endforeach</ul>
            </div>
        @endif

        @if ($node->level !== 'function')
            <div class="card">
                <h2>{{ __('Folders under this heading') }} <x-norm key="folders" /></h2>
                <div class="table-wrap"><table>
                    <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Documents') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                    @forelse ($folders as $f)
                        <tr><td class="mono">{{ $f->reference }}</td><td><a href="{{ route('folders.show', $f) }}">{{ $f->title }}</a></td><td class="mono">{{ $f->orgUnit->code }}</td><td class="num">{{ $f->documents_count }}</td><td>@if ($f->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@else<span class="badge badge-open">{{ __('Open') }}</span>@endif</td></tr>
                    @empty
                        <tr><td colspan="5" class="muted">{{ __('No folder visible to you.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
        @endif
    </div>
    <div>
        @can('classification.manage')
            <div class="card">
                @if ($node->isClosed())
                    <h3>{{ __('Reopen this heading') }}</h3>
                    <form method="post" action="{{ route('classification.reopen', $node) }}">@csrf<button class="btn">{{ __('Reopen') }}</button></form>
                @else
                    <h3>{{ __('Close this heading') }} <x-norm key="classification_close" /></h3>
                    <p class="muted" style="font-size:.85rem">{{ __('Closing also closes its sub-headings. Existing folders keep their classification; no new folder can be opened here.') }}</p>
                    <form method="post" action="{{ route('classification.close', $node) }}" class="stack">@csrf
                        <div class="field"><label class="req" for="reason">{{ __('Reason') }}</label><input id="reason" name="reason" type="text" required placeholder="{{ __('e.g. activity transferred to another unit') }}"></div>
                        <button class="btn btn-danger">{{ __('Close heading') }}</button>
                    </form>
                @endif
            </div>
        @endcan
    </div>
</div>
@endsection
