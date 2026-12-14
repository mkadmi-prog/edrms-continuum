@extends('layouts.app')
@section('title', $mine ? __('My activity') : __('Audit trail'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ $mine ? __('My activity') : __('Audit trail') }} <x-norm key="audit" /></h1>
        <p class="muted">
            @if ($mine)
                {{ __('Every action you perform is recorded. Your teacher can follow your practical work here.') }}
            @else
                {{ __(':n events recorded. No one, not even the administrator, can change or delete an event.', ['n' => $total]) }}
            @endif
        </p>
    </div>
    @unless ($mine)
        <div class="actions">
            <a class="btn" href="{{ route('audit.export', request()->query()) }}">{{ __('Export CSV') }}</a>
            @can('audit.verify')
                <form method="post" action="{{ route('audit.verify') }}" class="inline">@csrf<button class="btn btn-primary">{{ __('Verify the chain') }}</button></form>
            @endcan
        </div>
    @endunless
</div>

@unless ($mine)
<form class="filters" method="get">
    <select name="action"><option value="">{{ __('All actions') }}</option>@foreach ($actions as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ $a }}</option>@endforeach</select>
    <input type="search" name="user" value="{{ request('user') }}" placeholder="{{ __('User') }}">
    <input type="search" name="object" value="{{ request('object') }}" placeholder="{{ __('Object') }}">
    <input type="date" name="from" value="{{ request('from') }}" title="{{ __('From') }}">
    <input type="date" name="to" value="{{ request('to') }}" title="{{ __('To') }}">
    <button class="btn">{{ __('Filter') }}</button>
</form>
@endunless

<div class="card">
    <div class="table-wrap"><table>
        <thead><tr><th>#</th><th>{{ __('Date and time') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Object') }}</th><th>{{ __('Details') }}</th><th>{{ __('Hash') }}</th></tr></thead>
        <tbody>
        @forelse ($events as $e)
            <tr>
                <td class="mono">{{ $e->id }}</td>
                <td style="white-space:nowrap">{{ $e->occurred_at->format('Y-m-d H:i:s') }}</td>
                <td>{{ $e->user_name ?? '—' }}</td>
                <td class="mono">{{ $e->action }}</td>
                <td>@if ($e->object_type === 'Document' && $e->object_id && \App\Models\Document::query()->whereKey($e->object_id)->exists())<a href="{{ route('documents.show', $e->object_id) }}">{{ $e->object_label }}</a>@else{{ $e->object_label }}@endif<div class="muted" style="font-size:.75rem">{{ $e->object_type }}</div></td>
                <td style="max-width:280px">@if ($e->details)<details><summary class="muted" style="cursor:pointer;font-size:.8rem">{{ __('show') }}</summary><pre style="white-space:pre-wrap;font-size:.75rem;margin:.3rem 0 0">{{ json_encode($e->details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details>@endif</td>
                <td><span class="hash" title="{{ __('previous') }}: {{ $e->previous_hash }}&#10;{{ __('this') }}: {{ $e->hash }}">{{ substr($e->hash, 0, 12) }}…</span></td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">{{ __('No event.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $events->links() }}
</div>
@endsection
