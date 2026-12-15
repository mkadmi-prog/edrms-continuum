<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\MailItem;
use App\Models\OrgUnit;
use App\Models\WorkflowTask;
use App\Models\WorkflowTemplate;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use Illuminate\Support\Str;

class MailWorkflowTest extends EdrmsTestCase
{
    private function draft(): Document
    {
        $agent = $this->makeUser('agent', $this->hr);
        $this->actingAs($agent);
        $folder = $this->makeFolder($this->hr);
        $document = Document::query()->create([
            'uuid' => (string) Str::uuid(), 'identifier' => DocumentCapture::nextIdentifier(), 'title' => 'Letter to a candidate',
            'folder_id' => $folder->id, 'org_unit_id' => $this->hr->id, 'created_by' => $agent->id, 'confidentiality' => 1,
            'document_date' => now()->toDateString(), 'metadata' => ['recipient' => 'Ms A.'],
        ]);
        $tmp = tempnam(sys_get_temp_dir(), 't');
        file_put_contents($tmp, '%PDF-1.4 letter');
        app(DocumentCapture::class)->addVersion($document, $tmp, null, 'letter.pdf');

        return $document;
    }

    private function letterTemplate(): WorkflowTemplate
    {
        return WorkflowTemplate::query()->create([
            'code' => 'LETTER', 'name_en' => 'Outgoing letter',
            'steps' => [
                ['name_en' => 'Review', 'assignee' => 'unit_head', 'action' => 'review'],
                ['name_en' => 'Signature', 'assignee' => 'unit_head:FIN', 'action' => 'sign'],
            ],
            'declare_on_completion' => true, 'outgoing_on_completion' => true,
        ]);
    }

    public function test_incoming_mail_is_numbered_routed_and_filed(): void
    {
        $clerk = $this->makeUser('registry_clerk', $this->hr);
        $agent = $this->makeUser('agent', $this->hr);
        $folder = $this->makeFolder($this->hr);

        $this->actingAs($clerk)->post(route('mail.store'), [
            'direction' => 'in', 'channel' => 'post', 'correspondent' => 'Ministry of Labour', 'subject' => 'Approval of a post',
            'priority' => 'urgent', 'confidentiality' => 1, 'org_unit_id' => $this->hr->id, 'instruction' => 'reply',
            'file' => $this->pdf(),
        ])->assertRedirect();
        $this->actingAs($clerk)->post(route('mail.store'), [
            'direction' => 'in', 'channel' => 'email', 'correspondent' => 'NRAA', 'subject' => 'Survey', 'priority' => 'normal', 'confidentiality' => 1,
        ]);

        $first = MailItem::query()->orderBy('id')->first();
        $year = now()->format('Y');
        $this->assertSame("IN-$year-00001", $first->number);
        $this->assertSame("IN-$year-00002", MailItem::query()->orderByDesc('id')->first()->number);
        $this->assertSame('assigned', $first->status);
        $this->assertSame(now()->addDays(5)->toDateString(), $first->due_on->toDateString());
        $this->assertSame(64, strlen($first->attachment_sha256));

        $this->actingAs($agent)->post(route('mail.take', $first))->assertRedirect();
        $this->actingAs($agent)->post(route('mail.file', $first), ['folder_id' => $folder->id])->assertRedirect();
        $first->refresh();
        $this->assertSame('in_progress', $first->status);
        $this->assertSame($folder->id, $first->folder_id);
        $this->assertNotNull($first->document);
        $this->assertSame('draft', $first->document->status);
        $this->assertSame($first->attachment_sha256, $first->document->currentVersion->sha256);
    }

    public function test_mail_of_another_unit_stays_invisible(): void
    {
        $fin = $this->fin;
        $clerk = $this->makeUser('registry_clerk', $this->hr);
        $this->actingAs($clerk)->post(route('mail.store'), [
            'direction' => 'in', 'channel' => 'post', 'correspondent' => 'Bank', 'subject' => 'Statement', 'priority' => 'normal',
            'confidentiality' => 1, 'org_unit_id' => $fin->id,
        ]);
        $mail = MailItem::query()->firstOrFail();
        $this->actingAs($this->makeUser('agent', $this->hr))->get(route('mail.show', $mail))->assertForbidden();
        $this->actingAs($this->makeUser('agent', $fin))->get(route('mail.show', $mail))->assertOk();
    }

