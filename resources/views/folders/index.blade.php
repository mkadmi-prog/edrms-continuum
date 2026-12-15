@extends('layouts.app')
@section('title', __('Folders'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Folders') }} <x-norm key="folders" /></h1>
        <p class="muted">{{ __('Each folder groups the documents of one matter, under one heading of the classification scheme.') }}</p>
    </div>
    <div class="actions">@can('folders.create')<a class="btn btn-primary" href="{{ route('folders.create') }}">{{ __('Open a folder') }}</a>@endcan</div>
</div>
<form class="filters" method="get">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Reference or title') }}">
    <select name="state"><option value="">{{ __('Open and closed') }}</option><option value="open" @selected(request('state') === 'open')>{{ __('Open') }}</option><option value="closed" @selected(request('state') === 'closed')>{{ __('Closed') }}</option><option value="due" @selected(request('state') === 'due')>{{ __('Due for disposition') }}</option><option value="disposed" @selected(request('state') === 'disposed')>{{ __('Destroyed or transferred') }}</option></select>
    <button class="btn">{{ __('Filter') }}</button>
</form>
<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Heading') }}</th><th>{{ __('Unit') }}</th><th>{{ __('Confidentiality') }}</th><th class="num">{{ __('Documents') }}</th><th>{{ __('Status') }}</th><th>{{ __('Lifecycle') }}</th></tr></thead>
        <tbody>
        @forelse ($folders as $f)
            <tr class="{{ $f->isClosed() ? 'closed-row' : '' }}">
                <td class="mono">{{ $f->reference }}</td>
                <td><a href="{{ route('folders.show', $f) }}">{{ $f->title }}</a></td>
                <td><span class="mono">{{ $f->classification->code }}</span> <span dir="auto">{{ $f->classification->title() }}</span></td>
                <td class="mono">{{ $f->orgUnit->code }}</td>
                <td><x-conf :level="$f->confidentiality" /></td>
                <td class="num">{{ $f->documents_count }}</td>
                <td>@if ($f->isClosed())<span class="badge badge-closed">{{ __('Closed') }}</span>@else<span class="badge badge-open">{{ __('Open') }}</span>@endif</td>
                <td><x-stage :folder="$f" /></td>
            </tr>
        @empty
            <tr><td colspan="8" class="muted">{{ __('No folder visible to you.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $folders->links() }}
</div>
@endsection
