<?php

namespace App\Http\Controllers;

use App\Models\AssistantDecision;
use App\Models\ClassificationNode;
use App\Models\Document;
use App\Models\Setting;
use App\Services\Assistant\AssistantService;
use App\Services\Assistant\TextExtractor;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M13 Classification assistant: the machine suggests, the archivist decides,
 * and both are kept as evidence.
 */
class AssistantController extends Controller
{
    private const MAX_TEXT = 60000;

    public function __construct(private AssistantService $assistant, private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $document = null;
        if ($request->filled('document')) {
            $document = Document::query()->findOrFail($request->integer('document'));
            $this->authorize('view', $document);
        }
        $version = $document?->currentVersion;
        $usable = $version && ! $version->destroyed_at;
        $rows = AssistantDecision::query()->visibleTo($user);

        return view('assistant.index', [
            'document' => $document,
            'documentText' => $document ? trim(implode("\n", array_filter([$document->description, $document->keywords, $usable ? $this->storedText($version) : null]))) : '',
            'pdfUrl' => $usable && $version->extension === 'pdf' ? route('documents.view', [$document, $version]) : null,
            'rows' => (clone $rows)->with('document')->latest('id')->paginate(20)->withQueryString(),
            'stats' => $this->stats(clone $rows),
            'learning' => Setting::flag('assistant_learning'),
            'examples' => AssistantDecision::query()->where('is_example', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'text' => ['nullable', 'string', 'max:'.self::MAX_TEXT],
            'file' => ['nullable', 'file', 'max:'.config('edrms.max_upload_kb')],
            'mode' => ['required', 'in:'.AssistantDecision::ASSISTED.','.AssistantDecision::ALONE],
            'document_id' => ['nullable', 'integer', 'exists:documents,id'],
        ]);
        $document = isset($data['document_id']) ? Document::query()->findOrFail($data['document_id']) : null;
        if ($document) {
            $this->authorize('view', $document);
        }
        $text = trim((string) ($data['text'] ?? ''));
        if ($file = $request->file('file')) {
            $read = TextExtractor::extract($file->getRealPath(), $file->getClientOriginalExtension());
            if ($read === null || trim($read) === '') {
                throw ValidationException::withMessages(['file' => __('No text could be read in this file. Use a .txt or .docx file, a PDF containing text, or paste the text.')]);
            }
            $text = trim($text."\n".$read);
        }
        $row = $this->assistant->suggest($request->user(), $data['title'], mb_substr($text, 0, self::MAX_TEXT), $data['mode'], $document);

        return redirect()->route('assistant.show', $row);
    }

    public function show(Request $request, AssistantDecision $decision): View
    {
        $this->guard($request, $decision);

        return view('assistant.show', [
            'row' => $decision->load('document.folder'),
            'canDecide' => ! $decision->isDecided() && $decision->user_id === $request->user()->id,
            'catalogue' => DocumentController::nominalCatalogue(),
            'reveal' => $decision->isDecided() || $decision->mode === AssistantDecision::ASSISTED,
        ]);
    }

    public function decide(Request $request, AssistantDecision $decision): RedirectResponse
    {
        abort_unless($decision->user_id === $request->user()->id, 403);
        $assisted = $decision->mode === AssistantDecision::ASSISTED;
        $data = $request->validate([
            'choice' => ['required', 'string', 'max:60'],
            'other_code' => ['nullable', 'string', 'max:400'],
            'rationale' => [$assisted ? 'required' : 'nullable', 'string', 'min:3', 'max:2000'],
        ]);
        $final = null;
        if ($data['choice'] !== 'none') {
            $code = $data['choice'] === 'other' ? trim(explode(' · ', (string) ($data['other_code'] ?? ''))[0]) : $data['choice'];
            $final = $code === '' ? null : ClassificationNode::query()->where('code', $code)->whereNull('closed_at')->first();
            if (! $final || $final->children()->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['other_code' => __('Choose a code from the nominative list.')]);
            }
        }
        $this->assistant->decide($decision, $request->user(), $final, $data['rationale'] ?? null);

        $message = __('Decision recorded with its evidence.');
        if ($final && $request->boolean('apply') && ($document = $decision->document)) {
            $message .= ' '.($this->apply($request, $document, $final)
                ? __('The name was given to the document.')
                : __('The document was not changed: this name does not belong to the classification of its folder, or you may not edit it.'));
        }

        return redirect()->route('assistant.show', $decision)->with('status', $message)->with('norm', 'assistant');
    }

