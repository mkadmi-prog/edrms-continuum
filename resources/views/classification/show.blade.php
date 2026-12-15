@extends('layouts.app')
@section('title', $node->label())
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('classification.index') }}">{{ __('Classification scheme') }}</a>@foreach ($ancestors as $a) › <a href="{{ route('classification.show', $a) }}" title="{{ $a->title() }}">{{ $a->code }}</a>@endforeach</div>
        <h1><span class="mono">{{ $node->code }}</span> <span dir="auto">{{ $node->title() }}</span></h1>
        <span class="badge badge-level">{{ $node->levelName() }}</span>
        @if ($node->isCommon())<span class="badge badge-common">{{ __('Common heading (national scheme)') }}</span>@else<span class="badge">{{ __('Specific to the organisation') }}</span>@endif
        @if ($node->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@else<span class="badge badge-open">{{ __('Open') }}</span>@endif
        <x-conf :level="$node->confidentiality" />
    </div>
    <div class="actions">
        @if ($node->acceptsFolders())@can('folders.create')<a class="btn btn-primary" href="{{ route('folders.create', ['heading' => $node->id]) }}">{{ __('Open a folder here') }}</a>@endcan @endif
        @can('classification.manage')
            @if (! $node->isClosed())<a class="btn" href="{{ route('classification.create', ['parent' => $node->id]) }}">+ {{ \App\Models\ClassificationLevel::nameFor($node->depth + 1) }}</a>@endif
            <a class="btn" href="{{ route('classification.edit', $node) }}">{{ __('Edit') }}</a>
        @endcan
    </div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card">
            <dl class="meta">
                <dt>{{ __('Arabic') }}</dt><dd dir="rtl">{{ $node->title_ar ?: '—' }}</dd>
                <dt>{{ __('English') }}</dt><dd>{{ $node->title_en ?: '—' }}</dd>
                <dt>{{ __('French') }}</dt><dd>{{ $node->title_fr ?: '—' }}</dd>
                <dt>{{ __('Description') }}</dt><dd>{{ $node->description ?: '—' }}</dd>
                <dt>{{ __('Scope note') }}</dt><dd>{{ $node->scope_note ?: '—' }}</dd>
                <dt>{{ __('Responsible unit') }}</dt><dd>{{ $node->orgUnit?->label() ?? '—' }}</dd>
                @if ($node->isClosed())<dt>{{ __('Closed') }}</dt><dd>{{ $node->closed_at->format('Y-m-d') }} — {{ $node->closed_reason }}</dd>@endif
            </dl>
        </div>

        @if ($node->children->isNotEmpty())
            <div class="card">
                <h2>{{ __('Sub-headings') }} · {{ \App\Models\ClassificationLevel::nameFor($node->depth + 1) }}</h2>
                <div class="table-wrap"><table>
                    <tbody>
                    @foreach ($node->children as $c)
                        <tr class="{{ $c->isClosed() ? 'closed-row' : '' }}"><td class="mono" style="width:6rem">{{ $c->code }}</td><td><a href="{{ route('classification.show', $c) }}" dir="auto">{{ $c->title() }}</a></td>
                            <td>@if ($c->retentionRule)<span class="badge disp-{{ $c->retentionRule->final_disposition }}">{{ $c->retentionRule->active_years ?? '·' }}+{{ $c->retentionRule->semi_active_years ?? 0 }} {{ \App\Models\RetentionRule::dispositionAbbr($c->retentionRule->final_disposition) }}</span>@endif</td>
                            <td class="num">@if ($c->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@endif</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif

        <div class="card">
            <h2>{{ __('Folders under this heading') }} <x-norm key="folders" /></h2>
            <div class="table-wrap"><table>
                <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Documents') }}</th><th>{{ __('Lifecycle') }}</th></tr></thead>
                <tbody>
                @forelse ($folders as $f)
                    <tr><td class="mono">{{ $f->reference }}</td><td><a href="{{ route('folders.show', $f) }}">{{ $f->title }}</a></td><td class="mono">{{ $f->orgUnit->code }}</td><td class="num">{{ $f->documents_count }}</td><td><x-stage :folder="$f" /></td></tr>
                @empty
                    <tr><td colspan="5" class="muted">{{ __('No folder visible to you.') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    </div>
    <div>
        <div class="card">
            <h3>{{ __('Retention rule') }} <x-norm key="retention" /></h3>
            @if ($rule)
                @include('retention._rule', ['rule' => $rule, 'inherited' => $rule->classification_node_id !== $node->id])
            @else
                <p class="muted">{{ __('No retention rule applies to this heading yet.') }}</p>
            @endif
            @can('retention.manage')
                <a class="btn btn-sm" href="{{ route('retention.edit', $node) }}">{{ $node->retentionRule ? __('Edit the rule') : __('Define a rule for this heading') }}</a>
            @endcan
        </div>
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
