@extends('layouts.app')
@section('title', __('Mail register'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Mail register') }} <x-norm key="mail" /></h1>
        <p class="muted">{{ __('Every incoming and outgoing letter receives a number and a date, is routed to the unit in charge, then filed in the folder of its matter.') }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('mail.register', ['direction' => $direction === 'out' ? 'out' : 'in']) }}">{{ __('Print the register') }}</a>
        @unless (auth()->user()->hasRole('observer'))<a class="btn" href="{{ route('mail.create', ['direction' => 'out']) }}">{{ __('Outgoing mail') }}</a>@endunless
        @can('mail.register')<a class="btn btn-primary" href="{{ route('mail.create', ['direction' => 'in']) }}">{{ __('Register incoming mail') }}</a>@endcan
    </div>
</div>

<div class="cycle mail-kpi" style="grid-template-columns: repeat(4, minmax(0, 1fr))">
    <a class="step s1" href="{{ route('mail.index', ['state' => 'open']) }}"><span class="n">{{ $counts['open'] }}</span><span class="l">{{ __('Incoming mail being handled') }}</span></a>
    <a class="step s4" href="{{ route('mail.index', ['state' => 'overdue']) }}"><span class="n">{{ $counts['overdue'] }}</span><span class="l">{{ __('Overdue replies') }}</span></a>
    <a class="step s2" href="{{ route('mail.index', ['state' => 'mine']) }}"><span class="n">{{ $counts['mine'] }}</span><span class="l">{{ __('Assigned to me') }}</span></a>
    <a class="step s3" href="{{ route('mail.index', ['direction' => 'out', 'state' => 'open']) }}"><span class="n">{{ $counts['pending'] }}</span><span class="l">{{ __('Outgoing mail to dispatch') }}</span></a>
</div>

<form method="get" class="card filters">
    <div class="field"><label for="direction">{{ __('Direction') }}</label><select id="direction" name="direction">
        <option value="in" @selected($direction === 'in')>{{ __('Incoming') }}</option><option value="out" @selected($direction === 'out')>{{ __('Outgoing') }}</option><option value="all" @selected($direction === 'all')>{{ __('All') }}</option></select></div>
    <div class="field"><label for="state">{{ __('Status') }}</label><select id="state" name="state">
        <option value="">{{ __('All') }}</option><option value="open" @selected(request('state') === 'open')>{{ __('Open') }}</option><option value="overdue" @selected(request('state') === 'overdue')>{{ __('Overdue') }}</option><option value="mine" @selected(request('state') === 'mine')>{{ __('Assigned to me') }}</option></select></div>
    <div class="field"><label for="org_unit_id">{{ __('Unit') }}</label><select id="org_unit_id" name="org_unit_id"><option value="">{{ __('All units') }}</option>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(request('org_unit_id') == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select></div>
    <div class="field"><label for="q">{{ __('Search') }}</label><input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="IN-2026-00012, {{ __('subject, correspondent') }}"></div>
    <div><button class="btn">{{ __('Filter') }}</button></div>
</form>

<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Correspondent') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Unit') }}</th><th>{{ __('Reply due') }}</th><th>{{ __('Status') }}</th></tr></thead>
        <tbody>
        @forelse ($items as $m)
            <tr class="{{ $m->isOverdue() ? 'overdue-row' : '' }}">
                <td class="mono"><a href="{{ route('mail.show', $m) }}">{{ $m->number ?? '—' }}</a> <span class="dir dir-{{ $m->direction }}">{{ $m->isIncoming() ? __('In') : __('Out') }}</span></td>
                <td>{{ ($m->registered_at ?? $m->created_at)->format('Y-m-d') }}</td>
                <td dir="auto">{{ $m->correspondent }}</td>
                <td><a href="{{ route('mail.show', $m) }}" dir="auto">{{ $m->subject }}</a></td>
                <td class="mono">{{ $m->orgUnit?->code }}</td>
                <td>{{ $m->isIncoming() ? $m->due_on?->format('Y-m-d') : '' }}</td>
                <td><x-mail-status :mail="$m" /></td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">{{ __('No mail found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $items->links() }}
</div>
@endsection
