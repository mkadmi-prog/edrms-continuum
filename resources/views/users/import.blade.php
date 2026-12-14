@extends('layouts.app')
@section('title', __('Import users'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('users.index') }}">{{ __('Nominative list of users') }}</a></div>
        <h1>{{ __('Import users from a CSV file') }}</h1>
        <p class="muted">{{ __('Useful to create the accounts of a whole class before a practical session.') }}</p>
    </div>
</div>
<div class="grid grid-2">
    <form method="post" action="{{ route('users.import.store') }}" enctype="multipart/form-data" class="card stack">
        @csrf
        <div class="field"><label class="req" for="file">{{ __('CSV file') }}</label><input id="file" type="file" name="file" accept=".csv,text/csv" required></div>
        <div><button class="btn btn-primary">{{ __('Import') }}</button></div>
    </form>
    <div class="card">
        <h2>{{ __('Expected format') }}</h2>
        <p>{{ __('One line per user, with this header line:') }}</p>
        <p><code>name,email,job_title,unit_code,roles,clearance,password</code></p>
        <ul>
            <li><code>unit_code</code>: {{ __('code of an existing unit') }}</li>
            <li><code>roles</code>: {{ __('one or more role keys separated by |, e.g. agent|registry_clerk') }}</li>
            <li><code>clearance</code>: 0 = {{ __('Public') }}, 1 = {{ __('Internal') }}, 2 = {{ __('Confidential') }}, 3 = {{ __('Secret') }}</li>
        </ul>
        <p class="muted">{{ __('Role keys') }}: @foreach (config('edrms.roles') as $k => $n)<code>{{ $k }}</code>@if (! $loop->last), @endif @endforeach</p>
        <a class="btn" href="{{ route('users.template') }}">{{ __('Download a template') }}</a>
    </div>
</div>
@endsection
