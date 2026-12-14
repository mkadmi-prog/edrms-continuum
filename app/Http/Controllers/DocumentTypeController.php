<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentType;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Document types and their metadata model, configurable without programming.
 */
class DocumentTypeController extends Controller
{
    public function __construct(private AuditTrail $audit) {}

    public function index(): View
    {
        return view('document-types.index', [
            'types' => DocumentType::query()->orderBy('name_en')->get(),
            'counts' => Document::query()->selectRaw('document_type_id, count(*) as n')->groupBy('document_type_id')->pluck('n', 'document_type_id'),
        ]);
    }

    public function create(): View
    {
        return view('document-types.form', ['type' => new DocumentType(['is_active' => true, 'fields' => []])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = DocumentType::query()->create($this->validated($request));
        $this->audit->record('document_type.created', $type, ['code' => $type->code, 'fields' => $type->fields], $type->code);

        return redirect()->route('document-types.index')->with('status', __('Document type created.'));
    }

    public function edit(DocumentType $documentType): View
    {
        return view('document-types.form', ['type' => $documentType]);
    }

    public function update(Request $request, DocumentType $documentType): RedirectResponse
    {
        $documentType->fill($this->validated($request, $documentType));
        $changes = $documentType->getDirty();
        $documentType->save();
        $this->audit->record('document_type.updated', $documentType, $changes, $documentType->code);

        return redirect()->route('document-types.index')->with('status', __('Document type updated.'));
    }

    private function validated(Request $request, ?DocumentType $type = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_\-]+$/', Rule::unique('document_types')->ignore($type)],
            'name_en' => ['required', 'string', 'max:255'],
            'name_fr' => ['nullable', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'fields' => ['array'],
            'fields.*.label' => ['nullable', 'string', 'max:100'],
            'fields.*.type' => ['nullable', Rule::in(DocumentType::FIELD_TYPES)],
        ]);

        $data['fields'] = collect($request->input('fields', []))
            ->filter(fn ($f) => filled($f['label'] ?? null))
            ->map(fn ($f) => [
                'key' => filled($f['key'] ?? null) ? Str::slug($f['key'], '_') : Str::slug($f['label'], '_'),
                'label' => $f['label'],
                'type' => $f['type'] ?? 'text',
                'required' => ! empty($f['required']),
            ])->values()->all();
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
