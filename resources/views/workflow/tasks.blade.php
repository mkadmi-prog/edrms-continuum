@extends('layouts.app')
@section('title', __('My tasks'))
@section('content')
<div class="page-head">
    <div class="titles">
        <h1>{{ __('My tasks') }} <x-norm key="workflow" /></h1>
        <p class="muted">{{ __('Documents waiting for your review, approval or signature, and mail assigned to you or to your unit.') }}</p>
    </div>
    <div class="actions">@can('workflow.manage')<a class="btn" href="{{ route('workflow.templates') }}">{{ __('Approval circuits') }}</a>@endcan</div>
</div>

<div class="card card-accent">
    <h2>{{ __('To approve') }} ({{ $tasks->count() }})</h2>
    @forelse ($tasks as $t)
        @php($i = $t->instance)
        <div class="task">
            <div class="task-head">
                <span class="badge action-{{ $t->action }}">{{ \App\Models\WorkflowTask::actionLabel($t->action) }}</span>
                <a href="{{ route('documents.show', $i->document) }}"><strong>{{ $i->document->title }}</strong></a>
                <span class="mono muted">{{ $i->document->identifier }} · {{ $i->document->folder?->reference }}</span>
            </div>
            <div class="muted" style="font-size:.85rem">{{ $i->template->localized('name') }} · {{ __('step :n of :t', ['n' => $t->step + 1, 't' => count($i->template->steps)]) }} — {{ $i->template->stepName($t->step) }} · {{ __('submitted by :name', ['name' => $i->starter?->name]) }} · {{ __('due :d', ['d' => $t->due_on?->format('Y-m-d')]) }}</div>
            <form method="post" action="{{ route('workflow.decide', $t) }}" class="task-form">@csrf
                <input name="comment" placeholder="{{ __('Comment (required to return)') }}">
                <button class="btn btn-primary" name="decision" value="approved">{{ $t->action === 'sign' ? __('Sign') : __('Approve') }}</button>
                <button class="btn" name="decision" value="rejected">{{ __('Return') }}</button>
            </form>
        </div>
    @empty
        <p class="muted">{{ __('Nothing to approve.') }}</p>
    @endforelse
</div>

<div class="grid grid-2">
    <div class="card card-accent copper">
        <h2>{{ __('Mail to handle') }} ({{ $mail->count() }})</h2>
        <ul class="events">
            @forelse ($mail as $m)
                <li><a class="mono" href="{{ route('mail.show', $m) }}">{{ $m->number }}</a> <span dir="auto">{{ $m->subject }}</span> <x-mail-status :mail="$m" /><div class="when">{{ $m->correspondent }} · {{ __('Reply due') }} {{ $m->due_on?->format('Y-m-d') }}</div></li>
            @empty
                <li class="muted">{{ __('No mail waiting for you.') }}</li>
            @endforelse
        </ul>
        @if ($toDispatch->isNotEmpty())
            <h3>{{ __('Outgoing mail to dispatch') }}</h3>
            <ul class="events">@foreach ($toDispatch as $m)<li><a href="{{ route('mail.show', $m) }}" dir="auto">{{ $m->subject }}</a><div class="when">{{ $m->orgUnit?->code }} · {{ $m->correspondent }}</div></li>@endforeach</ul>
        @endif
    </div>
    <div class="card card-accent green">
        <h2>{{ __('My submissions') }}</h2>
        <ul class="events">
            @forelse ($mine as $i)
                <li><a href="{{ route('documents.show', $i->document) }}">{{ $i->document->title }}</a> <x-workflow-status :instance="$i" />
                    <div class="when">{{ $i->template->localized('name') }} · {{ $i->created_at->format('Y-m-d') }}@if ($i->comment) · « {{ $i->comment }} »@endif</div></li>
            @empty
                <li class="muted">{{ __('You have not submitted any document.') }}</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
