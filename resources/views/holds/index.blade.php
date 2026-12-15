@extends('layouts.app')
@section('title', __('Legal holds'))
@section('content')
<div class="page-head">
    <div class="titles"><h1>{{ __('Legal holds') }} <x-norm key="holds" /></h1>
        <p class="muted">{{ __('A hold suspends the disposition of folders needed for litigation, an audit or an inquiry, whatever their retention rule says.') }}</p></div>
    <div class="actions">@can('holds.manage')<a class="btn btn-primary" href="{{ route('holds.create') }}">{{ __('Place a hold') }}</a>@endcan</div>
</div>
<div class="card"><div class="table-wrap"><table>
    <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Placed') }}</th><th class="num">{{ __('Folders') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>
    @forelse ($holds as $h)
        <tr><td class="mono"><a href="{{ route('holds.show', $h) }}">{{ $h->reference }}</a></td><td>{{ $h->title }}</td><td>{{ $h->placed_at->format('Y-m-d') }} — {{ $h->placer?->name }}</td><td class="num">{{ $h->folders_count }}</td>
            <td>@if ($h->isActive())<span class="stage stage-hold">{{ __('Active') }}</span>@else<span class="badge badge-closed">{{ __('Released') }} {{ $h->released_at->format('Y-m-d') }}</span>@endif</td></tr>
    @empty
        <tr><td colspan="5" class="muted">{{ __('No legal hold.') }}</td></tr>
    @endforelse
    </tbody>
</table></div></div>
@endsection
