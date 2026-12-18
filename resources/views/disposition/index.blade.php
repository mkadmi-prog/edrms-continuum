@extends('layouts.app')
@section('title', __('Disposition'))
@section('content')
<div class="page-head">
    <div class="titles"><h1>{{ __('Disposition') }} <x-norm key="disposition" /></h1>
        <p class="muted">{{ __('Closed folders whose retention has expired. Destruction and transfer go through a list: prepared, approved by another person with the archives authority\'s reference, then executed.') }}</p></div>
    <div class="actions"><a class="btn" href="{{ route('retention.index') }}">{{ __('Retention schedule') }}</a> <a class="btn" href="{{ route('holds.index') }}">{{ __('Legal holds') }}</a></div>
</div>
@if (session('refused'))<div class="card alert"><strong>{{ __('Not added:') }}</strong> @foreach (session('refused') as $ref => $why)<div><span class="mono">{{ $ref }}</span> — {{ $why }}</div>@endforeach</div>@endif

<div class="card">
    <h2>{{ __('To transfer to intermediate storage') }} ({{ $toSemi->count() }}) <x-norm key="semi_active" /></h2>
    <p class="muted" style="font-size:.88rem">{{ __('Closed folders whose active period is over and that are still kept in the offices. Transfer them to the intermediate (semi-active) storage, where they stay until their disposition date.') }}</p>
    <form method="post" action="{{ route('folders.semi-active') }}" class="stack">@csrf
        <div class="table-wrap"><table>
            <thead><tr><th></th><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Unit') }}</th><th>{{ __('Closed') }}</th><th>{{ __('End of active period') }}</th><th>{{ __('Due on') }}</th></tr></thead>
            <tbody>
            @forelse ($toSemi as $f)
                <tr><td>@can('folders.semi_active')<input type="checkbox" name="folders[]" value="{{ $f->id }}">@endcan</td>
                    <td class="mono"><a href="{{ route('folders.show', $f) }}">{{ $f->reference }}</a></td><td>{{ $f->title }}</td><td class="mono">{{ $f->orgUnit->code }}</td>
                    <td>{{ $f->closed_on->format('Y-m-d') }}</td><td>{{ $f->active_until->format('Y-m-d') }}</td><td>{{ $f->disposition_due_on?->format('Y-m-d') ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('No folder is waiting for transfer to intermediate storage.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @can('folders.semi_active')@if ($toSemi->isNotEmpty())
            <div class="row">
                <div class="field"><label class="req" for="semi_active_location">{{ __('Storage location') }}</label><input id="semi_active_location" name="semi_active_location" required placeholder="{{ __('e.g. Intermediate repository, room 2, shelf B') }}"></div>
                <div class="field"><label for="semi_active_on">{{ __('Transfer date') }}</label><input id="semi_active_on" type="date" name="semi_active_on" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}"></div>
            </div>
            <div><button class="btn btn-primary">{{ __('Transfer the selected folders') }}</button></div>
        @endif @endcan
    </form>
    @if ($slips->isNotEmpty())
        <p style="font-size:.88rem;margin-top:.8rem">{{ __('Transfer slips') }} : @foreach ($slips as $ref)<a class="mono" href="{{ route('folders.semi-active.slip', $ref) }}">{{ $ref }}</a>@if (! $loop->last), @endif @endforeach</p>
    @endif
</div>

<div class="card">
    <h2>{{ __('Due for disposition') }} ({{ $due->count() }})</h2>
    <form method="get" class="filters no-print">
        <div class="field"><select name="action" onchange="this.form.submit()"><option value="">{{ __('All actions') }}</option>@foreach (config('edrms.dispositions') as $key => $d)<option value="{{ $key }}" @selected(request('action') === $key)>{{ $d['abbr'] }} — {{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
    </form>
    <form method="post" action="{{ route('disposition.store') }}" class="stack">@csrf
        <div class="table-wrap"><table>
            <thead><tr><th></th><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Heading') }}</th><th>{{ __('Unit') }}</th><th>{{ __('Closed') }}</th><th>{{ __('Due on') }}</th><th>{{ __('Action') }}</th></tr></thead>
            <tbody>
            @forelse ($due as $f)
                @php($held = $f->holds->whereNull('released_at')->isNotEmpty())
                <tr><td>@can('disposition.propose')<input type="checkbox" name="folders[]" value="{{ $f->id }}" @disabled($held)>@endcan</td>
                    <td class="mono"><a href="{{ route('folders.show', $f) }}">{{ $f->reference }}</a></td><td>{{ $f->title }}</td>
                    <td class="mono" title="{{ $f->classification->title() }}">{{ $f->classification->code }}</td><td class="mono">{{ $f->orgUnit->code }}</td>
                    <td>{{ $f->closed_on->format('Y-m-d') }}</td><td>{{ $f->disposition_due_on->format('Y-m-d') }}</td>
                    <td><span class="badge disp-{{ $f->disposition_action }}">{{ \App\Models\RetentionRule::dispositionAbbr($f->disposition_action) }}</span> @if ($held)<span class="stage stage-hold">{{ __('Legal hold') }}</span>@endif</td></tr>
            @empty
                <tr><td colspan="8" class="muted">{{ __('No folder is due for disposition today.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @can('disposition.propose')@if ($due->isNotEmpty())
            <div class="row">
                <div class="field"><label class="req" for="type">{{ __('Create a list with the selected folders') }}</label>
                    <select id="type" name="type"><option value="destruction">{{ __('Destruction list') }} (إت / إن)</option><option value="transfer">{{ __('Transfer to the archives authority') }} (ح.د / إن)</option></select></div>
                <div class="field"><label for="justification">{{ __('Justification') }}</label><input id="justification" name="justification" placeholder="{{ __('e.g. Annual review of expired records') }}"></div>
            </div>
            <div><button class="btn btn-primary">{{ __('Create the list') }}</button></div>
        @endif @endcan
    </form>
</div>

<div class="grid grid-2">
    <div class="card">
        <h2>{{ __('Lists') }}</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Type') }}</th><th class="num">{{ __('Folders') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
            @forelse ($batches as $b)
                <tr><td class="mono"><a href="{{ route('disposition.show', $b) }}">{{ $b->reference }}</a></td><td>{{ $b->typeLabel() }}</td><td class="num">{{ $b->items_count }}</td><td><span class="badge badge-batch-{{ $b->status }}">{{ __(ucfirst($b->status)) }}</span></td></tr>
            @empty
                <tr><td colspan="4" class="muted">{{ __('No list yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    <div>
        <div class="card">
            <h2>{{ __('Due within a year') }}</h2>
            <ul class="events">@forelse ($upcoming as $f)<li><span class="mono">{{ $f->disposition_due_on->format('Y-m-d') }}</span> <a href="{{ route('folders.show', $f) }}" class="mono">{{ $f->reference }}</a> {{ $f->title }} <span class="badge disp-{{ $f->disposition_action }}">{{ \App\Models\RetentionRule::dispositionAbbr($f->disposition_action) }}</span></li>@empty<li class="muted">—</li>@endforelse</ul>
        </div>
        <div class="card">
            <h2>{{ __('Awaiting an event') }}</h2>
            <p class="hint">{{ __('Closed folders whose retention starts at an event (end of a contract, of a validity…) not yet recorded on the folder.') }}</p>
            <ul class="events">@forelse ($awaiting as $f)<li><a href="{{ route('folders.show', $f) }}" class="mono">{{ $f->reference }}</a> {{ $f->title }}</li>@empty<li class="muted">—</li>@endforelse</ul>
        </div>
    </div>
</div>
@endsection
