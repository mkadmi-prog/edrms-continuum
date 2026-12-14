@extends('layouts.app')
@section('title', __('Access refused'))
@section('content')
<div class="card" style="max-width:640px">
    <h1>{{ __('Access refused') }}</h1>
    <p>{{ __('Your roles, your unit or your clearance level do not allow this action or this document.') }}</p>
    <p class="muted" style="font-size:.88rem">{{ __('This is access control at work: permissions follow roles, documents stay within their unit, and confidential items are invisible to users without the matching clearance.') }}</p>
    <p><x-norm key="clearance" /> <x-norm key="users" /></p>
    <a class="btn" href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}">{{ __('Back') }}</a>
</div>
@endsection
