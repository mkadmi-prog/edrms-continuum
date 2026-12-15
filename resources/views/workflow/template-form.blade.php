@extends('layouts.app')
@section('title', $template->exists ? $template->code : __('New circuit'))
@section('content')
@php($steps = array_pad($template->steps ?? [], max(count($template->steps ?? []) + 2, 4), []))
<div class="page-head"><div class="titles"><div class="breadcrumb"><a href="{{ route('workflow.templates') }}">{{ __('Approval circuits') }}</a></div><h1>{{ $template->exists ? $template->localized('name') : __('New circuit') }} <x-norm key="workflow" /></h1></div></div>
<form method="post" action="{{ $template->exists ? route('workflow.templates.update', $template) : route('workflow.templates.store') }}" class="card stack">
    @csrf @if ($template->exists) @method('put') @endif
    <div class="row">
        <div class="field"><label class="req" for="code">{{ __('Code') }}</label><input id="code" name="code" value="{{ old('code', $template->code) }}" required placeholder="LETTER"></div>
        <div class="field"><label class="req" for="name_en">{{ __('Name (English)') }}</label><input id="name_en" name="name_en" value="{{ old('name_en', $template->name_en) }}" required></div>
        <div class="field"><label for="name_fr">{{ __('Name (French)') }}</label><input id="name_fr" name="name_fr" value="{{ old('name_fr', $template->name_fr) }}"></div>
        <div class="field"><label for="name_ar">{{ __('Name (Arabic)') }}</label><input id="name_ar" name="name_ar" dir="rtl" value="{{ old('name_ar', $template->name_ar) }}"></div>
    </div>
    <div class="field"><label for="description">{{ __('Description') }}</label><textarea id="description" name="description">{{ old('description', $template->description) }}</textarea></div>
    <h3>{{ __('Steps') }}</h3>
    <p class="hint">{{ __('Who acts: unit_head (head of the unit of the document), unit_head:DG (head of a given unit), role:records_manager (anyone with that role), initiator (the author). Leave the name empty to remove a step.') }}</p>
    <div class="table-wrap"><table>
        <thead><tr><th>#</th><th>{{ __('Name (English)') }}</th><th>{{ __('Name (French)') }}</th><th>{{ __('Name (Arabic)') }}</th><th>{{ __('Who acts') }}</th><th>{{ __('Action') }}</th><th>{{ __('Days') }}</th></tr></thead>
        <tbody>
        @foreach ($steps as $i => $s)
            <tr><td>{{ $i + 1 }}</td>
                <td><input name="steps[{{ $i }}][name_en]" value="{{ $s['name_en'] ?? '' }}"></td>
                <td><input name="steps[{{ $i }}][name_fr]" value="{{ $s['name_fr'] ?? '' }}"></td>
                <td><input name="steps[{{ $i }}][name_ar]" value="{{ $s['name_ar'] ?? '' }}" dir="rtl"></td>
                <td><input name="steps[{{ $i }}][assignee]" value="{{ $s['assignee'] ?? 'unit_head' }}" list="assignees"></td>
                <td><select name="steps[{{ $i }}][action]">@foreach (\App\Models\WorkflowTemplate::ACTIONS as $a)<option value="{{ $a }}" @selected(($s['action'] ?? 'approve') === $a)>{{ \App\Models\WorkflowTask::actionLabel($a) }}</option>@endforeach</select></td>
                <td><input name="steps[{{ $i }}][days]" type="number" min="1" max="90" value="{{ $s['days'] ?? 3 }}" style="width:5rem"></td></tr>
        @endforeach
        </tbody>
    </table></div>
    <datalist id="assignees"><option value="unit_head"><option value="initiator">@foreach ($units as $u)<option value="unit_head:{{ $u->code }}">@endforeach @foreach (array_keys(config('edrms.roles')) as $r)<option value="role:{{ $r }}">@endforeach</datalist>
    <label class="check"><input type="checkbox" name="declare_on_completion" value="1" @checked(old('declare_on_completion', $template->declare_on_completion))> {{ __('At the end, declare the document as a record') }}</label>
    <label class="check"><input type="checkbox" name="outgoing_on_completion" value="1" @checked(old('outgoing_on_completion', $template->outgoing_on_completion))> {{ __('At the end, send the letter to the mail office for dispatch') }}</label>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $template->is_active))> {{ __('Active') }}</label>
    <div><button class="btn btn-primary">{{ __('Save') }}</button></div>
</form>
@endsection
