@extends('layouts.app')
@section('title', $folder->reference)
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('folders.index') }}">{{ __('Folders') }}</a> › <a href="{{ route('classification.show', $folder->classification) }}">{{ $folder->classification->label() }}</a></div>
        <h1>{{ $folder->title }}</h1>
        <span class="mono">{{ $folder->reference }}</span>
        @if ($folder->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@else<span class="badge badge-open">{{ __('Open') }}</span>@endif
        <x-stage :folder="$folder" />
        <x-conf :level="$folder->confidentiality" />
    </div>
    <div class="actions">
        @can('addDocument', $folder)<a class="btn btn-primary" href="{{ route('documents.create', ['folder' => $folder->id]) }}">{{ __('Capture a document in this folder') }}</a>@endcan
        @can('close', $folder)
            <form method="post" action="{{ route('folders.close', $folder) }}" class="inline" onsubmit="return confirm('{{ __('Close this folder? No document can be added afterwards.') }}')">@csrf<button class="btn">{{ __('Close the folder') }}</button></form>
        @endcan
    </div>
</div>
<div class="grid grid-side">
    <div class="card">
        @if ($folder->disposition_status === 'destroyed')<div class="alert">{{ __('The files of this folder were destroyed on :d under list :ref. Only the metadata remains, as evidence.', ['d' => $folder->disposed_at->format('Y-m-d'), 'ref' => $batch?->reference]) }}</div>@endif
        @if ($folder->disposition_status === 'transferred')<div class="alert">{{ __('This folder was transferred to the archives authority on :d (list :ref).', ['d' => $folder->disposed_at->format('Y-m-d'), 'ref' => $batch?->reference]) }}</div>@endif
        <h2>{{ __('Documents') }}</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>{{ __('Identifier') }}</th><th>{{ __('Title') }}</th><th>{{ __('Type') }}</th><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
            @forelse ($documents as $d)
                <tr><td class="mono">{{ $d->identifier }}</td><td><a href="{{ route('documents.show', $d) }}">{{ $d->title }}</a></td><td>{{ $d->type?->localized() ?? '—' }}</td><td>{{ $d->document_date?->format('Y-m-d') }}</td><td><x-status :document="$d" /></td></tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('This folder is empty.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    <div class="card">
        <dl class="meta">
            <dt>{{ __('Heading') }}</dt><dd><a href="{{ route('classification.show', $folder->classification) }}">{{ $folder->classification->label() }}</a></dd>
            <dt>{{ __('Unit') }}</dt><dd>{{ $folder->orgUnit->label() }}</dd>
            <dt>{{ __('Opened on') }}</dt><dd>{{ $folder->opened_on->format('Y-m-d') }} — {{ $folder->opener?->name }}</dd>
            <dt>{{ __('Closed on') }}</dt><dd>{{ $folder->closed_on?->format('Y-m-d') ?? '—' }}</dd>
            <dt>{{ __('Description') }}</dt><dd>{{ $folder->description ?: '—' }}</dd>
        </dl>
    </div>
</div>
<div class="grid grid-2">
    <div class="card">
        <h2>{{ __('Lifecycle') }} <x-norm key="retention" /></h2>
        <dl class="meta">
            <dt>{{ __('Stage') }}</dt><dd><x-stage :folder="$folder" /></dd>
            <dt>{{ __('Retention rule') }}</dt><dd>@if ($rule)<a href="{{ route('classification.show', $rule->heading) }}" class="mono">{{ $rule->rule_number ?? $rule->heading->code }}</a> — {{ $rule->summary() }}@else<span class="muted">{{ __('None: define a rule on the heading.') }}</span>@endif</dd>
            @if ($rule && $rule->isEventBased())<dt>{{ __('Starting event') }}</dt><dd dir="auto">{{ $rule->active_event }}<div>{{ $folder->trigger_event_on?->format('Y-m-d') ?? __('not recorded yet') }}</div></dd>@endif
            <dt>{{ __('End of active period') }}</dt><dd>{{ $folder->active_until?->format('Y-m-d') ?? '—' }}</dd>
            <dt>{{ __('Intermediate storage') }}</dt><dd>@if ($folder->semi_active_on){{ $folder->semi_active_on->format('Y-m-d') }} — {{ $folder->semi_active_location }}<div><a class="mono" href="{{ route('folders.semi-active.slip', $folder->semi_active_reference) }}">{{ $folder->semi_active_reference }}</a> · {{ $folder->semiActiveBy?->name }}</div>@else<span class="muted">{{ $folder->isClosed() ? __('still in the office') : '—' }}</span>@endif</dd>
            <dt>{{ __('Disposition date') }}</dt><dd>{{ $folder->disposition_due_on?->format('Y-m-d') ?? ($folder->isClosed() ? '—' : __('calculated at closure')) }}</dd>
            <dt>{{ __('Final action') }}</dt><dd>@if ($folder->disposition_action)<span class="badge disp-{{ $folder->disposition_action }}">{{ config('edrms.dispositions.'.$folder->disposition_action.'.'.app()->getLocale()) ?? $folder->disposition_action }} ({{ \App\Models\RetentionRule::dispositionAbbr($folder->disposition_action) }})</span>@else — @endif</dd>
            @if ($batch)<dt>{{ __('Disposition list') }}</dt><dd><a class="mono" href="{{ route('disposition.show', $batch) }}">{{ $batch->reference }}</a></dd>@endif
        </dl>
        @if ($folder->canGoSemiActive() && auth()->user()->can('folders.semi_active'))
            <form method="post" action="{{ route('folders.semi-active') }}" class="row" style="align-items:end">@csrf
                <input type="hidden" name="folders[]" value="{{ $folder->id }}">
                <div class="field"><label class="req" for="semi_active_location">{{ __('Storage location') }}</label><input id="semi_active_location" name="semi_active_location" required placeholder="{{ __('e.g. Intermediate repository, room 2, shelf B') }}"></div>
                <div class="field"><label>&nbsp;</label><button class="btn">{{ __('Transfer to intermediate storage') }}</button></div>
            </form>
        @endif
        @if ($rule && $rule->isEventBased() && ! $folder->isDisposed() && auth()->user()->can('folders.close'))
            <form method="post" action="{{ route('folders.event', $folder) }}" class="row">@csrf
                <div class="field"><label for="trigger_event_on">{{ __('Date of the event') }}</label><input id="trigger_event_on" type="date" name="trigger_event_on" value="{{ $folder->trigger_event_on?->toDateString() }}" max="{{ now()->toDateString() }}" required></div>
                <div class="field"><label>&nbsp;</label><button class="btn">{{ __('Save the date') }}</button></div>
            </form>
        @endif
    </div>
    <div class="card">
        <h2>{{ __('Legal holds') }} <x-norm key="holds" /></h2>
        <ul class="events">
            @forelse ($folder->holds as $h)
                <li><a class="mono" href="{{ route('holds.show', $h) }}">{{ $h->reference }}</a> {{ $h->title }} @if ($h->isActive())<span class="stage stage-hold">{{ __('Active') }}</span>@else<span class="badge badge-closed">{{ __('Released') }}</span>@endif</li>
            @empty
                <li class="muted">{{ __('No hold on this folder.') }}</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
