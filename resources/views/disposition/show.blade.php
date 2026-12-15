@extends('layouts.app')
@section('title', $batch->reference)
@section('content')
@php($user = auth()->user())
<div class="page-head">
    <div class="titles"><div class="breadcrumb"><a href="{{ route('disposition.index') }}">{{ __('Disposition') }}</a></div>
        <h1><span class="mono">{{ $batch->reference }}</span> {{ $batch->typeLabel() }} <x-norm key="{{ $batch->type === 'transfer' ? 'transfer' : 'disposition' }}" /></h1>
        <span class="badge badge-batch-{{ $batch->status }}">{{ __(ucfirst($batch->status)) }}</span>
    </div>
    <div class="actions">
        @if ($batch->status === 'executed')
            <a class="btn btn-primary" href="{{ route('disposition.certificate', $batch) }}">{{ $batch->type === 'destruction' ? __('Destruction certificate') : __('Transfer slip') }}</a>
            @if ($batch->package_path)<a class="btn" href="{{ route('disposition.package', $batch) }}">{{ __('Download the package (ZIP)') }}</a>@endif
        @endif
    </div>
</div>
@if (session('refused'))<div class="card alert"><strong>{{ __('Not added:') }}</strong> @foreach (session('refused') as $ref => $why)<div><span class="mono">{{ $ref }}</span> — {{ $why }}</div>@endforeach</div>@endif
@if ($batch->rejection_reason && $batch->status === 'draft')<div class="card alert">{{ __('Returned by the approver:') }} {{ $batch->rejection_reason }}</div>@endif

