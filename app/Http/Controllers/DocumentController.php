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

        return view('documents.create', [
            'folder' => $folder,
            'folders' => Folder::query()->visibleTo($user)->whereNull('closed_on')
                ->whereHas('classification', fn ($q) => $q->whereNull('closed_at'))
                ->orderBy('reference')->get(),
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

        $document = DB::transaction(function () use ($data, $folder, $user, $metadata, $request) {
            $document = Document::query()->create([
                'uuid' => (string) Str::uuid(),
                'identifier' => DocumentCapture::nextIdentifier(),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'folder_id' => $folder->id,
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
        $document->load(['folder.classification', 'orgUnit', 'type', 'creator', 'declarer', 'versions.uploader']);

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
            'types' => DocumentType::query()->where('is_active', true)->orderBy('name_en')->get(),
        ]);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('update', $document);
        $data = $this->validatedDocument($request, false);
        $data['metadata'] = $this->validatedMetadata($request, $data['document_type_id'] ?? null);
        $data['confidentiality'] = max((int) $data['confidentiality'], $document->folder->confidentiality);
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
