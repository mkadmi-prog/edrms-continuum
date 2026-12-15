@extends('layouts.app')
@section('title', __('Approval circuits'))
@section('content')
<div class="page-head">
    <div class="titles"><h1>{{ __('Approval circuits') }} <x-norm key="workflow" /></h1>
        <p class="muted">{{ __('Each circuit lists the steps a draft goes through before it becomes a record or a letter sent.') }}</p></div>
    <div class="actions"><a class="btn btn-primary" href="{{ route('workflow.templates.create') }}">{{ __('New circuit') }}</a></div>
</div>
<div class="card"><div class="table-wrap"><table>
    <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Steps') }}</th><th>{{ __('At the end') }}</th><th class="num">{{ __('Uses') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($templates as $t)
        <tr class="{{ $t->is_active ? '' : 'closed-row' }}"><td class="mono">{{ $t->code }}</td><td>{{ $t->localized('name') }}</td>
            <td style="font-size:.85rem">@foreach ($t->steps as $i => $s){{ $i + 1 }}. {{ $t->stepName($i) }}@if (! $loop->last) → @endif @endforeach</td>
            <td style="font-size:.85rem">{{ $t->declare_on_completion ? __('declared as record') : '' }}{{ $t->declare_on_completion && $t->outgoing_on_completion ? ' · ' : '' }}{{ $t->outgoing_on_completion ? __('sent to the mail office') : '' }}</td>
            <td class="num">{{ $t->instances_count }}</td><td><a class="btn btn-sm" href="{{ route('workflow.templates.edit', $t) }}">{{ __('Edit') }}</a></td></tr>
    @empty
        <tr><td colspan="6" class="muted">{{ __('No circuit yet.') }}</td></tr>
    @endforelse
    </tbody>
</table></div></div>
@endsection