    public function export(Request $request): StreamedResponse
    {
        $query = AssistantDecision::query()->visibleTo($request->user())->orderBy('id');
        $this->audit->record('assistant.exported', null, ['rows' => (clone $query)->count()], 'Classification assistant');
        // A cell beginning with = + - or @ would be run as a formula by a spreadsheet.
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;

        return response()->streamDownload(function () use ($query, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'user', 'roles', 'mode', 'title', 'text', 'input_sha256', 'engine', 'engine_version', 'scheme_sha256', 'examples_used',
                'suggestion_1', 'confidence_1', 'suggestion_2', 'confidence_2', 'suggestion_3', 'confidence_3',
                'suggested_at', 'decision', 'chosen_rank', 'final_code', 'final_title', 'rationale', 'decided_at', 'duration_seconds', 'audit_hash'], ',', '"', '');
            foreach ($query->cursor() as $r) {
                $s = $r->suggestions;
                fputcsv($out, array_map($safe, [$r->uuid, $r->user_name, $r->user_roles, $r->mode, $r->title, $r->input_text, $r->input_sha256, $r->engine, $r->engine_version, $r->scheme_sha256, $r->examples_used,
                    $s[0]['code'] ?? '', $s[0]['confidence'] ?? '', $s[1]['code'] ?? '', $s[1]['confidence'] ?? '', $s[2]['code'] ?? '', $s[2]['confidence'] ?? '',
                    $r->suggested_at->format('Y-m-d H:i:s'), $r->decision, $r->chosen_rank, $r->final_code, $r->final_title, $r->rationale, $r->decided_at?->format('Y-m-d H:i:s'), $r->duration_seconds, $r->audit_hash]), ',', '"', '');
            }
            fclose($out);
        }, 'assistant-decisions.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The document changes only by the hand of a person allowed to edit it, never by the engine. */
    private function apply(Request $request, Document $document, ClassificationNode $final): bool
    {
        $allowed = array_column(DocumentController::nominalMap(collect([$document->folder]))[$document->folder_id] ?? [], 'id');
        if (! $request->user()->can('update', $document) || ! in_array($final->id, $allowed, true)) {
            return false;
        }
        $document->classification_node_id = $final->id;
        if ($document->isDirty()) {
            $changes = $document->getDirty();
            $document->save();
            $this->audit->record('document.updated', $document, $changes + ['origin' => 'assistant']);
        }

        return true;
    }

    private function guard(Request $request, AssistantDecision $decision): void
    {
        abort_unless(AssistantDecision::query()->visibleTo($request->user())->whereKey($decision->id)->exists(), 403);
    }

    private function storedText($version): ?string
    {
        if (! in_array($version->extension, TextExtractor::EXTENSIONS, true) || $version->size > 10_000_000) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'txt');
        try {
            file_put_contents($tmp, \App\Services\DocumentCapture::disk()->get($version->stored_path));

            return TextExtractor::extract($tmp, $version->extension);
        } finally {
            @unlink($tmp);
        }
    }

    /** @return array<string, int|float|null> */
    private function stats($query): array
    {
        $rows = $query->whereNotNull('decision')->get(['mode', 'decision', 'chosen_rank', 'duration_seconds']);
        $assisted = $rows->where('mode', AssistantDecision::ASSISTED);
        $alone = $rows->where('mode', AssistantDecision::ALONE);
        $rate = fn ($part, $all) => $all->count() ? (int) round(100 * $part->count() / $all->count()) : null;

        return [
            'decisions' => $rows->count(),
            'accepted' => $rate($assisted->where('decision', AssistantDecision::ACCEPTED), $assisted),
            'agreement' => $rate($alone->where('chosen_rank', 1), $alone),
            'time_assisted' => $assisted->median('duration_seconds'),
            'time_alone' => $alone->median('duration_seconds'),
        ];
    }
}
