@extends('layouts.app')
@section('title', $mail->number ?? $mail->subject)
@section('content')
@php($M = \App\Models\MailItem::class)
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('mail.index', ['direction' => $mail->direction]) }}">{{ __('Mail register') }}</a> › {{ $mail->isIncoming() ? __('Incoming') : __('Outgoing') }}</div>
        <h1><span class="mono">{{ $mail->number ?? __('Not yet registered') }}</span> <span dir="auto">{{ $mail->subject }}</span></h1>
        <span class="dir dir-{{ $mail->direction }}">{{ $mail->isIncoming() ? __('In') : __('Out') }}</span> <x-mail-status :mail="$mail" /> <x-conf :level="$mail->confidentiality" />
    </div>
    <div class="actions">
        @if ($mail->attachment_path)<a class="btn" href="{{ route('mail.attachment', $mail) }}">{{ __('Open the letter') }}</a>@endif
        @if ($canHandle && $mail->isIncoming() && $mail->isOpen())<a class="btn btn-primary" href="{{ route('mail.create', ['direction' => 'out', 'reply_to' => $mail->id]) }}">{{ __('Reply') }}</a>@endif
        @if ($mail->direction === 'out' && $mail->status === 'pending')@can('mail.register')
            <form method="post" action="{{ route('mail.dispatch', $mail) }}">@csrf<button class="btn btn-primary">{{ __('Register and dispatch') }}</button></form>
        @endcan @endif
    </div>
</div>

