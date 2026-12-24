@extends('layouts.app')
@section('title', $document->identifier)
@section('content')
@php($current = $document->versions->first())
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('documents.index') }}">{{ __('Documents and records') }}</a> › <a href="{{ route('folders.show', $document->folder) }}">{{ $document->folder->reference }}</a></div>
        <h1>{{ $document->title }}</h1>
        <span class="mono">{{ $document->identifier }}</span> <x-status :document="$document" /> <x-conf :level="$document->confidentiality" />
    </div>
    <div class="actions">
        @if ($current)<a class="btn" href="{{ route('documents.download', [$document, $current]) }}">{{ __('Download') }}</a>@endif
        @if (auth()->user()->can('assistant.use') && $document->isDraft())<a class="btn" href="{{ route('assistant.index', ['document' => $document->id]) }}">{{ __('Suggest a classification') }}</a>@endif
        @can('update', $document)<a class="btn" href="{{ route('documents.edit', $document) }}">{{ __('Edit') }}</a>@endcan
        @can('declare', $document)
            <form method="post" action="{{ route('documents.declare', $document) }}" class="inline" onsubmit="return confirm('{{ __('Declare as record? The content and metadata will be fixed and can no longer be changed or deleted.') }}')">@csrf<button class="btn btn-record">{{ __('Declare as record') }}</button></form>
        @endcan
    </div>
</div>

@if ($document->isRecord())
    <div class="lock-note">
        <strong>{{ __('Declared record') }}</strong> — {{ __('declared on :date by :name.', ['date' => $document->declared_at->format('Y-m-d H:i'), 'name' => $document->declarer?->name ?? '—']) }}
        {{ __('Content and metadata are fixed. The record can only leave the system through an approved disposition.') }}
        <x-norm key="declare" />
    </div>
@endif

