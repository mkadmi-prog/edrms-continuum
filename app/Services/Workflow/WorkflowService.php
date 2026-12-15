<?php

namespace App\Services\Workflow;

use App\Models\Document;
use App\Models\MailItem;
use App\Models\OrgUnit;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTask;
use App\Models\WorkflowTemplate;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approval circuits (M6): a draft goes through review, approval and
 * signature, each step by the person or role named in the template. The
 * document cannot change while it is in the circuit, so that what is
 * approved is exactly what is declared (ISO 15489-1 §9.6 business processes;
 * MoReq2010 §6; ISO 16175-1).
 */
class WorkflowService
{
    public function __construct(private AuditTrail $audit, private DocumentCapture $capture) {}

    public function start(WorkflowTemplate $template, Document $document, User $by, ?MailItem $mail = null): WorkflowInstance
    {
        if (! $document->isDraft()) {
            throw ValidationException::withMessages(['document' => __('Only a draft can go through an approval circuit.')]);
        }
        if ($document->hasRunningWorkflow()) {
            throw ValidationException::withMessages(['document' => __('This document is already in a circuit.')]);
        }
        if (! $document->versions()->exists()) {
            throw ValidationException::withMessages(['document' => __('Add a file before starting the circuit.')]);
        }
        if (! $template->steps) {
            throw ValidationException::withMessages(['template' => __('This circuit has no step.')]);
        }

        return DB::transaction(function () use ($template, $document, $by, $mail) {
            $instance = WorkflowInstance::query()->create([
                'workflow_template_id' => $template->id, 'document_id' => $document->id,
                'mail_item_id' => $mail?->id, 'started_by' => $by->id,
            ]);
            $this->audit->record('workflow.started', $document, ['circuit' => $template->code, 'instance' => $instance->id]);
            $this->openTask($instance, 0);

            return $instance;
        });
    }

    public function decide(WorkflowTask $task, User $by, string $decision, ?string $comment): void
    {
        if (! $task->canBeActedOnBy($by)) {
            throw ValidationException::withMessages(['task' => __('This task is not yours, or it is already done.')]);
        }
        $instance = $task->instance;
        $spec = $instance->template->steps[$task->step] ?? [];
        if ($decision === 'approved' && $instance->started_by === $by->id && ($spec['assignee'] ?? '') !== 'initiator') {
            throw ValidationException::withMessages(['task' => __('Separation of duties: you cannot approve a document you submitted yourself.')]);
        }
        if ($decision === 'rejected' && blank($comment)) {
            throw ValidationException::withMessages(['comment' => __('Say why the document is returned.')]);
        }

        DB::transaction(function () use ($task, $by, $decision, $comment, $instance) {
            $task->forceFill(['status' => $decision, 'comment' => $comment, 'completed_by' => $by->id, 'completed_at' => now()])->save();
            $this->audit->record('workflow.step_'.$decision, $instance->document, ['circuit' => $instance->template->code, 'step' => $task->name, 'comment' => $comment]);

            if ($decision === 'rejected') {
                $instance->forceFill(['status' => 'rejected', 'completed_at' => now(), 'comment' => $comment])->save();
                $this->audit->record('workflow.rejected', $instance->document, ['circuit' => $instance->template->code]);

                return;
            }
            $next = $task->step + 1;
            if ($next < count($instance->template->steps)) {
                $instance->forceFill(['current_step' => $next])->save();
                $this->openTask($instance, $next);
            } else {
                $this->complete($instance, $by);
            }
        });
    }

    public function cancel(WorkflowInstance $instance, User $by): void
    {
        if (! $instance->isRunning() || ($instance->started_by !== $by->id && ! $by->hasAbility('workflow.manage'))) {
            throw ValidationException::withMessages(['workflow' => __('This circuit cannot be cancelled.')]);
        }
        $instance->tasks()->where('status', 'pending')->update(['status' => 'cancelled']);
        $instance->forceFill(['status' => 'cancelled', 'completed_at' => now()])->save();
        $this->audit->record('workflow.cancelled', $instance->document, ['circuit' => $instance->template->code]);
    }

    private function complete(WorkflowInstance $instance, User $by): void
    {
        $note = null;
        $document = $instance->document->fresh();
        $instance->forceFill(['status' => 'approved', 'completed_at' => now()])->save();
        $this->audit->record('workflow.approved', $document, ['circuit' => $instance->template->code]);

        if ($instance->template->declare_on_completion) {
            $missing = $this->capture->missingForDeclaration($document);
            if ($missing || $document->folder->isClosed()) {
                $note = __('Approved, but not declared automatically: :fields', ['fields' => implode(', ', $missing) ?: __('Closed')]);
            } else {
                $this->capture->declare($document, $by);
            }
        }
        if ($instance->template->outgoing_on_completion) {
            $mail = MailItem::query()->create([
                'direction' => MailItem::OUT, 'status' => 'pending', 'channel' => 'post',
                'correspondent' => $document->metadata['recipient'] ?? '—',
                'subject' => $document->title, 'letter_date' => $document->document_date ?? now()->toDateString(),
                'confidentiality' => $document->confidentiality, 'org_unit_id' => $document->org_unit_id,
                'document_id' => $document->id, 'folder_id' => $document->folder_id,
                'classification_node_id' => $document->folder->classification_node_id,
                'reply_to_id' => $instance->mail_item_id, 'created_by' => $instance->started_by,
            ]);
            $this->audit->record('mail.outgoing_prepared', $mail, ['from_workflow' => $instance->id, 'document' => $document->identifier], $mail->label());
        }
        if ($note) {
            $instance->forceFill(['comment' => $note])->save();
        }
    }

    private function openTask(WorkflowInstance $instance, int $step): WorkflowTask
    {
        $spec = $instance->template->steps[$step];
        [$userId, $role, $unitId] = $this->resolve((string) ($spec['assignee'] ?? 'unit_head'), $instance);
        $task = $instance->tasks()->create([
            'step' => $step, 'name' => $instance->template->stepName($step), 'action' => $spec['action'] ?? 'approve',
            'assignee_user_id' => $userId, 'assignee_role' => $role, 'assignee_unit_id' => $unitId,
            'due_on' => now()->addDays((int) ($spec['days'] ?? 3))->toDateString(),
        ]);
        $this->audit->record('workflow.task_opened', $instance->document, ['step' => $task->name, 'assignee' => $task->assigneeLabel()]);

        return $task;
    }

    /** @return array{0: ?int, 1: ?string, 2: ?int} user, role, unit */
    private function resolve(string $assignee, WorkflowInstance $instance): array
    {
        if ($assignee === 'initiator') {
            return [$instance->started_by, null, null];
        }
        if (str_starts_with($assignee, 'role:')) {
            return [null, substr($assignee, 5), null];
        }
        $unit = str_starts_with($assignee, 'unit_head:')
            ? OrgUnit::query()->where('code', substr($assignee, 10))->first()
            : $instance->document->orgUnit;

        return $unit?->head_user_id ? [$unit->head_user_id, null, null] : [null, 'unit_head', $unit?->id];
    }
}
