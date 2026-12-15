@extends('layouts.app')
@section('title', __('Retention schedule'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Retention schedule') }} <x-norm key="retention" /></h1>
        <p class="muted">{{ __('Each rule is attached to a heading of the scheme; folders inherit the rule of their heading or of the nearest heading above.') }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('retention.export') }}">{{ __('Export CSV') }}</a>
        @can('disposition.view')<a class="btn btn-primary" href="{{ route('disposition.index') }}">{{ __('Disposition') }}</a>@endcan
    </div>
</div>
<div class="kpi">
    @foreach (config('edrms.dispositions') as $key => $d)
        <a class="card" href="{{ route('retention.index', ['disposition' => $key]) }}"><div class="n">{{ $counts[$key] ?? 0 }}</div><span class="badge disp-{{ $key }}">{{ $d[app()->getLocale()] ?? $d['en'] }} ({{ $d['abbr'] }})</span></a>
    @endforeach
</div>
<form method="get" class="card filters">
    <div class="field"><label for="q">{{ __('Search') }}</label><input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="2141, 1.1.1.4, {{ __('unit') }}…"></div>
    <div class="field"><label for="disposition">{{ __('Final disposition') }}</label><select id="disposition" name="disposition"><option value="">{{ __('All') }}</option>@foreach (config('edrms.dispositions') as $key => $d)<option value="{{ $key }}" @selected(request('disposition') === $key)>{{ $d['abbr'] }} — {{ $d[app()->getLocale()] ?? $d['en'] }}</option>@endforeach</select></div>
    <div class="field"><label for="origin">{{ __('Origin') }}</label><select id="origin" name="origin"><option value="">{{ __('All') }}</option><option value="common" @selected(request('origin') === 'common')>{{ __('National schedule') }}</option><option value="specific" @selected(request('origin') === 'specific')>{{ __('Specific to the organisation') }}</option></select></div>
    <div><button class="btn">{{ __('Filter') }}</button></div>
</form>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>{{ __('Rule') }}</th><th>{{ __('Code') }}</th><th>{{ __('Heading') }}</th><th>{{ __('Responsible') }}</th><th class="num">{{ __('Active') }}</th><th class="num">{{ __('Semi-active') }}</th><th>{{ __('Final disposition') }}</th><th>{{ __('Notes') }}</th></tr></thead>
        <tbody>
        @forelse ($rules as $r)
            <tr>
                <td class="mono">{{ $r->rule_number ?? '—' }}</td>
                <td class="mono"><a href="{{ route('classification.show', $r->heading) }}">{{ $r->heading->code }}</a></td>
                <td dir="auto">{{ $r->heading->title() }}</td>
                <td dir="auto" style="font-size:.85rem">{{ $r->orgUnit?->code ?? $r->responsible_unit }}</td>
                <td class="num">{{ $r->active_years ?? '—' }}@if ($r->isEventBased()) <span title="{{ $r->active_event }}">⏱</span>@endif</td>
                <td class="num">{{ $r->semi_active_years ?? '—' }}</td>
                <td><span class="badge disp-{{ $r->final_disposition }}">{{ \App\Models\RetentionRule::dispositionAbbr($r->final_disposition) }}</span></td>
                <td dir="rtl" style="font-size:.8rem">{{ \Illuminate\Support\Str::limit($r->notes, 70) }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="muted">{{ __('No rule yet. Load the national schedule from Classification scheme › Levels and import, or define rules on headings.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $rules->links() }}
    <p class="hint">⏱ {{ __('The active period starts at an event recorded on the folder (end of a contract, of a validity…) instead of the closure of the folder.') }}</p>
</div>
@endsection