<div class="grid grid-side">
    <div>
        <div class="card">
            <dl class="meta">
                <dt>{{ $mail->isIncoming() ? __('Sender') : __('Recipient') }}</dt><dd dir="auto">{{ $mail->correspondent }} @if ($mail->correspondent_reference)<span class="muted">· {{ __('ref.') }} {{ $mail->correspondent_reference }}</span>@endif</dd>
                <dt>{{ __('Date of the letter') }}</dt><dd>{{ $mail->letter_date?->format('Y-m-d') ?? '—' }}</dd>
                @if ($mail->isIncoming())<dt>{{ __('Received on') }}</dt><dd>{{ $mail->received_on?->format('Y-m-d') }} · {{ $M::channelLabel($mail->channel) }}</dd>
                @else<dt>{{ __('Sent on') }}</dt><dd>{{ $mail->sent_on?->format('Y-m-d') ?? '—' }} · {{ $M::channelLabel($mail->channel) }}</dd>@endif
                <dt>{{ __('Registered') }}</dt><dd>{{ $mail->registered_at?->format('Y-m-d H:i') ?? '—' }} @if ($mail->registrar)— {{ $mail->registrar->name }}@endif</dd>
                @if ($mail->summary)<dt>{{ __('Summary') }}</dt><dd dir="auto">{{ $mail->summary }}</dd>@endif
                <dt>{{ __('Unit') }}</dt><dd>{{ $mail->orgUnit?->label() ?? '—' }} @if ($mail->assignee)· {{ $mail->assignee->name }}@endif</dd>
                @if ($mail->isIncoming())<dt>{{ __('Reply due') }}</dt><dd @class(['danger' => $mail->isOverdue()])>{{ $mail->due_on?->format('Y-m-d') ?? '—' }}</dd>@endif
                <dt>{{ __('Folder') }}</dt><dd>@if ($mail->folder)<a class="mono" href="{{ route('folders.show', $mail->folder) }}">{{ $mail->folder->reference }}</a> {{ $mail->folder->title }}@else<span class="muted">{{ __('Not filed yet') }}</span>@endif</dd>
                @if ($mail->document)<dt>{{ __('Document') }}</dt><dd><a class="mono" href="{{ route('documents.show', $mail->document) }}">{{ $mail->document->identifier }}</a> <x-status :document="$mail->document" /></dd>@endif
                @if ($mail->attachment_sha256)<dt>{{ __('Letter') }}</dt><dd>{{ $mail->attachment_name }} <div class="mono muted" style="font-size:.7rem;word-break:break-all">SHA-256 {{ $mail->attachment_sha256 }}</div></dd>@endif
                @if ($mail->replyTo)<dt>{{ __('Reply to') }}</dt><dd><a class="mono" href="{{ route('mail.show', $mail->replyTo) }}">{{ $mail->replyTo->number }}</a> {{ $mail->replyTo->subject }}</dd>@endif
                @foreach ($mail->replies as $r)<dt>{{ __('Reply') }}</dt><dd><a class="mono" href="{{ route('mail.show', $r) }}">{{ $r->number ?? __('to dispatch') }}</a> {{ $r->subject }}</dd>@endforeach
                @if ($mail->closing_note)<dt>{{ __('Closed') }}</dt><dd>{{ $mail->closed_at?->format('Y-m-d') }} — {{ $mail->closing_note }}</dd>@endif
            </dl>
        </div>
        @if ($mail->attachment_path)
            @include('partials.preview', ['url' => route('mail.view', $mail), 'name' => $mail->attachment_name, 'download' => route('mail.attachment', $mail)])
        @endif
        <div class="card">
            <h2>{{ __('Routing history') }}</h2>
            <ul class="events">
                @forelse ($mail->routings as $r)
                    <li><strong>{{ $M::instructionLabel($r->instruction) }}</strong> → {{ $r->toUnit?->label() }} @if ($r->toUser)· {{ $r->toUser->name }}@endif
                        @if ($r->comment)<div dir="auto">« {{ $r->comment }} »</div>@endif
                        <div class="when">{{ $r->created_at->format('Y-m-d H:i') }} — {{ $r->fromUser?->name }}</div></li>
                @empty
                    <li class="muted">{{ __('Not routed yet.') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div>
        @if ($canHandle && $mail->isOpen())
            @if ($mail->isIncoming())
                <div class="card stack">
                    <h3>{{ __('Route') }}</h3>
                    <form method="post" action="{{ route('mail.route', $mail) }}" class="stack">@csrf
                        <div class="field"><select name="org_unit_id" required>@foreach ($units as $row)<option value="{{ $row['unit']->id }}" @selected($mail->org_unit_id == $row['unit']->id)>{{ str_repeat('— ', $row['depth']) }}{{ $row['unit']->label() }}</option>@endforeach</select></div>
                        <div class="field"><select name="assigned_to"><option value="">{{ __('The whole unit') }}</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected($mail->assigned_to == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                        <div class="field"><select name="instruction">@foreach (config('edrms.mail.instructions') as $i)<option value="{{ $i }}">{{ $M::instructionLabel($i) }}</option>@endforeach</select></div>
                        <div class="field"><input name="comment" placeholder="{{ __('Comment') }}"></div>
                        <button class="btn">{{ __('Route') }}</button>
                    </form>
                    @if ($mail->assigned_to !== auth()->id())<form method="post" action="{{ route('mail.take', $mail) }}">@csrf<button class="btn btn-sm">{{ __('I take charge of it') }}</button></form>@endif
                </div>
            @endif
            <div class="card stack">
                <h3>{{ __('File in a folder') }} <x-norm key="folders" /></h3>
                <p class="hint">{{ __('The letter becomes a document of the folder of its matter (articles 8 and 9 of the executive regulation).') }}</p>
                <form method="post" action="{{ route('mail.file', $mail) }}" class="stack">@csrf
                    <select name="folder_id" required><option value="">{{ __('Choose the folder of the matter') }}</option>@foreach ($folders as $f)<option value="{{ $f->id }}" @selected($mail->folder_id === $f->id)>{{ $f->reference }} · {{ $f->title }}</option>@endforeach</select>
                    <button class="btn">{{ __('File') }}</button>
                </form>
            </div>
            <div class="card stack">
                <h3>{{ $mail->isIncoming() ? __('Close without reply') : __('Cancel this letter') }}</h3>
                <form method="post" action="{{ route('mail.close', $mail) }}" class="stack">@csrf
                    <input name="closing_note" required placeholder="{{ __('Reason, e.g. for information only') }}">
                    <button class="btn btn-sm">{{ __('Confirm') }}</button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
