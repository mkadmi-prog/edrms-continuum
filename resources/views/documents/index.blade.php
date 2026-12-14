@extends('layouts.app')
@section('title', __('Documents and records'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Documents and records') }}</h1>
        <p class="muted">{{ __('Only the documents your unit and clearance allow you to see are listed.') }} <x-norm key="clearance" /></p>
    </div>
    <div class="actions">@can('documents.create')<a class="btn btn-primary" href="{{ route('documents.create') }}">{{ __('Capture a document') }}</a>@endcan</div>
</div>
<form class="filters" method="get">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Title, identifier, keyword, author') }}">
    <select name="status"><option value="">{{ __('Drafts and records') }}</option><option value="draft" @selected(($filters['status'] ?? '') === 'draft')>{{ __('Drafts') }}</option><option value="record" @selected(($filters['status'] ?? '') === 'record')>{{ __('Records') }}</option></select>
    <select name="document_type_id"><option value="">{{ __('All types') }}</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(($filters['document_type_id'] ?? '') == $t->id)>{{ $t->localized() }}</option>@endforeach</select>
    <select name="classification_node_id"><option value="">{{ __('All headings') }}</option>@foreach ($headings as $row)<option value="{{ $row['node']->id }}" @selected(($filters['classification_node_id'] ?? '') == $row['node']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['node']->label() }}</option>@endforeach</select>
    <select name="org_unit_id"><option value="">{{ __('All units') }}</option>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected(($filters['org_unit_id'] ?? '') == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select>
    <button class="btn">{{ __('Search') }}</button>
</form>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>{{ __('Identifier') }}</th><th>{{ __('Title') }}</th><th>{{ __('Type') }}</th><th>{{ __('Folder') }}</th><th>{{ __('Unit') }}</th><th>{{ __('Date') }}</th><th>{{ __('Confidentiality') }}</th><th>{{ __('Status') }}</th></tr></thead>
        <tbody>
        @forelse ($documents as $d)
            <tr>
                <td class="mono">{{ $d->identifier }}</td>
                <td><a href="{{ route('documents.show', $d) }}">{{ $d->title }}</a></td>
                <td>{{ $d->type?->localized() ?? '—' }}</td>
                <td class="mono"><a href="{{ route('folders.show', $d->folder) }}">{{ $d->folder->reference }}</a></td>
                <td class="mono">{{ $d->orgUnit->code }}</td>
                <td>{{ $d->document_date?->format('Y-m-d') }}</td>
                <td><x-conf :level="$d->confidentiality" /></td>
                <td><x-status :document="$d" /></td>
            </tr>
        @empty
            <tr><td colspan="8" class="muted">{{ __('No document found.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $documents->links() }}
</div>
@endsection
