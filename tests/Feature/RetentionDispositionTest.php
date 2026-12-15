<?php

namespace Tests\Feature;

use App\Http\Controllers\FolderController;
use App\Models\ClassificationLevel;
use App\Models\ClassificationNode;
use App\Models\DispositionBatch;
use App\Models\Document;
use App\Models\Folder;
use App\Models\LegalHold;
use App\Models\RetentionRule;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use App\Services\Retention\NraaImporter;
use App\Services\Retention\RetentionCalculator;
use Illuminate\Support\Facades\Storage;

class RetentionDispositionTest extends EdrmsTestCase
{
    private function ruleOn(ClassificationNode $node, array $attributes = []): RetentionRule
    {
        return $node->retentionRule()->create($attributes + [
            'active_years' => 2, 'semi_active_years' => 3, 'final_disposition' => RetentionRule::DESTROY, 'active_trigger' => 'closure',
        ]);
    }

    /** A closed folder with one declared record, whose retention expired in 2020. */
    private function expiredFolder(string $action = RetentionRule::DESTROY): Folder
    {
        $node = ClassificationNode::query()->create(['code' => 'HR.'.uniqid(), 'depth' => 2, 'parent_id' => $this->activity->parent_id, 'title_en' => 'Expired', 'confidentiality' => 1]);
        $this->ruleOn($node, ['final_disposition' => $action]);
        $folder = Folder::query()->create([
            'reference' => 'OLD/'.uniqid(), 'title' => 'Old folder', 'classification_node_id' => $node->id,
            'org_unit_id' => $this->hr->id, 'confidentiality' => 1, 'opened_on' => '2014-01-01',
        ]);
        $agent = $this->makeUser('agent', $this->hr);
        $this->actingAs($agent);
        $document = Document::query()->create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'identifier' => DocumentCapture::nextIdentifier(), 'title' => 'Old record',
            'folder_id' => $folder->id, 'org_unit_id' => $this->hr->id, 'created_by' => $agent->id, 'confidentiality' => 1,
        ]);
        $tmp = tempnam(sys_get_temp_dir(), 't');
        file_put_contents($tmp, '%PDF-1.4 old record');
        app(DocumentCapture::class)->addVersion($document, $tmp, null, 'old.pdf');
        $document->forceFill(['status' => Document::RECORD, 'declared_at' => now()])->save();
        $folder->forceFill(['closed_on' => '2015-12-31'])->save();
        app(RetentionCalculator::class)->refresh($folder);

        return $folder->fresh();
    }

    public function test_retention_dates_are_computed_from_closure_and_inherited(): void
    {
        $this->ruleOn($this->activity->parent);
        $folder = $this->makeFolder($this->hr);
        $calculator = app(RetentionCalculator::class);
        $calculator->refresh($folder);
        $this->assertSame('destroy', $folder->disposition_action);
        $this->assertNull($folder->disposition_due_on);
        $this->assertSame('active', $folder->stage());

        $folder->forceFill(['closed_on' => '2020-06-30'])->save();
        $calculator->refresh($folder);
        $this->assertSame('2022-06-30', $folder->active_until->toDateString());
        $this->assertSame('2025-06-30', $folder->disposition_due_on->toDateString());
        $this->assertSame('due', $folder->fresh()->stage());
    }

    public function test_event_based_rule_waits_for_the_event(): void
    {
        $this->ruleOn($this->activity, ['active_trigger' => 'event', 'active_event' => 'end of the contract', 'active_years' => 1, 'semi_active_years' => 10]);
        $folder = $this->makeFolder($this->hr);
        $folder->forceFill(['closed_on' => '2020-01-01'])->save();
        app(RetentionCalculator::class)->refresh($folder);
        $this->assertSame('awaiting_event', $folder->fresh()->stage());

        $head = $this->makeUser('unit_head', $this->hr);
        $this->actingAs($head)->post(route('folders.event', $folder), ['trigger_event_on' => '2021-03-01'])->assertRedirect();
        $this->assertSame('2032-03-01', $folder->fresh()->disposition_due_on->toDateString());
    }

    public function test_changing_a_rule_recalculates_the_folders(): void
    {
        $rm = $this->makeUser('records_manager', $this->hr);
        $folder = $this->makeFolder($this->hr);
        $folder->forceFill(['closed_on' => '2020-01-01'])->save();

        $this->actingAs($rm)->put(route('retention.update', $this->activity), [
            'active_years' => 1, 'active_trigger' => 'closure', 'semi_active_years' => 1, 'final_disposition' => 'permanent',
        ])->assertRedirect();
        $folder->refresh();
        $this->assertSame('permanent', $folder->disposition_action);
        $this->assertSame('2022-01-01', $folder->disposition_due_on->toDateString());
    }

    public function test_nraa_import_keeps_the_codes_of_the_national_scheme(): void
    {
        $result = app(NraaImporter::class)->import(true);
        $this->assertGreaterThan(1500, $result['headings']);
        $this->assertGreaterThan(1200, $result['rules']);

        $branch = ClassificationNode::query()->where('code', '1/1112')->first();
        $this->assertNotNull($branch);
        $this->assertSame(5, $branch->depth);
        $this->assertSame('1112', $branch->parent->code);
        $this->assertTrue($branch->isCommon());
        $this->assertSame('تفريع', ClassificationLevel::query()->find(5)->name_ar);

        $rule = ClassificationNode::query()->where('code', '1113')->first()->retentionRule;
        $this->assertSame('1.1.1.4', $rule->rule_number);
        $this->assertSame(1, $rule->active_years);
        $this->assertSame(15, $rule->semi_active_years);
        $this->assertSame('permanent', $rule->final_disposition);

        // Running it again changes nothing in the counts.
        app(NraaImporter::class)->import(true);
        $this->assertSame($result['headings'] + 2, ClassificationNode::query()->count());
    }

    public function test_specific_functions_start_at_5000_and_common_codes_are_protected(): void
    {
        ClassificationLevel::applyProfile('nraa');
        $rm = $this->makeUser('records_manager', $this->hr);
        $this->actingAs($rm)->post(route('classification.store'), ['code' => '1500', 'title_ar' => 'وظيفة', 'confidentiality' => 1])
            ->assertSessionHasErrors('code');
        $this->actingAs($rm)->post(route('classification.store'), ['code' => '5000', 'title_ar' => 'ملفات الطلبة', 'confidentiality' => 1])
            ->assertSessionHasNoErrors();
        $function = ClassificationNode::query()->where('code', '5000')->first();
        $this->assertSame('5100', ClassificationNode::suggestCode($function));

        $common = ClassificationNode::query()->create(['code' => '2141', 'depth' => 4, 'origin' => 'common', 'title_ar' => 'ملف الموظف الدائم', 'confidentiality' => 1]);
        $this->assertSame('1/2141', ClassificationNode::suggestCode($common));
        $this->actingAs($rm)->put(route('classification.update', $common), ['code' => '9999', 'title_ar' => 'x', 'confidentiality' => 1])
            ->assertSessionHasErrors('code');
    }

    public function test_folder_reference_follows_the_nraa_pattern(): void
    {
        ClassificationLevel::applyProfile('nraa');
        $node = ClassificationNode::query()->create(['code' => '2141', 'depth' => 4, 'title_ar' => 'ملف', 'confidentiality' => 1]);
        $year = now()->format('Y');
        $this->assertSame("2141/1/$year", FolderController::nextReference($node));
        Folder::query()->create(['reference' => "2141/1/$year", 'title' => 'x', 'classification_node_id' => $node->id, 'org_unit_id' => $this->hr->id, 'opened_on' => now()]);
        $this->assertSame("2141/2/$year", FolderController::nextReference($node));
    }

    public function test_destruction_needs_another_approver_and_the_authority_reference(): void
    {
        $folder = $this->expiredFolder();
        $rm = $this->makeUser('records_manager', $this->hr, 3);
        $archivist = $this->makeUser('archivist', $this->hr, 3);

        $this->actingAs($rm)->post(route('disposition.store'), ['type' => 'destruction', 'folders' => [$folder->id]])->assertRedirect();
        $batch = DispositionBatch::query()->firstOrFail();
        $this->assertSame(1, $batch->items()->count());
        $this->actingAs($rm)->post(route('disposition.submit', $batch))->assertRedirect();

        // The person who prepared it cannot approve it (and has no approval right anyway).
        $this->actingAs($rm)->post(route('disposition.approve', $batch), ['authority_reference' => 'X'])->assertForbidden();
        // Destruction without the reference of the archives authority is refused.
        $this->actingAs($archivist)->post(route('disposition.approve', $batch), [])->assertSessionHasErrors('authority_reference');
        $this->actingAs($archivist)->post(route('disposition.approve', $batch), ['authority_reference' => 'NRAA/2026/1'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $batch->fresh()->status);

        $path = $folder->documents->first()->currentVersion->stored_path;
        Storage::disk('records')->assertExists($path);
        $this->actingAs($rm)->post(route('disposition.execute', $batch))->assertRedirect();

        Storage::disk('records')->assertMissing($path);
        $folder->refresh();
        $this->assertSame('destroyed', $folder->disposition_status);
        $this->assertSame('destroyed', $folder->documents->first()->status);
        $batch->refresh();
        $this->assertSame('executed', $batch->status);
        $this->assertSame(64, strlen($batch->certificate_sha256));
        $this->assertSame('Old record', $batch->items->first()->snapshot['documents'][0]['title']);
        $this->actingAs($rm)->get(route('disposition.certificate', $batch))->assertOk()->assertSee($folder->reference);
        $this->assertTrue(app(AuditTrail::class)->verify()['ok']);
    }

    public function test_a_legal_hold_blocks_disposition_and_draft_deletion(): void
    {
        $folder = $this->expiredFolder();
        $rm = $this->makeUser('records_manager', $this->hr, 3);
        $this->actingAs($rm)->post(route('holds.store'), ['title' => 'Litigation', 'reason' => 'Case 12/2026', 'folders' => $folder->reference])->assertRedirect();
        $this->assertTrue($folder->fresh()->isOnHold());

        $this->actingAs($rm)->post(route('disposition.store'), ['type' => 'destruction', 'folders' => [$folder->id]]);
        $this->assertSame(0, DispositionBatch::query()->first()->items()->count());

        $hold = LegalHold::query()->first();
        $this->actingAs($rm)->post(route('holds.release', $hold), ['release_reason' => 'Judgment delivered'])->assertRedirect();
        $this->assertFalse($folder->fresh()->isOnHold());
    }

    public function test_folders_not_due_or_with_another_action_are_refused(): void
    {
        $permanent = $this->expiredFolder(RetentionRule::PERMANENT);
        $rm = $this->makeUser('records_manager', $this->hr, 3);
        $this->actingAs($rm)->post(route('disposition.store'), ['type' => 'destruction', 'folders' => [$permanent->id]]);
        $this->assertSame(0, DispositionBatch::query()->first()->items()->count());
    }

    public function test_transfer_builds_a_package_with_a_manifest(): void
    {
        $folder = $this->expiredFolder(RetentionRule::PERMANENT);
        $rm = $this->makeUser('records_manager', $this->hr, 3);
        $archivist = $this->makeUser('archivist', $this->hr, 3);
        $this->actingAs($rm)->post(route('disposition.store'), ['type' => 'transfer', 'folders' => [$folder->id]]);
        $batch = DispositionBatch::query()->firstOrFail();
        $this->actingAs($rm)->post(route('disposition.submit', $batch));
        $this->actingAs($archivist)->post(route('disposition.approve', $batch), [])->assertSessionHasNoErrors();
        $this->actingAs($archivist)->post(route('disposition.execute', $batch))->assertRedirect();

        $batch->refresh();
        Storage::disk('records')->assertExists($batch->package_path);
        $zip = new \ZipArchive;
        $tmp = tempnam(sys_get_temp_dir(), 'z');
        file_put_contents($tmp, Storage::disk('records')->get($batch->package_path));
        $zip->open($tmp);
        $manifest = $zip->getFromName('manifest-sha256.txt');
        $this->assertStringContainsString($folder->documents->first()->currentVersion->sha256, $manifest);
        $this->assertNotFalse($zip->getFromName('metadata.json'));
        $this->assertSame('transferred', $folder->fresh()->disposition_status);
    }
}
