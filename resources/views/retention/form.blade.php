@extends('layouts.app')
@section('title', __('Retention rule').' '.$node->code)
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('retention.index') }}">{{ __('Retention schedule') }}</a> › <a href="{{ route('classification.show', $node) }}">{{ $node->code }}</a></div>
        <h1>{{ __('Retention rule') }} · <span class="mono">{{ $node->code }}</span> <span dir="auto">{{ $node->title() }}</span> <x-norm key="retention" /></h1>
        @if ($rule->exists && $rule->origin === 'common')<div class="alert">{{ __('Rule of the national schedule. Correct it only to fix a reading error or to apply an official amendment; every change is in the audit trail.') }}</div>@endif
        @if ($inherited)<p class="muted">{{ __('This heading currently inherits rule :r of :code. Saving creates a rule of its own.', ['r' => $inherited->rule_number ?? '—', 'code' => $inherited->heading->code]) }}</p>@endif
    </div>
</div>
<form method="post" action="{{ route('retention.update', $node) }}" class="card stack">
    @csrf @method('put')
    <div class="row">
        <div class="field"><label for="rule_number">{{ __('Rule number') }}</label><input id="rule_number" name="rule_number" value="{{ old('rule_number', $rule->rule_number) }}" placeholder="5.1.1.1"></div>
        <div class="field"><label for="org_unit_id">{{ __('Responsible unit') }}</label>
            <select id="org_unit_id" name="org_unit_id"><option value="">—</option>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(old('org_unit_id', $rule->org_unit_id) == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select></div>
        <div class="field"><label for="responsible_unit">{{ __('Responsible (text of the schedule)') }}</label><input id="responsible_unit" name="responsible_unit" dir="auto" value="{{ old('responsible_unit', $rule->responsible_unit) }}"></div>
    </div>
    <div class="row">
        <label class="check"><input type="checkbox" name="primary_copy" value="1" @checked(old('primary_copy', $rule->primary_copy))> {{ __('Primary copy (ن.أ)') }}</label>
        <label class="check"><input type="checkbox" name="secondary_copy" value="1" @checked(old('secondary_copy', $rule->secondary_copy))> {{ __('Secondary copy (ن.ث)') }}</label>
    </div>
    <h3>{{ __('Active period (current)') }}</h3>
    <div class="row">
        <div class="field"><label for="active_years">{{ __('Years') }}</label><input id="active_years" name="active_years" type="number" min="0" max="200" value="{{ old('active_years', $rule->active_years) }}"></div>
        <div class="field"><label for="active_trigger">{{ __('Starts at') }}</label><select id="active_trigger" name="active_trigger"><option value="closure" @selected(old('active_trigger', $rule->active_trigger) === 'closure')>{{ __('the closure of the folder') }}</option><option value="event" @selected(old('active_trigger', $rule->active_trigger) === 'event')>{{ __('an event recorded on the folder') }}</option></select></div>
        <div class="field"><label for="active_event">{{ __('Event') }}</label><input id="active_event" name="active_event" dir="auto" value="{{ old('active_event', $rule->active_event) }}" placeholder="{{ __('e.g. end of the contract') }}"></div>
    </div>
    <h3>{{ __('Semi-active period (intermediate)') }}</h3>
    <div class="row">
        <div class="field"><label for="semi_active_years">{{ __('Years') }}</label><input id="semi_active_years" name="semi_active_years" type="number" min="0" max="200" value="{{ old('semi_active_years', $rule->semi_active_years) }}"></div>
        <div class="field"><label for="semi_active_event">{{ __('Condition') }}</label><input id="semi_active_event" name="semi_active_event" dir="auto" value="{{ old('semi_active_event', $rule->semi_active_event) }}"></div>
    </div>
    <div class="field"><label class="req">{{ __('Final disposition') }}</label>
        @foreach (config('edrms.dispositions') as $key => $d)
            <label class="check"><input type="radio" name="final_disposition" value="{{ $key }}" @checked(old('final_disposition', $rule->final_disposition) === $key)> <span class="badge disp-{{ $key }}">{{ $d['abbr'] }}</span> {{ $d[app()->getLocale()] ?? $d['en'] }}</label>
        @endforeach
    </div>
    <div class="field"><label for="notes">{{ __('Notes') }}</label><textarea id="notes" name="notes" dir="auto">{{ old('notes', $rule->notes) }}</textarea></div>
    <div class="field"><label for="legal_basis">{{ __('Legal basis') }}</label><input id="legal_basis" name="legal_basis" value="{{ old('legal_basis', $rule->legal_basis) }}" placeholder="{{ __('Law 60/2007 on records and archives') }}"></div>
    <div><button class="btn btn-primary">{{ __('Save and recalculate the folders') }}</button> <a class="btn" href="{{ route('classification.show', $node) }}">{{ __('Cancel') }}</a></div>
</form>
@if ($rule->exists && $rule->origin !== 'common')
    <form method="post" action="{{ route('retention.destroy', $node) }}" onsubmit="return confirm('{{ __('Delete this rule? The folders will inherit the rule of the heading above, if any.') }}')">@csrf @method('delete')<button class="btn btn-danger">{{ __('Delete the rule') }}</button></form>
@endif
@endsection
