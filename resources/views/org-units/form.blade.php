@extends('layouts.app')
@section('title', $unit->exists ? __('Edit unit') : __('New unit'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('org-units.index') }}">{{ __('Organisation chart') }}</a></div>
        <h1>{{ $unit->exists ? __('Edit unit :code', ['code' => $unit->code]) : __('New unit') }}</h1>
    </div>
</div>
<form method="post" action="{{ $unit->exists ? route('org-units.update', $unit) : route('org-units.store') }}" class="card stack">
    @csrf
    @if ($unit->exists) @method('put') @endif
    <div class="row">
        <div class="field"><label class="req" for="code">{{ __('Code') }}</label><input id="code" name="code" type="text" value="{{ old('code', $unit->code) }}" required maxlength="30"><div class="hint">{{ __('Short and stable, e.g. FIN, HR-REC.') }}</div></div>
        <div class="field"><label for="parent_id">{{ __('Parent unit') }}</label>
            <select id="parent_id" name="parent_id"><option value="">— {{ __('none (top level)') }} —</option>
                @foreach ($tree as $row)<option value="{{ $row['unit']->id }}" @selected(old('parent_id', $unit->parent_id) == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach
            </select></div>
    </div>
    <div class="row">
        <div class="field"><label class="req" for="name_en">{{ __('Name (English)') }}</label><input id="name_en" name="name_en" type="text" value="{{ old('name_en', $unit->name_en) }}" required></div>
        <div class="field"><label for="name_fr">{{ __('Name (French)') }}</label><input id="name_fr" name="name_fr" type="text" value="{{ old('name_fr', $unit->name_fr) }}"></div>
        <div class="field"><label for="name_ar">{{ __('Name (Arabic)') }}</label><input id="name_ar" name="name_ar" type="text" dir="rtl" value="{{ old('name_ar', $unit->name_ar) }}"></div>
    </div>
    <div class="row">
        <div class="field"><label for="head_user_id">{{ __('Head of unit') }}</label>
            <select id="head_user_id" name="head_user_id"><option value="">—</option>
                @foreach ($users as $u)<option value="{{ $u->id }}" @selected(old('head_user_id', $unit->head_user_id) == $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
        <div class="field"><label for="dissolved_on">{{ __('Dissolved on') }}</label><input id="dissolved_on" name="dissolved_on" type="date" value="{{ old('dissolved_on', $unit->dissolved_on?->format('Y-m-d')) }}"><div class="hint">{{ __('Leave empty for an active unit. A dissolved unit is kept as producer of its records.') }}</div></div>
    </div>
    <div class="field"><label for="description">{{ __('Mission / description') }}</label><textarea id="description" name="description">{{ old('description', $unit->description) }}</textarea></div>
    <div><button class="btn btn-primary">{{ __('Save') }}</button> <a class="btn" href="{{ route('org-units.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
