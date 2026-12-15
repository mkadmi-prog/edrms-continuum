@extends('layouts.app')
@section('title', $direction === 'in' ? __('Register incoming mail') : __('Outgoing mail'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('mail.index', ['direction' => $direction]) }}">{{ __('Mail register') }}</a></div>
        <h1>{{ $direction === 'in' ? __('Register incoming mail') : __('Outgoing mail') }} <x-norm key="mail" /></h1>
        <p class="muted">{{ $direction === 'in' ? __('The number and the date of registration are given automatically. Attach the scanned letter.') : __('Prepared by the unit; the mail office gives the number when it dispatches the letter.') }}</p>
        @if ($replyTo)<div class="alert">{{ __('Reply to') }} <a class="mono" href="{{ route('mail.show', $replyTo) }}">{{ $replyTo->number }}</a> — {{ $replyTo->subject }}</div>@endif
    </div>
</div>
<form method="post" action="{{ route('mail.store') }}" enctype="multipart/form-data" class="stack">
    @csrf
    <input type="hidden" name="direction" value="{{ $direction }}">
    @if ($replyTo)<input type="hidden" name="reply_to_id" value="{{ $replyTo->id }}">@endif
    <div class="grid grid-2">
        <div class="card stack">
            <h2>{{ __('The letter') }}</h2>
            <div class="field"><label class="req" for="correspondent">{{ $direction === 'in' ? __('Sender') : __('Recipient') }}</label><input id="correspondent" name="correspondent" dir="auto" required value="{{ old('correspondent', $replyTo?->correspondent) }}" placeholder="{{ __('Organisation and person') }}"></div>
            <div class="row">
                <div class="field"><label for="correspondent_reference">{{ $direction === 'in' ? __('Their reference') : __('Our reference') }}</label><input id="correspondent_reference" name="correspondent_reference" value="{{ old('correspondent_reference') }}"></div>
                <div class="field"><label for="letter_date">{{ __('Date of the letter') }}</label><input id="letter_date" name="letter_date" type="date" value="{{ old('letter_date', $direction === 'out' ? now()->toDateString() : null) }}"></div>
            </div>
            <div class="field"><label class="req" for="subject">{{ __('Subject') }}</label><input id="subject" name="subject" dir="auto" required value="{{ old('subject', $replyTo ? __('Reply:').' '.$replyTo->subject : null) }}"></div>
            <div class="field"><label for="summary">{{ __('Summary') }}</label><textarea id="summary" name="summary" dir="auto">{{ old('summary') }}</textarea></div>
            <div class="field"><label for="file">{{ $direction === 'in' ? __('Scanned letter') : __('Letter (signed copy)') }}</label><input id="file" name="file" type="file"><div class="hint">{{ __('PDF recommended. Its SHA-256 fingerprint is recorded at registration.') }}</div></div>
        </div>
        <div class="card stack">
            <h2>{{ __('Registration and routing') }}</h2>
            <div class="row">
                <div class="field"><label class="req" for="channel">{{ __('Channel') }}</label><select id="channel" name="channel">@foreach (config('edrms.mail.channels') as $c)<option value="{{ $c }}" @selected(old('channel', $replyTo?->channel) === $c)>{{ \App\Models\MailItem::channelLabel($c) }}</option>@endforeach</select></div>
                @if ($direction === 'in')<div class="field"><label for="received_on">{{ __('Received on') }}</label><input id="received_on" name="received_on" type="date" value="{{ old('received_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}"></div>@endif
            </div>
            <div class="row">
                <div class="field"><label class="req" for="priority">{{ __('Priority') }}</label><select id="priority" name="priority"><option value="normal">{{ __('Normal') }}</option><option value="urgent" @selected(old('priority') === 'urgent')>{{ __('Urgent') }}</option><option value="very_urgent" @selected(old('priority') === 'very_urgent')>{{ __('Very urgent') }}</option></select></div>
                <div class="field"><label class="req" for="confidentiality">{{ __('Confidentiality') }}</label><select id="confidentiality" name="confidentiality">@foreach (config('edrms.confidentiality') as $lvl => $name)@if ($lvl <= auth()->user()->clearance)<option value="{{ $lvl }}" @selected(old('confidentiality', $replyTo?->confidentiality ?? 1) == $lvl)>{{ __($name) }}</option>@endif @endforeach</select></div>
            </div>
            @if ($direction === 'in')
                <div class="field"><label for="due_on">{{ __('Reply due') }}</label><input id="due_on" name="due_on" type="date" value="{{ old('due_on') }}"><div class="hint">{{ __('Empty: 14 days (normal), 5 days (urgent) or 2 days (very urgent) after receipt.') }}</div></div>
            @endif
            <div class="field"><label @class(['req' => $direction === 'out']) for="org_unit_id">{{ $direction === 'in' ? __('Route to unit') : __('Unit sending the letter') }}</label>
                <select id="org_unit_id" name="org_unit_id" @required($direction === 'out')><option value="">—</option>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(old('org_unit_id', $replyTo?->org_unit_id ?? ($direction === 'out' ? auth()->user()->org_unit_id : null)) == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select></div>
            @if ($direction === 'in')
                <div class="row">
                    <div class="field"><label for="assigned_to">{{ __('Person (optional)') }}</label><select id="assigned_to" name="assigned_to"><option value="">—</option>@foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                    <div class="field"><label for="instruction">{{ __('Instruction') }}</label><select id="instruction" name="instruction">@foreach (config('edrms.mail.instructions') as $i)<option value="{{ $i }}">{{ \App\Models\MailItem::instructionLabel($i) }}</option>@endforeach</select></div>
                </div>
                <div class="field"><label for="routing_comment">{{ __('Comment for the unit') }}</label><input id="routing_comment" name="routing_comment" value="{{ old('routing_comment') }}"></div>
            @elseif (auth()->user()->can('mail.register'))
                <label class="check"><input type="checkbox" name="dispatch_now" value="1" checked> {{ __('Register and dispatch now (gives the number)') }}</label>
            @endif
        </div>
    </div>
    <div><button class="btn btn-primary">{{ $direction === 'in' ? __('Register') : __('Save') }}</button> <a class="btn" href="{{ route('mail.index', ['direction' => $direction]) }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
