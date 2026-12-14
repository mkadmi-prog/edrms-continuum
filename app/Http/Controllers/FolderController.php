<?php

namespace App\Http\Controllers;

use App\Models\ClassificationNode;
use App\Models\Folder;
use App\Models\OrgUnit;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Folders (aggregations). A folder belongs to one heading of the scheme and
 * one unit; once closed it accepts no new document.
 */
class FolderController extends Controller
{
    public function __construct(private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        $folders = Folder::query()->visibleTo($request->user())
            ->with(['classification', 'orgUnit'])->withCount('documents')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', '%'.$request->input('q').'%')
                ->orWhere('reference', 'like', '%'.$request->input('q').'%')))
            ->when($request->input('state') === 'open', fn ($q) => $q->whereNull('closed_on'))
            ->when($request->input('state') === 'closed', fn ($q) => $q->whereNotNull('closed_on'))
            ->orderBy('reference')->paginate(30)->withQueryString();

        return view('folders.index', ['folders' => $folders]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();

        return view('folders.form', [
            'folder' => new Folder([
                'classification_node_id' => $request->integer('heading') ?: null,
                'org_unit_id' => $user->org_unit_id,
                'confidentiality' => 1,
                'opened_on' => now(),
            ]),
            'headings' => collect(ClassificationNode::tree(false))->filter(fn ($r) => $r['node']->acceptsFolders() || $r['node']->level === 'function')->values(),
            'units' => $this->unitsFor($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'classification_node_id' => ['required', 'integer', 'exists:classification_nodes,id'],
            'org_unit_id' => ['required', 'integer', 'exists:org_units,id'],
            'confidentiality' => ['required', 'integer', 'between:0,'.$user->clearance],
            'opened_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $heading = ClassificationNode::query()->findOrFail($data['classification_node_id']);
        if (! $heading->acceptsFolders()) {
            throw ValidationException::withMessages(['classification_node_id' => __('Folders are attached to an open activity or transaction, not to a function or a closed heading.')]);
        }
        $allowedUnits = collect($this->unitsFor($user))->pluck('unit.id')->all();
        if (! in_array((int) $data['org_unit_id'], $allowedUnits, true)) {
            throw ValidationException::withMessages(['org_unit_id' => __('You cannot open a folder for this unit.')]);
        }

        $data['reference'] = $this->nextReference($heading);
        $data['opened_by'] = $user->id;
        $folder = Folder::query()->create($data);
        $this->audit->record('folder.opened', $folder, $folder->only(['reference', 'classification_node_id', 'org_unit_id', 'confidentiality']));

        return redirect()->route('folders.show', $folder)->with('status', __('Folder opened.'))->with('norm', 'folders');
    }

    public function show(Request $request, Folder $folder): View
    {
        $this->authorize('view', $folder);
        $folder->load(['classification', 'orgUnit', 'opener']);

        return view('folders.show', [
            'folder' => $folder,
            'documents' => $folder->documents()->visibleTo($request->user())->with(['type', 'currentVersion'])->orderBy('identifier')->get(),
        ]);
    }

    public function close(Request $request, Folder $folder): RedirectResponse
    {
        $this->authorize('close', $folder);
        $drafts = $folder->documents()->where('status', 'draft')->count();
        $folder->forceFill(['closed_on' => now(), 'closed_by' => $request->user()->id])->save();
        $this->audit->record('folder.closed', $folder, ['drafts_left' => $drafts]);

        return back()->with('status', __('Folder closed.'))->with('norm', 'folders');
    }

    private function nextReference(ClassificationNode $heading): string
    {
        $prefix = $heading->code.'/'.now()->format('Y').'/';
        $last = Folder::query()->where('reference', 'like', $prefix.'%')->max('reference');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /** Units in which the user may open folders. */
    private function unitsFor($user): array
    {
        $tree = OrgUnit::tree();
        $visible = $user->visibleUnitIds();

        return collect($tree)
            ->filter(fn ($r) => ! $r['unit']->isDissolved() && ($visible === null || in_array($r['unit']->id, $visible, true)))
            ->values()->all();
    }
}
