<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\MailItem;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTask;
use App\Models\WorkflowTemplate;
use App\Services\AuditTrail;
use App\Services\Workflow\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** M6 Approval circuits and the "My tasks" inbox. */
class WorkflowController extends Controller
{
    public function __construct(private WorkflowService $workflows, private AuditTrail $audit) {}

    public function tasks(Request $request): View
    {
        $user = $request->user();

        return view('workflow.tasks', [
            'tasks' => WorkflowTask::query()->for($user)->with('instance.document.folder', 'instance.template', 'instance.starter')->orderBy('due_on')->get(),
            'mine' => WorkflowInstance::query()->where('started_by', $user->id)->with('document', 'template', 'tasks')
                ->where(fn ($q) => $q->where('status', 'running')->orWhere('completed_at', '>=', now()->subDays(30)))
                ->latest('id')->limit(20)->get(),
            'mail' => MailItem::query()->visibleTo($user)->where('direction', 'in')->whereIn('status', ['assigned', 'in_progress'])
                ->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhere(fn ($r) => $r->whereNull('assigned_to')->where('org_unit_id', $user->org_unit_id)))
                ->orderBy('due_on')->get(),
            'toDispatch' => $user->hasAbility('mail.register') ? MailItem::query()->where('direction', 'out')->where('status', 'pending')->with('orgUnit')->get() : collect(),
        ]);
    }

    public function start(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('update', $document);
        $data = $request->validate([
            'workflow_template_id' => ['required', 'integer', Rule::exists('workflow_templates', 'id')->where('is_active', true)],
            'mail_item_id' => ['nullable', 'integer', 'exists:mail_items,id'],
        ]);
        $template = WorkflowTemplate::query()->findOrFail($data['workflow_template_id']);
        $mail = isset($data['mail_item_id']) ? MailItem::query()->visibleTo($request->user())->find($data['mail_item_id']) : null;
        $this->workflows->start($template, $document, $request->user(), $mail);

        return back()->with('status', __('Circuit started: the document is locked until the end of the circuit.'))->with('norm', 'workflow');
    }

    public function decide(Request $request, WorkflowTask $task): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])], 'comment' => ['nullable', 'string', 'max:255']]);
        $this->workflows->decide($task, $request->user(), $data['decision'], $data['comment'] ?? null);

        return back()->with('status', $data['decision'] === 'approved' ? __('Step approved.') : __('Document returned to its author.'))->with('norm', 'workflow');
    }

    public function cancel(Request $request, WorkflowInstance $instance): RedirectResponse
    {
        $this->workflows->cancel($instance, $request->user());

        return back()->with('status', __('Circuit cancelled.'));
    }

    public function templates(): View
    {
        return view('workflow.templates', ['templates' => WorkflowTemplate::query()->withCount('instances')->orderBy('code')->get()]);
    }

    public function edit(?WorkflowTemplate $template = null): View
    {
        $template ??= new WorkflowTemplate(['is_active' => true, 'steps' => []]);

        return view('workflow.template-form', [
            'template' => $template,
            'units' => \App\Models\OrgUnit::query()->whereNull('dissolved_on')->orderBy('code')->get(),
        ]);
    }

    public function save(Request $request, ?WorkflowTemplate $template = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('workflow_templates')->ignore($template)],
            'name_en' => ['required', 'string', 'max:255'],
            'name_fr' => ['nullable', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'steps' => ['array'],
            'steps.*.name_en' => ['nullable', 'string', 'max:120'],
            'steps.*.name_fr' => ['nullable', 'string', 'max:120'],
            'steps.*.name_ar' => ['nullable', 'string', 'max:120'],
            'steps.*.assignee' => ['nullable', 'string', 'max:60'],
            'steps.*.action' => ['nullable', Rule::in(WorkflowTemplate::ACTIONS)],
            'steps.*.days' => ['nullable', 'integer', 'between:1,90'],
        ]);
        $steps = collect($data['steps'] ?? [])->filter(fn ($s) => filled($s['name_en'] ?? null))
            ->map(fn ($s) => [
                'name_en' => $s['name_en'], 'name_fr' => $s['name_fr'] ?? null, 'name_ar' => $s['name_ar'] ?? null,
                'assignee' => $s['assignee'] ?: 'unit_head', 'action' => $s['action'] ?? 'approve', 'days' => (int) ($s['days'] ?? 3),
            ])->values()->all();
        $attributes = collect($data)->except('steps')->all() + [
            'steps' => $steps,
            'declare_on_completion' => $request->boolean('declare_on_completion'),
            'outgoing_on_completion' => $request->boolean('outgoing_on_completion'),
            'is_active' => $request->boolean('is_active'),
        ];
        if ($template?->exists) {
            $template->update($attributes);
            $this->audit->record('workflow.template_updated', $template, ['steps' => count($steps)], $template->code);
        } else {
            $template = WorkflowTemplate::query()->create($attributes);
            $this->audit->record('workflow.template_created', $template, ['steps' => count($steps)], $template->code);
        }

        return redirect()->route('workflow.templates')->with('status', __('Circuit saved.'))->with('norm', 'workflow');
    }
}
