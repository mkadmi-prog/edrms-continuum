@extends('layouts.app')
@section('title', $user->exists ? __('Edit user') : __('New user'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('users.index') }}">{{ __('Nominative list of users') }}</a></div>
        <h1>{{ $user->exists ? $user->name : __('New user') }}</h1>
    </div>
</div>
<form method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="stack">
    @csrf
    @if ($user->exists) @method('put') @endif
    <div class="grid grid-2">
        <div class="card stack">
            <h2>{{ __('Identity') }}</h2>
            <div class="field"><label class="req" for="name">{{ __('Full name') }}</label><input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required></div>
            <div class="field"><label class="req" for="email">{{ __('Email') }}</label><input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required></div>
            <div class="field"><label for="job_title">{{ __('Job title') }}</label><input id="job_title" name="job_title" type="text" value="{{ old('job_title', $user->job_title) }}"></div>
            <div class="field"><label for="org_unit_id">{{ __('Unit') }}</label>
                <select id="org_unit_id" name="org_unit_id"><option value="">—</option>
                    @foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(old('org_unit_id', $user->org_unit_id) == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach
                </select></div>
            <div class="field"><label for="locale">{{ __('Interface language') }}</label>
                <select id="locale" name="locale">@foreach (config('edrms.locales') as $code => $l)<option value="{{ $code }}" @selected(old('locale', $user->locale) === $code)>{{ $l['name'] }}</option>@endforeach</select></div>
            <div class="row">
                <div class="field"><label class="{{ $user->exists ? '' : 'req' }}" for="password">{{ __('Password') }}</label><input id="password" name="password" type="password" autocomplete="new-password" @if (! $user->exists) required @endif>@if ($user->exists)<div class="hint">{{ __('Leave empty to keep the current password.') }}</div>@endif</div>
                <div class="field"><label for="password_confirmation">{{ __('Confirm password') }}</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password"></div>
            </div>
            <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> {{ __('Active account') }}</label>
        </div>
        <div class="card stack">
            <h2>{{ __('Roles and clearance') }} <x-norm key="users" /></h2>
            <div class="field">
                <span class="label">{{ __('Roles') }}</span>
                @php($checked = old('roles', $userRoles))
                @foreach ($roles as $r)
                    <label class="check" style="margin-bottom:.35rem"><input type="checkbox" name="roles[]" value="{{ $r->id }}" @checked(in_array($r->id, $checked))> <span><strong>{{ __($r->name) }}</strong> <span class="muted" style="font-size:.8rem">{{ __($r->description) }}</span></span></label>
                @endforeach
            </div>
            <div class="field"><label class="req" for="clearance">{{ __('Clearance level') }} <x-norm key="clearance" /></label>
                <select id="clearance" name="clearance">@foreach (config('edrms.confidentiality') as $lvl => $name)<option value="{{ $lvl }}" @selected(old('clearance', $user->clearance) == $lvl)>{{ __($name) }}</option>@endforeach</select>
                <div class="hint">{{ __('The highest confidentiality level this user may see.') }}</div></div>
        </div>
    </div>
    <div><button class="btn btn-primary">{{ __('Save') }}</button> <a class="btn" href="{{ route('users.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
