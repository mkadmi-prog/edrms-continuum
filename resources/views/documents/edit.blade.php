@extends('layouts.app')
@section('title', __('Edit :id', ['id' => $document->identifier]))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('documents.show', $document) }}">{{ $document->identifier }}</a></div>
        <h1>{{ __('Edit draft') }}</h1>
        <p class="muted">{{ __('Only drafts can be edited. After declaration the record is fixed.') }} <x-norm key="declare" /></p>
    </div>
</div>
<form method="post" action="{{ route('documents.update', $document) }}" class="stack">
    @csrf @method('put')
    <div class="card stack">
        @if (count($names))
        <div class="field"><label for="classification_node_id">{{ __('Name from the nominative list') }}</label>
            <select id="classification_node_id" name="classification_node_id"><option value="">—</option>@foreach ($names as $n)<option value="{{ $n['id'] }}" @selected(old('classification_node_id', $document->classification_node_id) == $n['id'])>{{ $n['code'] }} · {{ $n['title'] }}</option>@endforeach</select></div>
        @endif
        <div class="field"><label class="req" for="title">{{ __('Title') }}</label><input id="title" name="title" type="text" value="{{ old('title', $document->title) }}" required></div>
        <div class="row">
            <div class="field"><label for="document_type_id">{{ __('Document type') }}</label>
                <select id="document_type_id" name="document_type_id"><option value="">—</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('document_type_id', $document->document_type_id) == $t->id)>{{ $t->localized() }}</option>@endforeach</select></div>
            <div class="field"><label for="document_date">{{ __('Document date') }}</label><input id="document_date" name="document_date" type="date" value="{{ old('document_date', $document->document_date?->format('Y-m-d')) }}"></div>
            <div class="field"><label for="author">{{ __('Author') }}</label><input id="author" name="author" type="text" value="{{ old('author', $document->author) }}"></div>
            <div class="field"><label class="req" for="confidentiality">{{ __('Confidentiality') }}</label>
                <select id="confidentiality" name="confidentiality">@foreach (config('edrms.confidentiality') as $lvl => $name)@if ($lvl <= auth()->user()->clearance)<option value="{{ $lvl }}" @selected(old('confidentiality', $document->confidentiality) == $lvl)>{{ __($name) }}</option>@endif @endforeach</select></div>
        </div>
        <div class="row">
            <div class="field"><label for="language">{{ __('Language') }}</label><select id="language" name="language"><option value="">—</option>@foreach (['en' => 'English', 'fr' => 'Français', 'ar' => 'العربية'] as $c => $n)<option value="{{ $c }}" @selected(old('language', $document->language) === $c)>{{ $n }}</option>@endforeach</select></div>
            <div class="field"><label for="keywords">{{ __('Keywords') }}</label><input id="keywords" name="keywords" type="text" value="{{ old('keywords', $document->keywords) }}"></div>
        </div>
        <div class="field"><label for="description">{{ __('Summary') }}</label><textarea id="description" name="description">{{ old('description', $document->description) }}</textarea></div>
    </div>
    @include('documents._metadata', ['types' => $types, 'values' => $document->metadata ?? []])
    <div><button class="btn btn-primary">{{ __('Save') }}</button> <a class="btn" href="{{ route('documents.show', $document) }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
