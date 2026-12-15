@extends('layouts.app')
@section('title', __('Place a hold'))
@section('content')
<div class="page-head"><div class="titles"><div class="breadcrumb"><a href="{{ route('holds.index') }}">{{ __('Legal holds') }}</a></div><h1>{{ __('Place a hold') }} <x-norm key="holds" /></h1></div></div>
<form method="post" action="{{ route('holds.store') }}" class="card stack">@csrf
    <div class="field"><label class="req" for="title">{{ __('Title') }}</label><input id="title" name="title" value="{{ old('title') }}" required placeholder="{{ __('e.g. Dispute with a supplier') }}"></div>
    <div class="field"><label class="req" for="reason">{{ __('Reason and authority') }}</label><textarea id="reason" name="reason" required placeholder="{{ __('Case number, court, auditor, requesting official…') }}">{{ old('reason') }}</textarea></div>
    <div class="field"><label for="folders">{{ __('Folder references') }}</label><textarea id="folders" name="folders" placeholder="3711/1/2026&#10;4585/2/2025">{{ old('folders') }}</textarea><div class="hint">{{ __('One per line. You can add folders later.') }}</div></div>
    <div><button class="btn btn-primary">{{ __('Place the hold') }}</button></div>
</form>
@endsection