<div class="grid grid-side">
    <div>
        @if ($current && ! $current->destroyed_at)
            @include('partials.preview', ['url' => route('documents.view', [$document, $current]), 'name' => $current->original_name, 'download' => route('documents.download', [$document, $current])])
        @endif
        <div class="card">
            <h2>{{ __('Description') }} <x-norm key="metadata" /></h2>
            <dl class="meta">
                <dt>{{ __('Identifier') }}</dt><dd class="mono">{{ $document->identifier }}</dd>
                <dt>{{ __('Document type') }}</dt><dd>{{ $document->type?->localized() ?? '—' }}</dd>
                <dt>{{ __('Document date') }}</dt><dd>{{ $document->document_date?->format('Y-m-d') ?? '—' }}</dd>
                <dt>{{ __('Author') }}</dt><dd>{{ $document->author ?: '—' }}</dd>
                <dt>{{ __('Language') }}</dt><dd>{{ $document->language ?: '—' }}</dd>
                <dt>{{ __('Keywords') }}</dt><dd>{{ $document->keywords ?: '—' }}</dd>
                <dt>{{ __('Summary') }}</dt><dd>{{ $document->description ?: '—' }}</dd>
                @foreach ($document->type?->fieldDefinitions() ?? [] as $f)
                    <dt>{{ $f['label'] }}@if ($f['required'])<span style="color:var(--danger)">*</span>@endif</dt><dd>{{ $document->metadata[$f['key']] ?? '—' }}</dd>
                @endforeach
            </dl>
        </div>

        <div class="card">
            <h2>{{ __('Context') }}</h2>
            <dl class="meta">
                <dt>{{ __('Folder') }}</dt><dd><a href="{{ route('folders.show', $document->folder) }}">{{ $document->folder->label() }}</a></dd>
                <dt>{{ __('Classification') }}</dt><dd><a href="{{ route('classification.show', $document->folder->classification) }}">{{ $document->folder->classification->label() }}</a></dd>
                <dt>{{ __('Name in the nominative list') }}</dt><dd>@if ($document->nominal)<a class="mono" href="{{ route('classification.show', $document->nominal) }}">{{ $document->nominal->code }}</a> {{ $document->nominal->title() }}@else<span class="muted">—</span>@endif</dd>
                @php($docRule = $document->effectiveRule())
                <dt>{{ __('Retention rule') }}</dt><dd>@if ($docRule)<span class="mono">{{ $docRule->rule_number ?? $docRule->heading->code }}</span> — {{ $docRule->summary() }}<div class="muted" style="font-size:.78rem">{{ __('Applied to the whole folder, counted from its closure.') }}</div>@else<span class="muted">—</span>@endif</dd>
                <dt>{{ __('Stage') }}</dt><dd><x-stage :folder="$document->folder" /></dd>
                <dt>{{ __('Producing unit') }}</dt><dd>{{ $document->orgUnit->label() }}</dd>
                <dt>{{ __('Captured by') }}</dt><dd>{{ $document->creator?->name ?? '—' }}, {{ $document->created_at->format('Y-m-d H:i') }}</dd>
            </dl>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('Versions and fixity') }} <x-norm key="fixity" /></h2>
                <form method="post" action="{{ route('documents.fixity', $document) }}">@csrf<button class="btn btn-sm">{{ __('Check integrity') }}</button></form></div>
            <div class="table-wrap"><table>
                <thead><tr><th>{{ __('Version') }}</th><th>{{ __('File') }}</th><th>{{ __('Size') }}</th><th>{{ __('SHA-256') }}</th><th>{{ __('Last check') }}</th></tr></thead>
                <tbody>
                @foreach ($document->versions as $v)
                    <tr>
                        <td>v{{ $v->version }}<div class="muted" style="font-size:.78rem">{{ $v->created_at->format('Y-m-d H:i') }}</div></td>
                        <td><a href="{{ route('documents.download', [$document, $v]) }}">{{ $v->original_name }}</a>
                            @unless ($v->preservation_format)<div><span class="badge conf-2">{{ __('format to convert') }}</span></div>@endunless
                            @if ($v->comment)<div class="muted" style="font-size:.78rem">{{ $v->comment }}</div>@endif</td>
                        <td style="white-space:nowrap">{{ $v->humanSize() }}</td>
                        <td><span class="hash" title="{{ $v->sha256 }}">{{ substr($v->sha256, 0, 16) }}…</span></td>
                        <td>@if ($v->fixity_checked_at)@if ($v->fixity_ok)<span class="badge badge-open">{{ __('OK') }}</span>@else<span class="badge conf-3">{{ __('ALTERED') }}</span>@endif <div class="muted" style="font-size:.75rem">{{ $v->fixity_checked_at->format('Y-m-d H:i') }}</div>@else<span class="muted">—</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @can('update', $document)
                @if ($document->currentVersion && \App\Services\Preservation\FormatConverter::supports($document->currentVersion->extension))
                    <form method="post" action="{{ route('documents.convert', $document) }}" class="row" style="margin-top:1rem;align-items:center">@csrf
                        <button class="btn">{{ __('Convert to PDF') }}</button>
                        <span class="muted" style="font-size:.82rem">{{ __('Creates a PDF version for preservation; the original version is kept.') }} <x-norm key="formats" /></span>
                    </form>
                @endif
                <form method="post" action="{{ route('documents.versions.store', $document) }}" enctype="multipart/form-data" class="row" style="margin-top:1rem;align-items:end">
                    @csrf
                    <div class="field"><label for="vfile">{{ __('New version') }}</label><input id="vfile" type="file" name="file" required></div>
                    <div class="field"><label for="comment">{{ __('Comment') }}</label><input id="comment" type="text" name="comment" maxlength="255"></div>
                    <div><button class="btn">{{ __('Add version') }}</button></div>
                </form>
            @endcan
        </div>
    </div>

    <div>
        @if (! $document->isRecord())
            <div class="card">
                <h3>{{ __('From draft to record') }} <x-norm key="declare" /></h3>
                <p style="font-size:.88rem">{{ __('While it is a draft, the document can be edited, receive new versions or be deleted. Once declared, it becomes evidence of the activity and is fixed.') }}</p>
                @cannot('declare', $document)
                    <p class="muted" style="font-size:.82rem">{{ __('You cannot declare this document (role, closed folder or no file).') }}</p>
                @endcannot
                @can('delete', $document)
                    <form method="post" action="{{ route('documents.destroy', $document) }}" onsubmit="return confirm('{{ __('Delete this draft and its files?') }}')">@csrf @method('delete')<button class="btn btn-danger btn-sm">{{ __('Delete the draft') }}</button></form>
                @endcan
            </div>
        @endif
        @if ($document->isDraft() || $document->workflows()->exists())
            @include('workflow._document-panel')
        @endif
        <div class="card">
            <h3>{{ __('History of this document') }} <x-norm key="audit" /></h3>
            <ul class="events">
                @foreach ($events as $e)
                    <li><span class="mono">{{ $e->action }}</span> — {{ $e->user_name ?? __('system') }}<div class="when">{{ $e->occurred_at->format('Y-m-d H:i:s') }}</div></li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