    public function test_dispatching_a_reply_answers_the_incoming_mail(): void
    {
        $clerk = $this->makeUser('registry_clerk', $this->hr);
        $agent = $this->makeUser('agent', $this->hr);
        $this->actingAs($clerk)->post(route('mail.store'), [
            'direction' => 'in', 'channel' => 'post', 'correspondent' => 'Citizen', 'subject' => 'Complaint', 'priority' => 'normal',
            'confidentiality' => 1, 'org_unit_id' => $this->hr->id, 'received_on' => now()->subDays(30)->toDateString(),
        ]);
        $incoming = MailItem::query()->firstOrFail();
        $this->assertTrue($incoming->isOverdue());
        $this->assertSame(1, MailItem::query()->overdue()->count());

        $this->actingAs($agent)->post(route('mail.store'), [
            'direction' => 'out', 'channel' => 'post', 'correspondent' => 'Citizen', 'subject' => 'Reply', 'priority' => 'normal',
            'confidentiality' => 1, 'org_unit_id' => $this->hr->id, 'reply_to_id' => $incoming->id,
        ])->assertRedirect();
        $reply = MailItem::query()->where('direction', 'out')->firstOrFail();
        $this->assertNull($reply->number);
        $this->actingAs($agent)->post(route('mail.dispatch', $reply))->assertForbidden();
        $this->actingAs($clerk)->post(route('mail.dispatch', $reply))->assertRedirect();

        $this->assertSame('OUT-'.now()->format('Y').'-00001', $reply->fresh()->number);
        $this->assertSame('answered', $incoming->fresh()->status);
    }

    public function test_a_circuit_locks_the_draft_and_ends_with_a_record_and_an_outgoing_letter(): void
    {
        $document = $this->draft();
        $agent = $document->creator ?? \App\Models\User::query()->find($document->created_by);
        $head = $this->makeUser('unit_head', $this->hr, 2);
        $this->hr->forceFill(['head_user_id' => $head->id])->save();
        // The signatory heads another unit: he must still be able to read what he signs.
        $manager = $this->makeUser('unit_head', $this->fin, 3);
        $this->fin->forceFill(['head_user_id' => $manager->id])->save();
        $template = $this->letterTemplate();

        $this->actingAs($agent)->post(route('workflow.start', $document), ['workflow_template_id' => $template->id])->assertRedirect();
        $this->assertTrue($document->fresh()->hasRunningWorkflow());
        $this->assertFalse($agent->can('update', $document->fresh()));

        $task = WorkflowTask::query()->firstOrFail();
        $this->assertSame($head->id, $task->assignee_user_id);
        $this->assertFalse($manager->can('view', $document));
        $this->assertSame(0, WorkflowTask::query()->for($manager)->count());
        $this->actingAs($manager)->post(route('workflow.decide', $task), ['decision' => 'approved'])->assertSessionHasErrors('task');

        $this->actingAs($head)->post(route('workflow.decide', $task), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $signature = WorkflowTask::query()->where('status', 'pending')->firstOrFail();
        $this->assertSame(1, WorkflowTask::query()->for($manager)->count());
        $this->assertTrue($manager->can('view', $document->fresh()));
        $this->actingAs($manager)->post(route('workflow.decide', $signature), ['decision' => 'approved'])->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertSame('record', $document->status);
        $outgoing = MailItem::query()->where('document_id', $document->id)->firstOrFail();
        $this->assertSame('pending', $outgoing->status);
        $this->assertSame('Ms A.', $outgoing->correspondent);
        $this->assertTrue(app(AuditTrail::class)->verify()['ok']);
    }

    public function test_initiator_cannot_approve_and_returning_needs_a_reason(): void
    {
        $document = $this->draft();
        $agent = \App\Models\User::query()->find($document->created_by);
        $agent->roles()->attach(\App\Models\Role::query()->where('key', 'unit_head')->value('id'));
        $this->hr->forceFill(['head_user_id' => $agent->id])->save();
        $agent = $agent->fresh();
        $template = $this->letterTemplate();

        $this->actingAs($agent)->post(route('workflow.start', $document), ['workflow_template_id' => $template->id]);
        $task = WorkflowTask::query()->firstOrFail();
        $this->actingAs($agent)->post(route('workflow.decide', $task), ['decision' => 'approved'])->assertSessionHasErrors('task');
        $this->actingAs($agent)->post(route('workflow.decide', $task), ['decision' => 'rejected'])->assertSessionHasErrors('comment');
        $this->actingAs($agent)->post(route('workflow.decide', $task), ['decision' => 'rejected', 'comment' => 'Wrong recipient'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $task->instance->fresh()->status);
        $this->assertTrue($agent->can('update', $document->fresh()));
    }
}
