@extends('layouts.app')
@section('title', __('Open a folder'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('folders.index') }}">{{ __('Folders') }}</a></div>
        <h1>{{ __('Open a folder') }} <x-norm key="folders" /></h1>
        <p class="muted">{{ __('The reference is generated from the heading code and the year, e.g. HR.02.01/2026/001.') }}</p>
    </div>
</div>
<form method="post" action="{{ route('folders.store') }}" class="card stack">
    @csrf
    <div class="field"><label class="req" for="title">{{ __('Title') }}</label><input id="title" name="title" type="text" value="{{ old('title', $folder->title) }}" required placeholder="{{ __('e.g. Recruitment of a records officer, 2026') }}"></div>
    <div class="field"><label class="req" for="classification_node_id">{{ __('Heading of the classification scheme') }}</label>
        <select id="classification_node_id" name="classification_node_id" required>
            <option value="">—</option>
            @foreach ($headings as $row)
                @php($n = $row['node'])
                <option value="{{ $n->id }}" @selected(old('classification_node_id', $folder->classification_node_id) == $n->id) @disabled(! $n->acceptsFolders())>{{ str_repeat('— ', $row['depth']) }}{{ $n->label() }}</option>
            @endforeach
        </select>
        <div class="hint">{{ __('Functions are shown for orientation only: choose an activity or a transaction.') }} <x-norm key="classification" /></div>
    </div>
    <div class="row">
        <div class="field"><label class="req" for="org_unit_id">{{ __('Unit in charge') }}</label>
            <select id="org_unit_id" name="org_unit_id" required>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(old('org_unit_id', $folder->org_unit_id) == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select></div>
        <div class="field"><label class="req" for="confidentiality">{{ __('Confidentiality') }}</label>
            <select id="confidentiality" name="confidentiality">@foreach (config('edrms.confidentiality') as $lvl => $name)@if ($lvl <= auth()->user()->clearance)<option value="{{ $lvl }}" @selected(old('confidentiality', $folder->confidentiality) == $lvl)>{{ __($name) }}</option>@endif @endforeach</select>
            <div class="hint">{{ __('Documents in the folder can never be less protected than the folder.') }}</div></div>
        <div class="field"><label class="req" for="opened_on">{{ __('Opening date') }}</label><input id="opened_on" name="opened_on" type="date" value="{{ old('opened_on', $folder->opened_on?->format('Y-m-d')) }}" required></div>
    </div>
    <div class="field"><label for="description">{{ __('Description') }}</label><textarea id="description" name="description">{{ old('description', $folder->description) }}</textarea></div>
    <div><button class="btn btn-primary">{{ __('Open the folder') }}</button> <a class="btn" href="{{ route('folders.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
