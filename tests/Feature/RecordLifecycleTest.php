<?php

namespace Tests\Feature;

use App\Exceptions\RecordLockedException;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use Illuminate\Support\Facades\Storage;

/**
 * Capture, declaration and protection of records (ISO 15489-1, MoReq2010 record service).
 */
class RecordLifecycleTest extends EdrmsTestCase
{
    private function capture($user, $folder, array $extra = []): Document
    {
        $this->actingAs($user)->post(route('documents.store'), array_merge([
            'title' => 'Offer letter', 'folder_id' => $folder->id, 'confidentiality' => 1,
            'document_date' => '2026-03-01', 'file' => $this->pdf(),
        ], $extra))->assertRedirect();

        return Document::query()->latest('id')->firstOrFail();
    }

    public function test_capture_assigns_identifier_fixity_and_draft_status(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $document = $this->capture($agent, $this->makeFolder($this->hr));

        $this->assertMatchesRegularExpression('/^EDC-\d{4}-000001$/', $document->identifier);
        $this->assertSame(Document::DRAFT, $document->status);
        $version = $document->currentVersion;
        $this->assertSame(hash('sha256', '%PDF-1.4 test'), $version->sha256);
        $this->assertTrue($version->preservation_format);
        $this->assertDatabaseHas('audit_events', ['action' => 'document.captured', 'object_id' => $document->id]);
    }

    public function test_a_declared_record_cannot_be_edited_versioned_or_deleted(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $document = $this->capture($agent, $this->makeFolder($this->hr));

        $this->actingAs($agent)->post(route('documents.declare', $document))->assertRedirect();
        $document->refresh();
        $this->assertTrue($document->isRecord());

        // Through the interface: refused by the policy.
        $this->actingAs($agent)->get(route('documents.edit', $document))->assertForbidden();
        $this->actingAs($agent)->delete(route('documents.destroy', $document))->assertForbidden();
        $this->actingAs($agent)->post(route('documents.versions.store', $document), ['file' => $this->pdf('v2.pdf')])->assertForbidden();

        // Even an administrator, and even code that bypasses the interface: refused by the model.
        $admin = $this->makeUser('admin', $this->hr, 3);
        $this->actingAs($admin)->get(route('documents.edit', $document))->assertForbidden();
        $this->expectException(RecordLockedException::class);
        $document->title = 'Changed';
        $document->save();
    }

    public function test_the_model_refuses_to_delete_a_record_or_its_files(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $document = $this->capture($agent, $this->makeFolder($this->hr));
        $this->actingAs($agent)->post(route('documents.declare', $document));

        try {
            $document->refresh()->delete();
            $this->fail('A record was deleted.');
        } catch (RecordLockedException) {
        }
        try {
            DocumentVersion::query()->where('document_id', $document->id)->first()->delete();
            $this->fail('The file of a record was deleted.');
        } catch (RecordLockedException) {
        }
        $this->assertDatabaseHas('documents', ['id' => $document->id, 'status' => 'record']);
    }

    public function test_declaration_requires_mandatory_metadata(): void
    {
        $type = DocumentType::query()->create([
            'code' => 'CON', 'name_en' => 'Contract', 'is_active' => true,
            'fields' => [['key' => 'counterparty', 'label' => 'Counterparty', 'type' => 'text', 'required' => true]],
        ]);
        $agent = $this->makeUser('agent', $this->hr);
        $document = $this->capture($agent, $this->makeFolder($this->hr), ['document_type_id' => $type->id]);

        $this->actingAs($agent)->post(route('documents.declare', $document))->assertSessionHas('error');
        $this->assertFalse($document->refresh()->isRecord());

        $this->actingAs($agent)->put(route('documents.update', $document), [
            'title' => 'Contract', 'document_type_id' => $type->id, 'confidentiality' => 1,
            'document_date' => '2026-03-01', 'meta' => ['counterparty' => 'AquaServ LLC'],
        ])->assertRedirect();
        $this->actingAs($agent)->post(route('documents.declare', $document))->assertSessionHas('status');
        $this->assertTrue($document->refresh()->isRecord());
    }

    public function test_a_closed_folder_accepts_no_new_document(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $folder = $this->makeFolder($this->hr);
        $folder->forceFill(['closed_on' => now()])->save();

        $this->actingAs($agent)->post(route('documents.store'), [
            'title' => 'Late', 'folder_id' => $folder->id, 'confidentiality' => 1, 'file' => $this->pdf(),
        ])->assertForbidden();
    }

    public function test_drafts_can_be_deleted_by_their_creator(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $document = $this->capture($agent, $this->makeFolder($this->hr));
        $this->actingAs($agent)->delete(route('documents.destroy', $document))->assertRedirect();
        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'document.draft_deleted']);
    }

    public function test_fixity_check_detects_an_altered_file(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $document = $this->capture($agent, $this->makeFolder($this->hr));
        Storage::disk('records')->put($document->currentVersion->stored_path, 'tampered');

        $this->actingAs($agent)->post(route('documents.fixity', $document))->assertSessionHas('error');
        $this->assertFalse($document->currentVersion->refresh()->fixity_ok);
    }

    public function test_a_pdf_can_be_previewed_inline_but_not_an_html_file(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $folder = $this->makeFolder($this->hr);
        $this->actingAs($agent)->post(route('documents.store'), [
            'folder_id' => $folder->id, 'title' => 'Scan', 'confidentiality' => 1, 'file' => $this->pdf(),
        ]);
        $document = \App\Models\Document::query()->latest('id')->firstOrFail();
        $version = $document->versions()->firstOrFail();
        $response = $this->actingAs($agent)->get(route('documents.view', [$document, $version]));
        $response->assertOk();
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $this->actingAs($agent)->post(route('documents.versions.store', $document), ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>')]);
        $html = $document->versions()->latest('version')->firstOrFail();
        $this->actingAs($agent)->get(route('documents.view', [$document, $html]))->assertStatus(415);
    }
}
