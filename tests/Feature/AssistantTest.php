<?php

namespace Tests\Feature;

use App\Models\AssistantDecision;
use App\Models\AuditEvent;
use App\Models\ClassificationNode;
use App\Models\Document;
use App\Models\Setting;
use App\Services\Assistant\LocalAssistant;
use App\Services\Assistant\TextExtractor;
use App\Services\AuditTrail;
use App\Services\Retention\NraaImporter;
use Illuminate\Http\UploadedFile;

/** v0.6: the machine suggests, the archivist decides, both are kept as evidence. */
class AssistantTest extends EdrmsTestCase
{
    private const LEAVE = ['title' => 'طلب إجازة مرضية', 'text' => 'أتقدم بطلب إجازة مرضية لمدة خمسة أيام ومرفق التقرير الطبي من المستشفى.'];

    protected function setUp(): void
    {
        parent::setUp();
        app(NraaImporter::class)->import(true);
    }

    private function ask($user, array $data = []): AssistantDecision
    {
        $this->actingAs($user)->post(route('assistant.store'), $data + self::LEAVE + ['mode' => 'assisted'])->assertRedirect()->assertSessionHasNoErrors();

        return AssistantDecision::query()->latest('id')->firstOrFail();
    }

    public function test_it_suggests_a_code_with_its_retention_rule_and_records_the_decision_as_evidence(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $row = $this->ask($agent);
        $this->assertLessThanOrEqual(3, count($row->suggestions));
        $this->assertStringEndsWith('2413', $row->suggestions[0]['code']);
        $this->assertNotNull($row->suggestions[0]['rule']['disposition']);

        foreach (['en', 'fr', 'ar'] as $locale) {
            $this->withSession(['locale' => $locale])->actingAs($agent)->get(route('assistant.show', $row))->assertOk()->assertSee($row->suggestions[0]['code']);
            $this->actingAs($agent)->get(route('assistant.index'))->assertOk();
        }
        // A reason is compulsory.
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => $row->suggestions[0]['code']])->assertSessionHasErrors('rationale');
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => $row->suggestions[0]['code'], 'rationale' => 'Medical report'])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(['accepted', 1, 'Medical report'], [$row->decision, $row->chosen_rank, $row->rationale]);
        $event = AuditEvent::query()->where('action', 'assistant.decided')->firstOrFail();
        $this->assertSame($event->hash, $row->audit_hash);
        $this->assertSame($row->input_sha256, $event->details['input_sha256']);
        $this->assertTrue(app(AuditTrail::class)->verify()['ok']);
        $this->actingAs($agent)->get(route('assistant.show', $row))->assertOk()->assertSee('Medical report');

        // Once recorded, the decision is fixed.
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => 'none', 'rationale' => 'changed my mind'])->assertStatus(409);
        $this->expectException(\LogicException::class);
        $row->update(['rationale' => 'x']);
    }

    public function test_a_correction_and_a_rejection_are_told_apart(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $row = $this->ask($agent);
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => 'other', 'other_code' => '9999 · x', 'rationale' => 'abc'])->assertSessionHasErrors('other_code');
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => 'other', 'other_code' => '2410', 'rationale' => 'abc'])->assertSessionHasErrors('other_code'); // not a lowest heading
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => 'other', 'other_code' => '3613 · أوامر الشراء', 'rationale' => 'abc'])->assertSessionHasNoErrors();
        $this->assertSame('corrected', $row->fresh()->decision);
        $row = $this->ask($agent);
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => 'none', 'rationale' => 'abc'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $row->fresh()->decision);
        $this->assertNull($row->fresh()->final_code);
    }

    public function test_alone_mode_hides_the_suggestions_until_the_decision(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $row = $this->ask($agent, ['mode' => 'alone']);
        $this->actingAs($agent)->get(route('assistant.show', $row))->assertOk()->assertSee('Hidden: you chose')->assertDontSee('Words recognised');
        $this->actingAs($agent)->get(route('assistant.index'))->assertOk()->assertSee('•••');
        $this->actingAs($agent)->post(route('assistant.decide', $row), ['choice' => 'other', 'other_code' => $row->suggestions[0]['code']])->assertSessionHasNoErrors();
        $this->assertSame(['own', 1], [$row->fresh()->decision, $row->fresh()->chosen_rank]);
        $this->actingAs($agent)->get(route('assistant.show', $row))->assertSee('Words recognised');
    }

    public function test_it_learns_only_from_archivists_and_only_when_learning_is_on(): void
    {
        $text = ['title' => 'مراسلة زرقاء', 'text' => 'بلبل قرنفل ياسمين زعفران'];
        $agent = $this->makeUser('agent', $this->hr);
        $archivist = $this->makeUser('archivist', $this->hr);
        $decide = fn ($user, $row) => $this->actingAs($user)->post(route('assistant.decide', $row), ['choice' => 'other', 'other_code' => '4634', 'rationale' => 'garden'])->assertSessionHasNoErrors();

        $decide($agent, $this->ask($agent, $text));
        $this->assertSame(0, $this->ask($agent, $text)->examples_used);
        $decide($archivist, $this->ask($archivist, $text));
        $row = $this->ask($agent, $text);
        $this->assertSame([1, '4634'], [$row->examples_used, $row->suggestions[0]['code']]);

        Setting::put('assistant_learning', '0');
        $this->assertSame(0, $this->ask($agent, $text)->examples_used);
    }

    public function test_a_name_is_given_to_a_document_only_by_someone_who_may_edit_it(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $archivist = $this->makeUser('archivist');
        $folder = $this->makeFolder($this->hr);
        $this->actingAs($agent)->post(route('documents.store'), ['title' => 'Recruitment of an agent', 'folder_id' => $folder->id, 'confidentiality' => 1, 'file' => UploadedFile::fake()->createWithContent('a.txt', 'نص تجريبي')]);
        $document = Document::query()->latest('id')->firstOrFail();
        $this->actingAs($agent)->get(route('assistant.index', ['document' => $document->id]))->assertOk()->assertSee('نص تجريبي');

        $data = ['document_id' => $document->id, 'title' => $document->title, 'text' => ''];
        $choice = ['choice' => 'other', 'other_code' => 'HR.01', 'rationale' => 'fits', 'apply' => '1'];
        $row = $this->ask($archivist, $data);
        $this->actingAs($archivist)->post(route('assistant.decide', $row), $choice)->assertSessionHasNoErrors();
        $this->assertNull($document->fresh()->classification_node_id);
        $row = $this->ask($agent, $data);
        $this->actingAs($agent)->post(route('assistant.decide', $row), $choice)->assertSessionHasNoErrors();
        $this->assertSame($this->activity->id, $document->fresh()->classification_node_id);
        $this->assertSame('draft', $document->fresh()->status);

        // A document outside the user's unit cannot be used.
        $other = $this->makeUser('agent', $this->fin);
        $this->actingAs($other)->get(route('assistant.index', ['document' => $document->id]))->assertForbidden();
        $this->actingAs($other)->post(route('assistant.store'), $data + ['mode' => 'assisted'])->assertForbidden();
    }

    public function test_access_and_export(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $row = $this->ask($agent, ['title' => '=1+1 إجازة']);
        $this->actingAs($this->makeUser('agent', $this->hr))->get(route('assistant.show', $row))->assertForbidden();
        $this->actingAs($this->makeUser('agent', $this->hr))->post(route('assistant.decide', $row), ['choice' => 'none', 'rationale' => 'abc'])->assertForbidden();
        $this->actingAs($agent)->get(route('assistant.export'))->assertForbidden();
        $this->actingAs($this->makeUser('auditor'))->get(route('assistant.index'))->assertForbidden();

        $archivist = $this->makeUser('archivist');
        $this->actingAs($archivist)->get(route('assistant.show', $row))->assertOk();
        $csv = $this->actingAs($archivist)->get(route('assistant.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($row->uuid, $csv);
        $this->assertStringContainsString("'=1+1", $csv);

        // The public demonstration accounts do not see what real accounts wrote.
        $demo = $this->makeUser('archivist');
        $demo->update(['email' => 'archivist2@demo.edrms']);
        $this->actingAs($demo)->get(route('assistant.show', $row))->assertForbidden();
    }

    public function test_text_is_read_from_word_and_text_files(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'd');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>طلب إجازة</w:t></w:r></w:p><w:p><w:r><w:t>A &amp; B</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $this->assertSame("طلب إجازة\nA & B", TextExtractor::extract($path, 'docx'));
        file_put_contents($path, iconv('UTF-8', 'CP1256', 'إجازة'));
        $this->assertSame('إجازة', TextExtractor::extract($path, 'txt'));
        unlink($path);
        $this->actingAs($this->makeUser('agent', $this->hr))->post(route('assistant.store'), ['title' => 'x', 'mode' => 'assisted', 'file' => UploadedFile::fake()->createWithContent('a.exe', 'MZ')])->assertSessionHasErrors('file');
    }

    public function test_the_engine_is_reproducible_and_keeps_its_measured_level(): void
    {
        $engine = app(LocalAssistant::class);
        $nodes = ClassificationNode::query()->where('origin', 'common')->orderBy('sort_order')->get();
        $byId = $nodes->keyBy('id');
        $parents = $nodes->pluck('parent_id')->filter()->flip();
        $headings = [];
        foreach ($nodes as $n) {
            if (! isset($parents[$n->id])) {
                for ($a = [], $p = $byId->get($n->parent_id); $p; $p = $byId->get($p->parent_id)) {
                    $a[] = $p->title_ar;
                }
                $headings[] = ['id' => $n->id, 'code' => $n->code, 'titles' => [$n->title_ar], 'ancestors' => $a];
            }
        }
        $found = 0;
        foreach (file(base_path('tests/fixtures/assistant_corpus_heldout.tsv'), FILE_IGNORE_NEW_LINES) as $line) {
            [$codes, $title, $text] = explode("\t", $line);
            $r = $engine->suggest($title, $text, $headings);
            $this->assertSame($r, $engine->suggest($title, $text, $headings));
            foreach ($r as $s) {
                if (array_intersect(explode(',', $codes), [$s['code'], explode('/', $s['code'])[1] ?? ''])) {
                    $found++;
                    break;
                }
            }
        }
        $this->assertGreaterThanOrEqual(22, $found);
    }
}
