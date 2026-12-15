@extends('layouts.app')
@section('title', __('Dashboard'))
@section('content')
<section class="hero">
    <svg class="hero-rings" viewBox="0 0 400 400" aria-hidden="true">
        <circle cx="200" cy="200" r="190"/><circle cx="200" cy="200" r="140"/><circle cx="200" cy="200" r="90" class="copper"/><circle cx="200" cy="200" r="40"/>
        <path d="M200 0v400M0 200h400"/>
    </svg>
    <div class="hero-text">
        <h1>{{ __('Welcome, :name', ['name' => auth()->user()->name]) }}</h1>
        <p>{{ __('From document to record to archive: one continuum.') }}</p>
        <p class="hero-ar" dir="rtl" lang="ar">{{ config('edrms.product.name_ar') }}</p>
    </div>
    <div class="hero-actions">
        @can('documents.create')<a class="btn btn-copper" href="{{ route('documents.create') }}">@include('partials.icon', ['name' => 'capture', 'size' => 18]) {{ __('Capture a document') }}</a>@endcan
        @can('folders.create')<a class="btn btn-ghost-light" href="{{ route('folders.create') }}">@include('partials.icon', ['name' => 'folder', 'size' => 18]) {{ __('Open a folder') }}</a>@endcan
    </div>
</section>

{{-- The records continuum, from capture to final disposition, with live counts. --}}
<div class="cycle">
    <a class="step s1" href="{{ route('documents.index', ['status' => 'draft']) }}">@include('partials.icon', ['name' => 'capture']) <span class="n">{{ $cycle['drafts'] }}</span><span class="l">{{ __('Captured (drafts)') }}</span></a>
    <a class="step s2" href="{{ route('documents.index', ['status' => 'record']) }}">@include('partials.icon', ['name' => 'declare']) <span class="n">{{ $cycle['records'] }}</span><span class="l">{{ __('Declared records') }}</span></a>
    <a class="step s3" href="{{ route('folders.index', ['state' => 'closed']) }}">@include('partials.icon', ['name' => 'clock']) <span class="n">{{ $cycle['closed'] }}</span><span class="l">{{ __('Closed folders, under retention') }}</span></a>
    <a class="step s4" href="{{ route('folders.index', ['state' => 'due']) }}">@include('partials.icon', ['name' => 'folder']) <span class="n">{{ $cycle['due'] }}</span><span class="l">{{ __('Due for disposition') }}</span></a>
    <a class="step s5" href="{{ route('folders.index', ['state' => 'disposed']) }}">@include('partials.icon', ['name' => 'archive']) <span class="n">{{ $cycle['disposed'] }}</span><span class="l">{{ __('Destroyed or transferred') }}</span></a>
</div>

<div class="stats">
    <div class="stat t-copper">@include('partials.icon', ['name' => 'folder', 'size' => 22])<div><div class="n">{{ $stats['folders'] }}</div><div class="l">{{ __('Open folders') }}</div></div></div>
    <div class="stat t-green">@include('partials.icon', ['name' => 'tree', 'size' => 22])<div><div class="n">{{ number_format($stats['headings']) }}</div><div class="l">{{ __('Open classification headings') }}</div></div></div>
    <div class="stat t-slate">@include('partials.icon', ['name' => 'units', 'size' => 22])<div><div class="n">{{ $stats['units'] }}</div><div class="l">{{ __('Units') }}</div></div></div>
    <div class="stat t-plum">@include('partials.icon', ['name' => 'users', 'size' => 22])<div><div class="n">{{ $stats['users'] }}</div><div class="l">{{ __('Active users') }}</div></div></div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card card-accent">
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
        <div class="card card-accent copper">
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
        <div class="card card-accent green">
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
