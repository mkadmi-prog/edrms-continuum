@extends('layouts.app')
@section('title', __('Document types'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Document types') }} <x-norm key="doctypes" /></h1>
        <p class="muted">{{ __('Each type defines the metadata to capture for that kind of document.') }}</p>
    </div>
    <div class="actions"><a class="btn btn-primary" href="{{ route('document-types.create') }}">{{ __('New type') }}</a></div>
</div>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Specific metadata') }}</th><th class="num">{{ __('Documents') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
        <tbody>
        @forelse ($types as $t)
            <tr class="{{ $t->is_active ? '' : 'closed-row' }}">
                <td class="mono">{{ $t->code }}</td>
                <td>{{ $t->localized() }}</td>
                <td style="font-size:.85rem">@foreach ($t->fieldDefinitions() as $f){{ $f['label'] }}@if ($f['required'])<span style="color:var(--danger)">*</span>@endif @if (! $loop->last)· @endif @endforeach</td>
                <td class="num">{{ $counts[$t->id] ?? 0 }}</td>
                <td>@if ($t->is_active)<span class="badge badge-open">{{ __('Active') }}</span>@else<span class="badge badge-closed">{{ __('Inactive') }}</span>@endif</td>
                <td class="num"><a class="btn btn-sm" href="{{ route('document-types.edit', $t) }}">{{ __('Edit') }}</a></td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">{{ __('No document type yet.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
