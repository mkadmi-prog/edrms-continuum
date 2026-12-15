{{-- Approval circuit of a document: start one, or follow the current one. --}}
@php($instances = $document->workflows()->with('template', 'tasks.assignee', 'tasks.assigneeUnit', 'tasks.completer')->get())
@php($running = $instances->firstWhere('status', 'running'))
<div class="card">
    <h3>{{ __('Approval circuit') }} <x-norm key="workflow" /></h3>
    @if ($running)
        <p><x-workflow-status :instance="$running" /> {{ $running->template->localized('name') }}</p>
        <p class="hint">{{ __('The document is locked while it is in the circuit: what is approved is exactly what will be kept.') }}</p>
    @endif
    @foreach ($instances as $inst)
        <ol class="steps">
            @foreach ($inst->tasks as $t)
                <li class="st-{{ $t->status }}"><strong>{{ $inst->template->stepName($t->step) }}</strong> — {{ $t->assigneeLabel() }}
                    <div class="when">{{ __(ucfirst($t->status === 'pending' ? 'Waiting' : $t->status)) }}@if ($t->completed_at) · {{ $t->completed_at->format('Y-m-d H:i') }} · {{ $t->completer?->name }}@endif @if ($t->comment) · « {{ $t->comment }} »@endif</div>
                    @if ($t->canBeActedOnBy(auth()->user()))
                        <form method="post" action="{{ route('workflow.decide', $t) }}" class="task-form">@csrf
                            <input name="comment" placeholder="{{ __('Comment (required to return)') }}">
                            <button class="btn btn-primary btn-sm" name="decision" value="approved">{{ $t->action === 'sign' ? __('Sign') : __('Approve') }}</button>
                            <button class="btn btn-sm" name="decision" value="rejected">{{ __('Return') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ol>
        @if (! $inst->isRunning())<p class="when"><x-workflow-status :instance="$inst" /> {{ $inst->template->localized('name') }} · {{ $inst->completed_at?->format('Y-m-d') }}@if ($inst->comment) · {{ $inst->comment }}@endif</p>@endif
        @if ($inst->isRunning() && ($inst->started_by === auth()->id() || auth()->user()->can('workflow.manage')))
            <form method="post" action="{{ route('workflow.cancel', $inst) }}">@csrf<button class="btn btn-sm">{{ __('Cancel the circuit') }}</button></form>
        @endif
    @endforeach
    @if (! $running && $document->isDraft() && auth()->user()->can('update', $document))
        @php($templates = \App\Models\WorkflowTemplate::query()->where('is_active', true)->orderBy('code')->get())
        @if ($templates->isNotEmpty())
            <form method="post" action="{{ route('workflow.start', $document) }}" class="stack">@csrf
                <select name="workflow_template_id">@foreach ($templates as $tpl)<option value="{{ $tpl->id }}">{{ $tpl->localized('name') }}</option>@endforeach</select>
                @php($incoming = \App\Models\MailItem::query()->where('direction', 'in')->where('folder_id', $document->folder_id)->whereIn('status', ['assigned', 'in_progress', 'registered'])->get())
                @if ($incoming->isNotEmpty())
                    <select name="mail_item_id"><option value="">{{ __('Not a reply to a letter') }}</option>@foreach ($incoming as $m)<option value="{{ $m->id }}">{{ __('Reply to') }} {{ $m->number }} · {{ $m->subject }}</option>@endforeach</select>
                @endif
                <button class="btn btn-primary">{{ __('Submit for approval') }}</button>
            </form>
        @endif
    @endif
</div>
