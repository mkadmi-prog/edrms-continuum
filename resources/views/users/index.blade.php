@extends('layouts.app')
@section('title', __('Users and roles'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Nominative list of users') }} <x-norm key="users" /></h1>
        <p class="muted">{{ __('Each user belongs to a unit, holds one or more roles and has a clearance level.') }} <x-norm key="clearance" /></p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('users.import') }}">{{ __('Import CSV') }}</a>
        <a class="btn btn-primary" href="{{ route('users.create') }}">{{ __('New user') }}</a>
    </div>
</div>
<form class="filters" method="get">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Name or email') }}">
    <select name="unit"><option value="">{{ __('All units') }}</option>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(request('unit') == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select>
    <select name="role"><option value="">{{ __('All roles') }}</option>@foreach ($roles as $r)<option value="{{ $r->key }}" @selected(request('role') === $r->key)>{{ __($r->name) }}</option>@endforeach</select>
    <button class="btn">{{ __('Filter') }}</button>
</form>
<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Job title') }}</th><th>{{ __('Unit') }}</th><th>{{ __('Roles') }}</th><th>{{ __('Clearance') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($users as $u)
                <tr class="{{ $u->is_active ? '' : 'closed-row' }}">
                    <td><strong>{{ $u->name }}</strong><div class="muted" style="font-size:.8rem">{{ $u->email }}</div></td>
                    <td>{{ $u->job_title }}</td>
                    <td class="mono">{{ $u->orgUnit?->code ?? '—' }}</td>
                    <td>{{ $u->roles->map(fn ($r) => __($r->name))->implode(', ') ?: '—' }}</td>
                    <td><x-conf :level="$u->clearance" /></td>
                    <td>@if ($u->is_active)<span class="badge badge-open">{{ __('Active') }}</span>@else<span class="badge badge-closed">{{ __('Inactive') }}</span>@endif</td>
                    <td class="num"><a class="btn btn-sm" href="{{ route('users.edit', $u) }}">{{ __('Edit') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('No user found.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
</div>
@endsection
