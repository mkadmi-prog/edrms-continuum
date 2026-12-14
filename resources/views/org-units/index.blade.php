@extends('layouts.app')
@section('title', __('Units'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Organisation chart') }} <x-norm key="org_units" /></h1>
        <p class="muted">{{ __('Units are the producers of records. A dissolved unit stays in the chart as the producer of its records.') }}</p>
    </div>
    <div class="actions"><a class="btn btn-primary" href="{{ route('org-units.create') }}">{{ __('New unit') }}</a></div>
</div>
<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>{{ __('Unit') }}</th><th>{{ __('Head') }}</th><th class="num">{{ __('Users') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
            @foreach ($tree as $row)
                @php($u = $row['unit'])
                <tr class="{{ $u->isDissolved() ? 'closed-row' : '' }}">
                    <td><div class="tree-cell"><span class="indent" style="width: {{ $row['depth'] * 22 }}px"></span>@if ($row['depth'])<span class="muted">└</span>@endif<strong class="mono">{{ $u->code }}</strong> {{ $u->localized() }}</div></td>
                    <td>{{ $u->head?->name ?? '—' }}</td>
                    <td class="num">{{ $counts[$u->id] ?? 0 }}</td>
                    <td>@if ($u->isDissolved())<span class="badge badge-closed">{{ __('Dissolved :date', ['date' => $u->dissolved_on->format('Y-m-d')]) }}</span>@else<span class="badge badge-open">{{ __('Active') }}</span>@endif</td>
                    <td class="num"><a class="btn btn-sm" href="{{ route('org-units.edit', $u) }}">{{ __('Edit') }}</a> <a class="btn btn-sm" href="{{ route('org-units.create', ['parent' => $u->id]) }}">+ {{ __('Sub-unit') }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
