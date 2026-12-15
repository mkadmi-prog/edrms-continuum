@extends('layouts.app')
@section('title', __('Levels and import'))
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('classification.index') }}">{{ __('Classification scheme') }}</a></div>
        <h1>{{ __('Levels and import') }} <x-norm key="classification" /></h1>
        <p class="muted">{{ __('The scheme can be as deep as needed. Name the levels, choose where folders are opened, and load the national common scheme.') }}</p>
    </div>
</div>
<div class="grid grid-2">
    <div>
        <form method="post" action="{{ route('classification.levels.update') }}" class="card stack">
            @csrf @method('put')
            <h2>{{ __('Names of the levels') }}</h2>
            <div class="table-wrap"><table>
                <thead><tr><th>#</th><th>{{ __('English') }}</th><th>{{ __('French') }}</th><th>{{ __('Arabic') }}</th><th>{{ __('Folders') }}</th></tr></thead>
                <tbody>
                @foreach ($levels as $l)
                    <tr><td class="mono">{{ $l->depth }}</td>
                        <td><input name="levels[{{ $l->depth }}][name_en]" value="{{ $l->name_en }}" required></td>
                        <td><input name="levels[{{ $l->depth }}][name_fr]" value="{{ $l->name_fr }}"></td>
                        <td><input name="levels[{{ $l->depth }}][name_ar]" value="{{ $l->name_ar }}" dir="rtl"></td>
                        <td><input type="checkbox" name="levels[{{ $l->depth }}][accepts_folders]" value="1" @checked($l->accepts_folders)></td></tr>
                @endforeach
                <tr><td class="mono">+</td><td><input name="new[name_en]" placeholder="{{ __('New level') }}"></td><td><input name="new[name_fr]"></td><td><input name="new[name_ar]" dir="rtl"></td><td></td></tr>
                </tbody>
            </table></div>
            <p class="hint">{{ __('Deepest heading currently in the scheme: level :n. Levels without a name are called "Level n" and accept folders.', ['n' => $deepest]) }}</p>
            <div class="field"><label class="req" for="pattern">{{ __('Folder reference') }}</label><input id="pattern" name="pattern" value="{{ $pattern }}" required>
                <div class="hint">{{ __('{code} heading code, {serial} or {serial:3} number in the year, {year}. NRAA: {code}/{serial}/{year}, e.g. 2141/15/2026.') }}</div></div>
            <div><button class="btn btn-primary">{{ __('Save') }}</button></div>
        </form>
        <form method="post" action="{{ route('classification.levels.update') }}" class="card stack">
            @csrf @method('put')
            <h3>{{ __('Apply a profile') }}</h3>
            <div class="field"><select name="profile">@foreach ($profiles as $key => $p)<option value="{{ $key }}" @selected($profile === $key)>{{ $p['label'] }}</option>@endforeach</select></div>
            <div><button class="btn" onclick="return confirm('{{ __('Replace the names of the levels and the folder reference format?') }}')">{{ __('Apply') }}</button></div>
        </form>
    </div>
    <div>
        <div class="card stack">
            <h2>{{ __('National common scheme (Oman)') }}</h2>
            <p class="muted" style="font-size:.88rem">{{ __('Common records classification scheme and retention schedule of the National Records and Archives Authority (2012): about 1,550 headings in four functions (1000 General organisation, 2000 Human resources, 3000 Financial resources, 4000 Material resources) and 1,231 retention rules. Extracted from the published PDF: some titles may contain reading errors, to be corrected as you use them.') }}</p>
            <form method="post" action="{{ route('classification.import-nraa') }}" onsubmit="return confirm('{{ __('Load (or update) the common scheme and its retention schedule?') }}')">@csrf
                <label class="check"><input type="checkbox" name="with_retention" value="1" checked> {{ __('With the retention schedule') }}</label>
                <button class="btn btn-primary">{{ __('Load the NRAA common scheme') }}</button>
            </form>
        </div>
        <div class="card stack">
            <h2>{{ __('Import specific headings (CSV)') }}</h2>
            <p class="muted" style="font-size:.88rem">{{ __('Same columns as the export: code, parent_code, title_ar, title_en, title_fr, description, scope_note. Common headings are never changed by an import.') }}</p>
            <form method="post" action="{{ route('classification.import') }}" enctype="multipart/form-data" class="stack">@csrf
                <input type="file" name="file" accept=".csv,text/csv" required>
                <div><button class="btn">{{ __('Import') }}</button></div>
            </form>
            @if (session('import_errors'))
                <ul class="events">@foreach (session('import_errors') as $e)<li class="muted">{{ $e }}</li>@endforeach</ul>
            @endif
        </div>
    </div>
</div>
@endsection
