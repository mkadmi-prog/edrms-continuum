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
    <div class="card stack">
        <h2>{{ __('1. Name, classification and retention') }} <x-norm key="nominal" /></h2>
        <div class="grid grid-2">
            <div class="stack">
                <div class="field"><label for="name_search">{{ __('Name from the nominative list') }}</label>
                    <input id="name_search" type="search" list="nominal-list" autocomplete="off" placeholder="{{ __('Type a word or a code, e.g. leave, 2413') }}">
                    <input type="hidden" id="classification_node_id" name="classification_node_id" value="{{ old('classification_node_id', request()->integer('name') ?: '') }}">
                    <datalist id="nominal-list">@foreach ($catalogue as $n)<option value="{{ $n['code'] }} · {{ $n['title'] }}"></option>@endforeach</datalist>
                    <div class="hint">{{ __('The names of the classification scheme. Choosing one gives the document its code, its retention rule and its title, which you can complete.') }} @can('assistant.use')<a href="{{ route('assistant.index') }}">{{ __('Not sure? Ask the assistant.') }}</a>@endcan</div></div>
                <div class="field"><label class="req" for="folder_id">{{ __('Folder') }}</label>
                    <select id="folder_id" name="folder_id" required>
                        <option value="">—</option>
                        @foreach ($folders as $f)<option value="{{ $f->id }}" @selected(old('folder_id', $folder?->id) == $f->id)>{{ $f->label() }}</option>@endforeach
                    </select>
                    <div class="hint">{{ __('The folder gives the document its classification and its unit.') }} <span id="new-folder" hidden>— <a href="#">{{ __('No open folder for this name: open one') }}</a></span></div></div>
            </div>
            <div id="name-info" class="card" style="background:var(--soft, #f6f7f9);box-shadow:none" hidden>
                <dl class="meta">
                    <dt>{{ __('Code') }}</dt><dd class="mono" data-k="code"></dd>
                    <dt>{{ __('Name') }}</dt><dd data-k="title" dir="auto"></dd>
                    <dt>{{ __('Heading above') }}</dt><dd data-k="parent" dir="auto"></dd>
                    <dt>{{ __('Retention rule') }}</dt><dd data-k="rule"></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="grid grid-2">
        <div class="card stack">
            <h2>{{ __('2. File and access') }}</h2>
            <div class="field"><label class="req" for="file">{{ __('File') }}</label><input id="file" name="file" type="file" required>
                <div class="hint">{{ __('Maximum :mb MB. Recommended for preservation: PDF/A, open formats.', ['mb' => round(config('edrms.max_upload_kb') / 1024)]) }} <x-norm key="formats" /></div></div>
            <div class="field"><label for="document_type_id">{{ __('Document type') }}</label>
                <select id="document_type_id" name="document_type_id"><option value="">—</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('document_type_id', $selectedType) == $t->id)>{{ $t->localized() }}</option>@endforeach</select></div>
            <div class="field"><label class="req" for="confidentiality">{{ __('Confidentiality') }}</label>
                <select id="confidentiality" name="confidentiality">@foreach (config('edrms.confidentiality') as $lvl => $name)@if ($lvl <= auth()->user()->clearance)<option value="{{ $lvl }}" @selected(old('confidentiality', 1) == $lvl)>{{ __($name) }}</option>@endif @endforeach</select>
                <div class="hint">{{ __('Raised automatically to the folder level if lower.') }} <x-norm key="clearance" /></div></div>
        </div>
        <div class="card stack">
            <h2>{{ __('3. Description') }} <x-norm key="metadata" /></h2>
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
    <script>
    (function () {
        var catalogue = @json($catalogue), names = @json($names), folderUrl = @json(route('folders.create'));
        var byLabel = {}, byId = {};
        catalogue.forEach(function (n) { byLabel[n.code + ' · ' + n.title] = n; byId[n.id] = n; });
        var search = document.getElementById('name_search'), hidden = document.getElementById('classification_node_id'),
            folder = document.getElementById('folder_id'), title = document.getElementById('title'),
            info = document.getElementById('name-info'), newFolder = document.getElementById('new-folder');
        var allFolders = Array.prototype.slice.call(folder.options).slice(1).map(function (o) { return {id: o.value, label: o.textContent, selected: o.selected}; });
        var auto = '';
        function allowed(folderId, nameId) { return (names[folderId] || []).some(function (n) { return String(n.id) === String(nameId); }); }
        function showInfo(n) {
            info.hidden = !n;
            if (!n) { return; }
            ['code', 'title', 'parent', 'rule'].forEach(function (k) { info.querySelector('[data-k="' + k + '"]').textContent = n[k] || '—'; });
        }
        function filterFolders() {
            var keep = folder.value, id = hidden.value, count = 0;
            folder.innerHTML = '<option value="">—</option>';
            allFolders.forEach(function (f) {
                if (id && !allowed(f.id, id)) { return; }
                var o = document.createElement('option'); o.value = f.id; o.textContent = f.label;
                if (f.id === keep) { o.selected = true; }
                folder.appendChild(o); count++;
            });
            if (id && count === 1) { folder.selectedIndex = 1; }
            newFolder.hidden = !(id && count === 0);
            if (id) { newFolder.querySelector('a').href = folderUrl + '?heading=' + id; }
        }
        function choose(n) {
            hidden.value = n ? n.id : '';
            showInfo(n);
            if (n && (title.value === '' || title.value === auto)) { title.value = auto = n.title; }
            filterFolders();
        }
        search.addEventListener('change', function () { choose(byLabel[search.value] || null); });
        search.addEventListener('input', function () { if (byLabel[search.value]) { choose(byLabel[search.value]); } else if (search.value === '') { choose(null); } });
        folder.addEventListener('change', function () {
            var list = names[folder.value] || [];
            if (!hidden.value && list.length === 1) { search.value = list[0].code + ' · ' + list[0].title; choose(byId[list[0].id] || list[0]); }
        });
        if (hidden.value && byId[hidden.value]) { var n = byId[hidden.value]; search.value = n.code + ' · ' + n.title; choose(n); }
        else if (folder.value) { folder.dispatchEvent(new Event('change')); }
    })();
    </script>
</form>
@endif
@endsection
