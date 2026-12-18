<?php

namespace Tests\Feature;

use App\Models\ClassificationNode;
use App\Models\Document;
use App\Models\Folder;
use App\Models\RetentionRule;
use App\Services\DocumentCapture;
use Illuminate\Http\UploadedFile;

/**
 * v0.5: name from the nominative list, conversion to PDF, transfer to
 * intermediate (semi-active) storage.
 */
class NominalConversionTransferTest extends EdrmsTestCase
{
    public function test_a_document_takes_its_name_from_the_nominative_list_of_its_folder(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $folder = $this->makeFolder($this->hr);
        $other = ClassificationNode::query()->create(['code' => 'FIN.01', 'depth' => 2, 'title_en' => 'Invoices', 'confidentiality' => 1]);

        $this->actingAs($agent)->get(route('documents.create'))->assertOk()->assertSee('HR.01 · Recruitment', false);

        $this->actingAs($agent)->post(route('documents.store'), [
            'title' => 'Recruitment', 'folder_id' => $folder->id, 'classification_node_id' => $other->id,
            'confidentiality' => 1, 'file' => $this->pdf(),
        ])->assertSessionHasErrors('classification_node_id');

        $this->actingAs($agent)->post(route('documents.store'), [
            'title' => 'Recruitment', 'folder_id' => $folder->id, 'classification_node_id' => $this->activity->id,
            'confidentiality' => 1, 'file' => $this->pdf(),
        ])->assertRedirect();
        $document = Document::query()->latest('id')->firstOrFail();
        $this->assertSame($this->activity->id, $document->classification_node_id);

        RetentionRule::query()->create(['classification_node_id' => $this->activity->id, 'active_years' => 2, 'semi_active_years' => 3, 'final_disposition' => 'destroy']);
        $this->assertSame(2, $document->fresh()->effectiveRule()->active_years);
        $this->actingAs($agent)->get(route('documents.show', $document))->assertOk()->assertSee('HR.01');
    }

    public function test_an_image_is_converted_to_a_pdf_version_and_the_original_is_kept(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $folder = $this->makeFolder($this->hr);
        $img = imagecreatetruecolor(120, 80);
        ob_start();
        imagepng($img);
        $png = ob_get_clean();

        $this->actingAs($agent)->post(route('documents.store'), [
            'title' => 'Scan', 'folder_id' => $folder->id, 'confidentiality' => 1,
            'file' => UploadedFile::fake()->createWithContent('scan.png', $png),
        ])->assertRedirect();
        $document = Document::query()->latest('id')->firstOrFail();

        $this->actingAs($agent)->post(route('documents.convert', $document))->assertSessionHas('status');
        $document->refresh();
        $this->assertSame(2, $document->versions()->count());
        $pdf = $document->currentVersion;
        $this->assertSame('pdf', $pdf->extension);
        $this->assertStringStartsWith('%PDF-1.4', DocumentCapture::disk()->get($pdf->stored_path));
        $this->assertSame(hash('sha256', DocumentCapture::disk()->get($pdf->stored_path)), $pdf->sha256);
        $this->assertDatabaseHas('audit_events', ['action' => 'document.converted', 'object_id' => $document->id]);

        // A Latin text converts; an Arabic text is refused with an explanation.
        $this->actingAs($agent)->post(route('documents.versions.store', $document), ['file' => UploadedFile::fake()->createWithContent('notes.txt', "Line one\nLine two")]);
        $this->actingAs($agent)->post(route('documents.convert', $document))->assertSessionHas('status');
        $this->actingAs($agent)->post(route('documents.versions.store', $document), ['file' => UploadedFile::fake()->createWithContent('ar.txt', 'مستند عربي')]);
        $this->actingAs($agent)->post(route('documents.convert', $document))->assertSessionHas('error');

        // A declared record is not converted (it is fixed).
        $this->actingAs($agent)->post(route('documents.versions.store', $document), ['file' => $this->pdf()]);
        $document->forceFill(['status' => Document::RECORD, 'declared_at' => now()])->save();
        $this->actingAs($agent)->post(route('documents.convert', $document))->assertForbidden();
    }

    public function test_a_closed_folder_is_transferred_to_intermediate_storage_with_a_slip(): void
    {
        RetentionRule::query()->create(['classification_node_id' => $this->activity->id, 'active_years' => 2, 'semi_active_years' => 3, 'final_disposition' => 'destroy']);
        $manager = $this->makeUser('records_manager', $this->hr, 3);
        $agent = $this->makeUser('agent', $this->hr);
        $folder = $this->makeFolder($this->hr);
        $folder->forceFill(['closed_on' => now()->subYears(3)->toDateString()])->save();
        app(\App\Services\Retention\RetentionCalculator::class)->refresh($folder);
        $this->assertSame('semi_active', $folder->fresh()->stage());
        $this->assertTrue(Folder::query()->dueForSemiActive()->whereKey($folder->id)->exists());

        $this->actingAs($agent)->post(route('folders.semi-active'), ['folders' => [$folder->id], 'semi_active_location' => 'Room 2'])->assertForbidden();
        $this->actingAs($manager)->post(route('folders.semi-active'), ['folders' => [$folder->id], 'semi_active_location' => 'Room 2'])
            ->assertRedirect(route('folders.semi-active.slip', 'INT-'.now()->format('Y').'-001'));
        $folder->refresh();
        $this->assertSame('Room 2', $folder->semi_active_location);
        $this->assertFalse(Folder::query()->dueForSemiActive()->whereKey($folder->id)->exists());
        $this->actingAs($manager)->get(route('folders.semi-active.slip', $folder->semi_active_reference))->assertOk()->assertSee($folder->reference);
        $this->assertDatabaseHas('audit_events', ['action' => 'folder.transferred_semi_active', 'object_id' => $folder->id]);

        // An open folder cannot be transferred.
        $open = $this->makeFolder($this->hr);
        $this->actingAs($manager)->post(route('folders.semi-active'), ['folders' => [$open->id], 'semi_active_location' => 'Room 2'])->assertSessionHas('error');
    }
}
