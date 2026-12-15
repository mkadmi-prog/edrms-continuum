@extends('layouts.app')
@section('title', $node->exists ? __('Edit heading') : __('New heading'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('classification.index') }}">{{ __('Classification scheme') }}</a>@if ($parent) › <a href="{{ route('classification.show', $parent) }}">{{ $parent->label() }}</a>@endif</div>
        <h1>{{ $node->exists ? __('Edit :code', ['code' => $node->code]) : __('New heading') }} · {{ $node->levelName() }} <x-norm key="classification" /></h1>
        @if (! $node->exists && ! $parent && \App\Models\Setting::get('classification_profile') === 'nraa')
            <p class="muted">{{ __('Functions 1000 to 4000 are the common functions of the national scheme. A function specific to your organisation starts at 5000 (e.g. 5000 Student records, for a university).') }}</p>
        @endif
        @if ($node->exists && $node->isCommon())
            <div class="alert">{{ __('Common heading of the national scheme: its code is protected. You may correct its title and add translations; every change is in the audit trail.') }}</div>
        @endif
    </div>
</div>
<form method="post" action="{{ $node->exists ? route('classification.update', $node) : route('classification.store') }}" class="card stack">
    @csrf
    @if ($node->exists) @method('put') @endif
    <input type="hidden" name="parent_id" value="{{ $node->parent_id }}">
    <div class="row">
        <div class="field"><label class="req" for="code">{{ __('Code') }}</label><input id="code" name="code" type="text" value="{{ old('code', $node->code) }}" required maxlength="40" @readonly($node->exists && $node->isCommon())><div class="hint">{{ __('Proposed automatically: 5000, 5100, 5110, 5111, then 1/5111 for a branch. Letters, digits, dots, dashes and / are allowed.') }}</div></div>
        <div class="field"><label for="sort_order">{{ __('Display order') }}</label><input id="sort_order" name="sort_order" type="number" min="0" value="{{ old('sort_order', $node->sort_order ?? 0) }}"><div class="hint">{{ __('0 = automatic, by code.') }}</div></div>
    </div>
    <div class="row">
        <div class="field"><label for="title_ar">{{ __('Title (Arabic)') }}</label><input id="title_ar" name="title_ar" type="text" dir="rtl" value="{{ old('title_ar', $node->title_ar) }}"></div>
        <div class="field"><label for="title_en">{{ __('Title (English)') }}</label><input id="title_en" name="title_en" type="text" value="{{ old('title_en', $node->title_en) }}"></div>
        <div class="field"><label for="title_fr">{{ __('Title (French)') }}</label><input id="title_fr" name="title_fr" type="text" value="{{ old('title_fr', $node->title_fr) }}"></div>
    </div>
    <div class="hint">{{ __('At least one title, in Arabic or in English.') }}</div>
    <div class="field"><label for="description">{{ __('Description') }}</label><textarea id="description" name="description">{{ old('description', $node->description) }}</textarea></div>
    <div class="field"><label for="scope_note">{{ __('Scope note') }}</label><textarea id="scope_note" name="scope_note" placeholder="{{ __('What belongs here, and what does not.') }}">{{ old('scope_note', $node->scope_note) }}</textarea></div>
    <div class="row">
        <div class="field"><label for="org_unit_id">{{ __('Responsible unit') }}</label>
            <select id="org_unit_id" name="org_unit_id"><option value="">—</option>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(old('org_unit_id', $node->org_unit_id) == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select></div>
        <div class="field"><label class="req" for="confidentiality">{{ __('Default confidentiality') }}</label>
            <select id="confidentiality" name="confidentiality">@foreach (config('edrms.confidentiality') as $lvl => $name)<option value="{{ $lvl }}" @selected(old('confidentiality', $node->confidentiality ?? 1) == $lvl)>{{ __($name) }}</option>@endforeach</select></div>
    </div>
    <div><button class="btn btn-primary">{{ __('Save') }}</button> <a class="btn" href="{{ $node->exists ? route('classification.show', $node) : route('classification.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
