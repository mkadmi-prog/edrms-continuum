@extends('layouts.app')
@section('title', $batch->reference)
@section('content')
<div class="actions no-print" style="margin-bottom:1rem"><a class="btn" href="{{ route('disposition.show', $batch) }}">← {{ $batch->reference }}</a> <button class="btn btn-primary" onclick="window.print()">{{ __('Print / save as PDF') }}</button></div>
<div class="card" style="max-width:900px">
    <p class="muted">{{ \App\Models\Setting::get('organisation_name') }}</p>
    <h1>{{ $batch->type === 'destruction' ? __('Certificate of destruction of records') : __('Transfer slip to the archives authority') }}</h1>
    <h2 dir="rtl" style="font-weight:600">{{ $batch->type === 'destruction' ? 'محضر إتلاف وثائق' : 'قائمة ترحيل وثائق إلى هيئة الوثائق والمحفوظات الوطنية' }}</h2>
    <dl class="meta">
        <dt>{{ __('Reference') }}</dt><dd class="mono">{{ $batch->reference }}</dd>
        <dt>{{ __('Justification') }}</dt><dd>{{ $batch->justification ?: '—' }}</dd>
        <dt>{{ __('Prepared by') }}</dt><dd>{{ $batch->creator?->name }} — {{ $batch->created_at->format('Y-m-d') }}</dd>
        <dt>{{ __('Approved by') }}</dt><dd>{{ $batch->approver?->name }} — {{ $batch->approved_at?->format('Y-m-d') }}</dd>
        <dt>{{ __('Authority reference') }}</dt><dd>{{ $batch->authority_reference ?: '—' }}</dd>
        <dt>{{ __('Executed by') }}</dt><dd>{{ $batch->executor?->name }} — {{ $batch->executed_at?->format('Y-m-d H:i') }}</dd>
        @if ($batch->package_sha256)<dt>{{ __('Package SHA-256') }}</dt><dd class="mono" style="font-size:.75rem;word-break:break-all">{{ $batch->package_sha256 }}</dd>@endif
    </dl>
    <div class="table-wrap"><table>
        <thead><tr><th>#</th><th>{{ __('Folder') }}</th><th>{{ __('Heading') }}</th><th>{{ __('Rule') }}</th><th>{{ __('Dates') }}</th><th class="num">{{ __('Documents') }}</th></tr></thead>
        <tbody>
        @foreach ($data['folders'] as $i => $f)
            <tr><td>{{ $i + 1 }}</td><td><span class="mono">{{ $f['reference'] }}</span><div>{{ $f['title'] }}</div></td><td dir="auto" style="font-size:.85rem">{{ $f['heading'] }}</td><td class="mono">{{ $f['rule'] ?? '—' }}</td><td style="font-size:.85rem">{{ $f['opened_on'] }} → {{ $f['closed_on'] }}</td><td class="num">{{ count($f['documents']) }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <p class="hint">{{ __('Fingerprint of this certificate (SHA-256), also recorded in the audit trail:') }} <span class="mono" style="word-break:break-all">{{ $batch->certificate_sha256 }}</span></p>
    <div class="row" style="margin-top:2.5rem">
        <div>{{ __('Records manager') }}<br><br>____________________</div>
        <div>{{ __('Archivist') }}<br><br>____________________</div>
        <div>{{ __('Archives authority') }}<br><br>____________________</div>
    </div>
</div>
@endsection
