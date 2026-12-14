@extends('layouts.app')
@section('title', $folder->reference)
@section('content')
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('folders.index') }}">{{ __('Folders') }}</a> › <a href="{{ route('classification.show', $folder->classification) }}">{{ $folder->classification->label() }}</a></div>
        <h1>{{ $folder->title }}</h1>
        <span class="mono">{{ $folder->reference }}</span>
        @if ($folder->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@else<span class="badge badge-open">{{ __('Open') }}</span>@endif
        <x-conf :level="$folder->confidentiality" />
    </div>
    <div class="actions">
        @can('addDocument', $folder)<a class="btn btn-primary" href="{{ route('documents.create', ['folder' => $folder->id]) }}">{{ __('Capture a document in this folder') }}</a>@endcan
        @can('close', $folder)
            <form method="post" action="{{ route('folders.close', $folder) }}" class="inline" onsubmit="return confirm('{{ __('Close this folder? No document can be added afterwards.') }}')">@csrf<button class="btn">{{ __('Close the folder') }}</button></form>
        @endcan
    </div>
</div>
<div class="grid grid-side">
    <div class="card">
        <h2>{{ __('Documents') }}</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>{{ __('Identifier') }}</th><th>{{ __('Title') }}</th><th>{{ __('Type') }}</th><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
            @forelse ($documents as $d)
                <tr><td class="mono">{{ $d->identifier }}</td><td><a href="{{ route('documents.show', $d) }}">{{ $d->title }}</a></td><td>{{ $d->type?->localized() ?? '—' }}</td><td>{{ $d->document_date?->format('Y-m-d') }}</td><td><x-status :document="$d" /></td></tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('This folder is empty.') }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    <div class="card">
        <dl class="meta">
            <dt>{{ __('Heading') }}</dt><dd><a href="{{ route('classification.show', $folder->classification) }}">{{ $folder->classification->label() }}</a></dd>
            <dt>{{ __('Unit') }}</dt><dd>{{ $folder->orgUnit->label() }}</dd>
            <dt>{{ __('Opened on') }}</dt><dd>{{ $folder->opened_on->format('Y-m-d') }} — {{ $folder->opener?->name }}</dd>
            <dt>{{ __('Closed on') }}</dt><dd>{{ $folder->closed_on?->format('Y-m-d') ?? '—' }}</dd>
            <dt>{{ __('Description') }}</dt><dd>{{ $folder->description ?: '—' }}</dd>
            <dt>{{ __('Retention') }}</dt><dd class="muted">{{ __('Calculated from the closing date in phase 2.') }}</dd>
        </dl>
    </div>
</div>
@endsection