<div class="grid grid-side">
    <div>
        <div class="card">
            <h2>{{ __('Folders in the list') }} ({{ $batch->items->count() }})</h2>
            <div class="table-wrap"><table>
                <thead><tr><th>{{ __('Reference') }}</th><th>{{ __('Title') }}</th><th>{{ __('Heading') }}</th><th>{{ __('Due on') }}</th><th>{{ __('Lifecycle') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($batch->items as $item)
                    @php($f = $item->folder)
                    <tr><td class="mono"><a href="{{ route('folders.show', $f) }}">{{ $f->reference }}</a></td><td>{{ $f->title }}</td><td class="mono">{{ $f->classification->code }}</td><td>{{ $f->disposition_due_on?->format('Y-m-d') }}</td><td><x-stage :folder="$f" /></td>
                        <td>@if ($batch->isEditable())@can('disposition.propose')<form method="post" action="{{ route('disposition.items.destroy', [$batch, $item]) }}">@csrf @method('delete')<button class="btn btn-sm">×</button></form>@endcan @endif</td></tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('The list is empty.') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
        @if ($batch->isEditable())@can('disposition.propose')
            <div class="card">
                <h2>{{ __('Eligible folders') }}</h2>
                <form method="post" action="{{ route('disposition.folders', $batch) }}" class="stack">@csrf
                    <div class="table-wrap"><table><tbody>
                    @forelse ($candidates as $f)
                        <tr><td><input type="checkbox" name="folders[]" value="{{ $f->id }}"></td><td class="mono">{{ $f->reference }}</td><td>{{ $f->title }}</td><td><span class="badge disp-{{ $f->disposition_action }}">{{ \App\Models\RetentionRule::dispositionAbbr($f->disposition_action) }}</span></td></tr>
                    @empty
                        <tr><td class="muted">{{ __('No other eligible folder.') }}</td></tr>
                    @endforelse
                    </tbody></table></div>
                    @if ($candidates->isNotEmpty())<div><button class="btn">{{ __('Add to the list') }}</button></div>@endif
                </form>
            </div>
        @endcan @endif
    </div>
    <div>
        <div class="card"><dl class="meta">
            <dt>{{ __('Justification') }}</dt><dd>{{ $batch->justification ?: '—' }}</dd>
            <dt>{{ __('Prepared') }}</dt><dd>{{ $batch->created_at->format('Y-m-d') }} — {{ $batch->creator?->name }}</dd>
            @if ($batch->submitted_at)<dt>{{ __('Submitted') }}</dt><dd>{{ $batch->submitted_at->format('Y-m-d') }} — {{ $batch->submitter?->name }}</dd>@endif
            @if ($batch->approved_at)<dt>{{ __('Approved') }}</dt><dd>{{ $batch->approved_at->format('Y-m-d') }} — {{ $batch->approver?->name }}<div class="muted">{{ __('Authority reference') }}: {{ $batch->authority_reference ?: '—' }}</div></dd>@endif
            @if ($batch->executed_at)<dt>{{ __('Executed') }}</dt><dd>{{ $batch->executed_at->format('Y-m-d H:i') }} — {{ $batch->executor?->name }}</dd>
                <dt>{{ __('Certificate SHA-256') }}</dt><dd class="mono" style="font-size:.72rem;word-break:break-all">{{ $batch->certificate_sha256 }}</dd>
                @if ($batch->package_sha256)<dt>{{ __('Package SHA-256') }}</dt><dd class="mono" style="font-size:.72rem;word-break:break-all">{{ $batch->package_sha256 }}</dd>@endif
            @endif
        </dl></div>

        <div class="card stack">
            <h3>{{ __('Next step') }}</h3>
            @if ($batch->status === 'draft')
                @can('disposition.propose')
                    <form method="post" action="{{ route('disposition.submit', $batch) }}">@csrf<button class="btn btn-primary" @disabled($batch->items->isEmpty())>{{ __('Submit for approval') }}</button></form>
                @endcan
            @elseif ($batch->status === 'submitted')
                @can('disposition.approve')
                    @if ($batch->created_by !== $user->id && $batch->submitted_by !== $user->id)
                        <form method="post" action="{{ route('disposition.approve', $batch) }}" class="stack">@csrf
                            <div class="field"><label @class(['req' => $batch->type === 'destruction']) for="authority_reference">{{ __('Approval of the archives authority (reference)') }}</label><input id="authority_reference" name="authority_reference" placeholder="NRAA/…/2026"></div>
                            <button class="btn btn-primary">{{ __('Approve') }}</button>
                        </form>
                        <form method="post" action="{{ route('disposition.reject', $batch) }}" class="stack">@csrf
                            <div class="field"><label class="req" for="reason">{{ __('Return with a reason') }}</label><input id="reason" name="reason" required></div>
                            <button class="btn">{{ __('Return') }}</button>
                        </form>
                    @else
                        <p class="muted">{{ __('Waiting for approval by another person (separation of duties).') }}</p>
                    @endif
                @else
                    <p class="muted">{{ __('Waiting for approval by the archivist.') }}</p>
                @endcan
            @elseif ($batch->status === 'approved')
                @can('disposition.execute')
                    <form method="post" action="{{ route('disposition.execute', $batch) }}" onsubmit="return confirm('{{ $batch->type === 'destruction' ? __('Destroy the files of these folders? This cannot be undone. The metadata and the certificate are kept.') : __('Execute the transfer and build the package?') }}')">@csrf
                        <button class="btn {{ $batch->type === 'destruction' ? 'btn-danger' : 'btn-primary' }}">{{ $batch->type === 'destruction' ? __('Execute the destruction') : __('Execute the transfer') }}</button></form>
                @endcan
            @elseif ($batch->status === 'executed')
                <p class="muted">{{ __('Executed. The list is now evidence: it can no longer change.') }}</p>
            @endif
            @if (in_array($batch->status, ['draft', 'submitted', 'approved'], true))@can('disposition.propose')
                <form method="post" action="{{ route('disposition.cancel', $batch) }}" onsubmit="return confirm('{{ __('Cancel this list?') }}')">@csrf<button class="btn btn-sm">{{ __('Cancel the list') }}</button></form>
            @endcan @endif
        </div>
    </div>
</div>
@endsection
