<?php

namespace App\Http\Controllers;

use App\Contracts\SearchEngine;
use App\Models\AuditEvent;
use App\Models\ClassificationNode;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\OrgUnit;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use App\Services\Preservation\FormatConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M4 Capture and declaration of records.
 */
class DocumentController extends Controller
{
    public function __construct(private AuditTrail $audit, private DocumentCapture $capture) {}

    public function index(Request $request, SearchEngine $search): View
    {
        $filters = $request->only(['status', 'org_unit_id', 'document_type_id', 'classification_node_id', 'folder_id']);

        return view('documents.index', [
            'documents' => $search->search($request->user(), $request->input('q'), $filters),
            'types' => DocumentType::query()->orderBy('name_en')->get(),
            'units' => OrgUnit::tree(),
            'headings' => ClassificationNode::tree(),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $folder = $request->filled('folder') ? Folder::query()->findOrFail($request->integer('folder')) : null;
        if ($folder) {
            $this->authorize('addDocument', $folder);
        }

        $folders = Folder::query()->visibleTo($user)->whereNull('closed_on')
            ->whereHas('classification', fn ($q) => $q->whereNull('closed_at'))
            ->orderBy('reference')->get();

        return view('documents.create', [
            'folder' => $folder,
            'folders' => $folders,
            'names' => self::nominalMap($folders),
            'catalogue' => self::nominalCatalogue(),
            'types' => DocumentType::query()->where('is_active', true)->orderBy('name_en')->get(),
            'selectedType' => $request->integer('type') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $this->validatedDocument($request, true);
        $folder = Folder::query()->findOrFail($data['folder_id']);
        $this->authorize('addDocument', $folder);
        $metadata = $this->validatedMetadata($request, $data['document_type_id'] ?? null);
        $data['classification_node_id'] = $this->validatedName($request, $folder);

        $document = DB::transaction(function () use ($data, $folder, $user, $metadata, $request) {
            $document = Document::query()->create([
                'uuid' => (string) Str::uuid(),
                'identifier' => DocumentCapture::nextIdentifier(),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'folder_id' => $folder->id,
                'classification_node_id' => $data['classification_node_id'],
                'document_type_id' => $data['document_type_id'] ?? null,
                'org_unit_id' => $folder->org_unit_id,
                'created_by' => $user->id,
                'author' => $data['author'] ?? $user->name,
                'document_date' => $data['document_date'] ?? null,
                'language' => $data['language'] ?? null,
                'keywords' => $data['keywords'] ?? null,
                'confidentiality' => max((int) $data['confidentiality'], $folder->confidentiality),
                'metadata' => $metadata,
            ]);
            $this->audit->record('document.captured', $document, [
                'folder' => $folder->reference,
                'heading' => $document->nominal?->code,
                'type' => $document->type?->code,
                'confidentiality' => $document->confidentiality,
            ]);
            $this->capture->addVersion($document, $request->file('file'), __('Initial capture'));

            return $document;
        });

        $flash = redirect()->route('documents.show', $document)->with('status', __('Document captured with identifier :id.', ['id' => $document->identifier]))->with('norm', 'capture');
        if (! $document->currentVersion->preservation_format) {
            $flash->with('warning', __('This file format is not recommended for long-term preservation. Plan a conversion to PDF/A or an open format.'));
        }

        return $flash;
    }

    public function show(Request $request, Document $document): View
    {
        $this->authorize('view', $document);
        $this->audit->record('document.viewed', $document);
        $document->load(['nominal', 'folder.classification', 'orgUnit', 'type', 'creator', 'declarer', 'versions.uploader']);

        return view('documents.show', [
            'document' => $document,
            'events' => AuditEvent::query()
                ->where('object_type', 'Document')->where('object_id', $document->id)
                ->where('action', '!=', 'document.viewed')
                ->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function edit(Document $document): View
    {
        $this->authorize('update', $document);

        return view('documents.edit', [
            'document' => $document,
            'names' => self::nominalMap(collect([$document->folder]))[$document->folder_id] ?? [],
            'types' => DocumentType::query()->where('is_active', true)->orderBy('name_en')->get(),
        ]);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('update', $document);
        $data = $this->validatedDocument($request, false);
        $data['metadata'] = $this->validatedMetadata($request, $data['document_type_id'] ?? null);
        $data['confidentiality'] = max((int) $data['confidentiality'], $document->folder->confidentiality);
        $data['classification_node_id'] = $this->validatedName($request, $document->folder);
        $document->fill(collect($data)->except(['folder_id', 'file'])->all());
        $changes = $document->getDirty();
        $document->save();
        $this->audit->record('document.updated', $document, $changes);

        return redirect()->route('documents.show', $document)->with('status', __('Document updated.'));
    }

    public function addVersion(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('update', $document);
        $request->validate([
            'file' => ['required', 'file', 'max:'.config('edrms.max_upload_kb')],
            'comment' => ['nullable', 'string', 'max:255'],
        ]);
        $version = $this->capture->addVersion($document, $request->file('file'), $request->input('comment'));

        return back()->with('status', __('Version :n added.', ['n' => $version->version]));
    }

    /**
     * Declaration as record: the document becomes fixed and protected.
     * All mandatory metadata must be present before declaration.
     */
    public function declare(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('declare', $document);

        $missing = $this->capture->missingForDeclaration($document);
        if ($missing) {
            return back()->with('error', __('Complete the mandatory metadata before declaring: :fields', ['fields' => implode(', ', $missing)]))->with('norm', 'metadata');
        }
        $this->capture->declare($document, $request->user());

        return back()->with('status', __(':id is now a record.', ['id' => $document->identifier]))->with('norm', 'declare');
    }

    public function destroy(Document $document): RedirectResponse
    {
        $this->authorize('delete', $document);
        $folder = $document->folder;
        $paths = $document->versions()->pluck('stored_path')->all();
        $label = $document->label();
        $id = $document->id;
        $document->delete();
        foreach ($paths as $path) {
            DocumentCapture::disk()->delete($path);
        }
        $this->audit->record('document.draft_deleted', null, ['document_id' => $id], $label);

        return redirect()->route('folders.show', $folder)->with('status', __('Draft deleted.'));
    }

    public function download(Document $document, DocumentVersion $version): StreamedResponse
    {
        $this->authorize('view', $document);
        abort_unless($version->document_id === $document->id, 404);
        abort_if($version->destroyed_at !== null, 410, __('This file was destroyed under an approved disposition.'));
        $this->audit->record('document.downloaded', $document, ['version' => $version->version]);

        return DocumentCapture::disk()->download($version->stored_path, $version->original_name);
    }

    /** Shows the file in the browser, inside the document page (PDF, images, text). */
    public function view(Document $document, DocumentVersion $version): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('view', $document);
        abort_unless($version->document_id === $document->id, 404);
        abort_if($version->destroyed_at !== null, 410, __('This file was destroyed under an approved disposition.'));
        $this->audit->record('document.content_viewed', $document, ['version' => $version->version]);

        return \App\Support\Preview::response($version->stored_path, $version->original_name);
    }

    /**
     * Converts the current version to PDF and keeps it as a new version,
     * the original staying available (ISO 15489-1 §9.6, migration).
     */
    public function convert(Document $document, FormatConverter $converter): RedirectResponse
    {
        $this->authorize('update', $document);
        $version = $document->currentVersion;
        abort_unless($version && FormatConverter::supports($version->extension), 422);
        try {
            $pdf = $converter->toPdf(DocumentCapture::disk()->get($version->stored_path), (string) $version->extension, $document->title);
        } catch (\App\Services\Preservation\ConversionException $e) {
            return back()->with('error', $e->getMessage())->with('norm', 'formats');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'conv');
        file_put_contents($tmp, $pdf);
        try {
            $name = pathinfo($version->original_name, PATHINFO_FILENAME).'.pdf';
            $new = $this->capture->addVersion($document, $tmp, __('PDF conversion of version :n (:file)', ['n' => $version->version, 'file' => $version->original_name]), $name);
        } finally {
            @unlink($tmp);
        }
        $this->audit->record('document.converted', $document, ['from_version' => $version->version, 'from' => $version->extension, 'to_version' => $new->version, 'to' => 'pdf', 'sha256' => $new->sha256]);

        return back()->with('status', __('Converted to PDF: version :n added; the original stays available.', ['n' => $new->version]))->with('norm', 'formats');
    }

    /**
     * Names of the nominative list available in each folder, for the capture form.
     *
     * @return array<int, array<int, array{id:int, code:string, title:string}>>
     */
    public static function nominalMap($folders): array
    {
        $nodes = ClassificationNode::query()->whereNull('closed_at')->orderBy('sort_order')->get(['id', 'parent_id', 'code', 'title_en', 'title_fr', 'title_ar', 'sort_order']);
        $children = $nodes->groupBy('parent_id');
        $byId = $nodes->keyBy('id');
        $leaves = function (int $id) use (&$leaves, $children, $byId) {
            $kids = $children->get($id);
            if (! $kids || $kids->isEmpty()) {
                return [$byId[$id]];
            }

            return $kids->flatMap(fn ($k) => $leaves($k->id))->all();
        };
        $map = [];
        foreach ($folders as $folder) {
            if (! $byId->has($folder->classification_node_id)) {
                continue;
            }
            $map[$folder->id] = collect($leaves($folder->classification_node_id))
                ->map(fn ($n) => ['id' => $n->id, 'code' => $n->code, 'title' => $n->title()])->values()->all();
        }

        return $map;
    }

    /**
     * The whole nominative list (lowest open headings), with the code, the
     * heading above and the retention rule that applies to each name.
     *
     * @return array<int, array{id:int, code:string, title:string, parent:string, rule:string}>
     */
    public static function nominalCatalogue(): array
    {
        $nodes = ClassificationNode::query()->whereNull('closed_at')->orderBy('sort_order')->get(['id', 'parent_id', 'code', 'title_en', 'title_fr', 'title_ar', 'sort_order']);
        $byId = $nodes->keyBy('id');
        $parents = $nodes->pluck('parent_id')->filter()->flip();
        $rules = \App\Models\RetentionRule::query()->get()->keyBy('classification_node_id');
        $ruleFor = function ($node) use ($byId, $rules) {
            for ($guard = 0; $node && $guard < 20; $guard++) {
                if ($rules->has($node->id)) {
                    return $rules[$node->id];
                }
                $node = $byId->get($node->parent_id);
            }

            return null;
        };
        $out = [];
        foreach ($nodes as $n) {
            if (isset($parents[$n->id])) {
                continue;
            }
            $rule = $ruleFor($n);
            $parent = $byId->get($n->parent_id);
            $out[] = [
                'id' => $n->id, 'code' => $n->code, 'title' => $n->title(),
                'parent' => $parent ? $parent->code.' · '.$parent->title() : '',
                'rule' => $rule ? ($rule->rule_number ? $rule->rule_number.' — ' : '').$rule->summary() : __('No retention rule'),
            ];
        }

        return $out;
    }

    /** The name chosen must belong to the nominative list of the folder's heading. */
    private function validatedName(Request $request, Folder $folder): ?int
    {
        if (! $request->filled('classification_node_id')) {
            return null;
        }
        $allowed = array_column(self::nominalMap(collect([$folder]))[$folder->id] ?? [], 'id');
        $id = $request->integer('classification_node_id');
        if (! in_array($id, $allowed, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['classification_node_id' => __('This name does not belong to the classification of the chosen folder.')]);
        }

        return $id;
    }

    public function fixity(Document $document): RedirectResponse
    {
        $this->authorize('view', $document);
        $results = [];
        foreach ($document->versions->whereNull('destroyed_at') as $version) {
            $results['v'.$version->version] = $this->capture->checkFixity($version);
        }
        $ok = ! in_array(false, $results, true);
        $this->audit->record('document.fixity_checked', $document, ['results' => $results, 'ok' => $ok]);

        return back()
            ->with($ok ? 'status' : 'error', $ok ? __('Integrity confirmed: every file matches its SHA-256 fingerprint.') : __('Integrity failure: at least one file no longer matches its fingerprint.'))
            ->with('norm', 'fixity');
    }

    private function validatedDocument(Request $request, bool $creating): array
    {
        $user = $request->user();
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'document_type_id' => ['nullable', 'integer', 'exists:document_types,id'],
            'author' => ['nullable', 'string', 'max:255'],
            'document_date' => ['nullable', 'date'],
            'language' => ['nullable', 'string', 'max:10'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'confidentiality' => ['required', 'integer', 'between:0,'.$user->clearance],
        ];
        if ($creating) {
            $rules['folder_id'] = ['required', 'integer', 'exists:folders,id'];
            $rules['file'] = ['required', 'file', 'max:'.config('edrms.max_upload_kb')];
        }

        return $request->validate($rules);
    }

    /** Validates the metadata defined by the document type (ISO 23081 metadata model). */
    private function validatedMetadata(Request $request, ?int $typeId): array
    {
        $type = $typeId ? DocumentType::query()->find($typeId) : null;
        if (! $type) {
            return [];
        }
        $rules = [];
        foreach ($type->fieldDefinitions() as $f) {
            $rule = ['nullable'];
            $rule[] = match ($f['type']) {
                'date' => 'date',
                'number' => 'numeric',
                default => 'string',
            };
            if ($f['type'] !== 'date' && $f['type'] !== 'number') {
                $rule[] = 'max:2000';
            }
            $rules['meta.'.$f['key']] = $rule;
        }
        $validated = $request->validate($rules);

        return array_filter($validated['meta'] ?? [], fn ($v) => $v !== null && $v !== '');
    }
}
