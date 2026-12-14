@extends('layouts.app')
@section('title', __('Dashboard'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('Welcome, :name', ['name' => auth()->user()->name]) }}</h1>
        <p class="muted">{{ __('From document to record to archive: one continuum.') }}</p>
    </div>
    <div class="actions">
        @can('documents.create')<a class="btn btn-primary" href="{{ route('documents.create') }}">{{ __('Capture a document') }}</a>@endcan
        @can('folders.create')<a class="btn" href="{{ route('folders.create') }}">{{ __('Open a folder') }}</a>@endcan
    </div>
</div>

<div class="stats">
    <div class="stat"><div class="n">{{ $stats['records'] }}</div><div class="l">{{ __('Records') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['drafts'] }}</div><div class="l">{{ __('Drafts (not yet records)') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['folders'] }}</div><div class="l">{{ __('Open folders') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['headings'] }}</div><div class="l">{{ __('Open classification headings') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['units'] }}</div><div class="l">{{ __('Units') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['users'] }}</div><div class="l">{{ __('Active users') }}</div></div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card">
            <div class="card-head"><h2>{{ __('Latest documents') }}</h2><a href="{{ route('documents.index') }}">{{ __('All') }}</a></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ __('Identifier') }}</th><th>{{ __('Title') }}</th><th>{{ __('Folder') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                    @forelse ($recent as $d)
                        <tr>
                            <td class="mono">{{ $d->identifier }}</td>
                            <td><a href="{{ route('documents.show', $d) }}">{{ $d->title }}</a></td>
                            <td class="mono">{{ $d->folder?->reference }}</td>
                            <td><x-status :document="$d" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">{{ __('No document yet.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div>
        <div class="card">
            <h2>{{ __('My drafts') }}</h2>
            <p class="muted" style="font-size:.85rem">{{ __('Drafts can still be changed. Declare them as records when they are final.') }} <x-norm key="declare" /></p>
            <ul class="events">
                @forelse ($myDrafts as $d)
                    <li><a href="{{ route('documents.show', $d) }}">{{ $d->title }}</a><div class="when mono">{{ $d->identifier }}</div></li>
                @empty
                    <li class="muted">{{ __('No draft.') }}</li>
                @endforelse
            </ul>
        </div>
        <div class="card">
            <div class="card-head"><h3>{{ __('My latest actions') }}</h3><a href="{{ route('audit.mine') }}">{{ __('All') }}</a></div>
            <ul class="events">
                @forelse ($myEvents as $e)
                    <li><span class="mono">{{ $e->action }}</span> {{ $e->object_label }}<div class="when">{{ $e->occurred_at->format('Y-m-d H:i') }}</div></li>
                @empty
                    <li class="muted">{{ __('Nothing yet.') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
