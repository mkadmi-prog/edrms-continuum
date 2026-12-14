@extends('layouts.app')
@section('title', __('Capture a document'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('documents.index') }}">{{ __('Documents and records') }}</a>@if ($folder) › <a href="{{ route('folders.show', $folder) }}">{{ $folder->reference }}</a>@endif</div>
        <h1>{{ __('Capture a document') }} <x-norm key="capture" /></h1>
        <p class="muted">{{ __('The document is captured as a draft. It becomes a record when you declare it.') }}</p>
    </div>
</div>

@if ($folders->isEmpty())
    <div class="alert alert-warn">{{ __('No open folder is available to you. Open a folder first: every document must belong to a folder.') }}</div>
@else
<form method="post" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="stack">
    @csrf
    <div class="grid grid-2">
        <div class="card stack">
            <h2>{{ __('File and context') }}</h2>
            <div class="field"><label class="req" for="file">{{ __('File') }}</label><input id="file" name="file" type="file" required>
                <div class="hint">{{ __('Maximum :mb MB. Recommended for preservation: PDF/A, open formats.', ['mb' => round(config('edrms.max_upload_kb') / 1024)]) }} <x-norm key="formats" /></div></div>
            <div class="field"><label class="req" for="folder_id">{{ __('Folder') }}</label>
                <select id="folder_id" name="folder_id" required>
                    <option value="">—</option>
                    @foreach ($folders as $f)<option value="{{ $f->id }}" @selected(old('folder_id', $folder?->id) == $f->id)>{{ $f->label() }}</option>@endforeach
                </select>
                <div class="hint">{{ __('The folder gives the document its classification and its unit.') }}</div></div>
            <div class="field"><label for="document_type_id">{{ __('Document type') }}</label>
                <select id="document_type_id" name="document_type_id"><option value="">—</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('document_type_id', $selectedType) == $t->id)>{{ $t->localized() }}</option>@endforeach</select></div>
            <div class="field"><label class="req" for="confidentiality">{{ __('Confidentiality') }}</label>
                <select id="confidentiality" name="confidentiality">@foreach (config('edrms.confidentiality') as $lvl => $name)@if ($lvl <= auth()->user()->clearance)<option value="{{ $lvl }}" @selected(old('confidentiality', 1) == $lvl)>{{ __($name) }}</option>@endif @endforeach</select>
                <div class="hint">{{ __('Raised automatically to the folder level if lower.') }} <x-norm key="clearance" /></div></div>
        </div>
        <div class="card stack">
            <h2>{{ __('Description') }} <x-norm key="metadata" /></h2>
            <div class="field"><label class="req" for="title">{{ __('Title') }}</label><input id="title" name="title" type="text" value="{{ old('title') }}" required></div>
            <div class="row">
                <div class="field"><label for="document_date">{{ __('Document date') }}</label><input id="document_date" name="document_date" type="date" value="{{ old('document_date') }}"><div class="hint">{{ __('Required before declaration.') }}</div></div>
                <div class="field"><label for="author">{{ __('Author') }}</label><input id="author" name="author" type="text" value="{{ old('author', auth()->user()->name) }}"></div>
            </div>
            <div class="row">
                <div class="field"><label for="language">{{ __('Language') }}</label><select id="language" name="language"><option value="">—</option>@foreach (['en' => 'English', 'fr' => 'Français', 'ar' => 'العربية'] as $c => $n)<option value="{{ $c }}" @selected(old('language') === $c)>{{ $n }}</option>@endforeach</select></div>
                <div class="field"><label for="keywords">{{ __('Keywords') }}</label><input id="keywords" name="keywords" type="text" value="{{ old('keywords') }}"></div>
            </div>
            <div class="field"><label for="description">{{ __('Summary') }}</label><textarea id="description" name="description">{{ old('description') }}</textarea></div>
        </div>
    </div>
    @include('documents._metadata', ['types' => $types, 'values' => []])
    <div><button class="btn btn-primary">{{ __('Capture') }}</button> <a class="btn" href="{{ url()->previous() }}">{{ __('Cancel') }}</a></div>
</form>
@endif
@endsection
