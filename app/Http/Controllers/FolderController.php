<?php

namespace App\Http\Controllers;

use App\Models\ClassificationNode;
use App\Models\Folder;
use App\Models\OrgUnit;
use App\Models\Setting;
use App\Services\AuditTrail;
use App\Services\Retention\RetentionCalculator;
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
    public function __construct(private AuditTrail $audit, private RetentionCalculator $calculator) {}

    public function index(Request $request): View
    {
        $folders = Folder::query()->visibleTo($request->user())
            ->with(['classification', 'orgUnit'])->withCount('documents')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', '%'.$request->input('q').'%')
                ->orWhere('reference', 'like', '%'.$request->input('q').'%')))
            ->when($request->input('state') === 'open', fn ($q) => $q->whereNull('closed_on'))
            ->when($request->input('state') === 'closed', fn ($q) => $q->whereNotNull('closed_on'))
            ->when($request->input('state') === 'due', fn ($q) => $q->due())
            ->when($request->input('state') === 'disposed', fn ($q) => $q->whereNotNull('disposition_status'))
            ->with('holds')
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
            'headings' => collect(ClassificationNode::tree(false))->filter(fn ($r) => $r['node']->acceptsFolders($r['has_open_children']))->values(),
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
            throw ValidationException::withMessages(['classification_node_id' => __('Folders are opened at the lowest open heading of a level that accepts folders.')]);
        }
        $allowedUnits = collect($this->unitsFor($user))->pluck('unit.id')->all();
        if (! in_array((int) $data['org_unit_id'], $allowedUnits, true)) {
            throw ValidationException::withMessages(['org_unit_id' => __('You cannot open a folder for this unit.')]);
        }

        $data['reference'] = self::nextReference($heading);
        $data['opened_by'] = $user->id;
        $folder = Folder::query()->create($data);
        $this->calculator->refresh($folder);
        $this->audit->record('folder.opened', $folder, $folder->only(['reference', 'classification_node_id', 'org_unit_id', 'confidentiality']));

        return redirect()->route('folders.show', $folder)->with('status', __('Folder opened.'))->with('norm', 'folders');
    }

    public function show(Request $request, Folder $folder): View
    {
        $this->authorize('view', $folder);
        $folder->load(['classification', 'orgUnit', 'opener', 'holds']);

        return view('folders.show', [
            'folder' => $folder,
            'rule' => $folder->classification->effectiveRule(),
            'batch' => $folder->disposition_batch_id ? \App\Models\DispositionBatch::query()->find($folder->disposition_batch_id) : null,
            'documents' => $folder->documents()->visibleTo($request->user())->with(['type', 'currentVersion'])->orderBy('identifier')->get(),
        ]);
    }

    public function close(Request $request, Folder $folder): RedirectResponse
    {
        $this->authorize('close', $folder);
        $drafts = $folder->documents()->where('status', 'draft')->count();
        $folder->forceFill(['closed_on' => now(), 'closed_by' => $request->user()->id])->save();
        $this->calculator->refresh($folder);
        $this->audit->record('folder.closed', $folder, ['drafts_left' => $drafts, 'disposition_due_on' => $folder->disposition_due_on?->toDateString()]);

        return back()->with('status', __('Folder closed.'))->with('norm', 'folders');
    }

    /**
     * Records the event that starts the retention of the folder (end of a
     * contract, end of validity, date of a judgment...).
     */
    public function event(Request $request, Folder $folder): RedirectResponse
    {
        $this->authorize('view', $folder);
        abort_unless($request->user()->hasAbility('folders.close'), 403);
        abort_if($folder->isDisposed(), 422);
        $data = $request->validate(['trigger_event_on' => ['required', 'date', 'before_or_equal:today']]);
        $folder->forceFill(['trigger_event_on' => $data['trigger_event_on']])->save();
        $this->calculator->refresh($folder);
        $this->audit->record('folder.event_recorded', $folder, ['trigger_event_on' => $data['trigger_event_on'], 'disposition_due_on' => $folder->disposition_due_on?->toDateString()]);

        return back()->with('status', __('Event recorded; retention recalculated.'))->with('norm', 'retention');
    }

    /**
     * Transfer of closed folders from the offices to intermediate
     * (semi-active) storage, with a transfer slip (NRAA: كشف ترحيل).
     */
    public function semiActive(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasAbility('folders.semi_active'), 403);
        $data = $request->validate([
            'folders' => ['required', 'array', 'min:1'],
            'folders.*' => ['integer', 'exists:folders,id'],
            'semi_active_location' => ['required', 'string', 'max:255'],
            'semi_active_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $reference = self::nextTransferReference();
        $date = $data['semi_active_on'] ?? now()->toDateString();
        $done = [];
        foreach (Folder::query()->whereIn('id', $data['folders'])->get() as $folder) {
            $this->authorize('view', $folder);
            if (! $folder->canGoSemiActive()) {
                continue;
            }
            $folder->forceFill([
                'semi_active_on' => $date,
                'semi_active_location' => $data['semi_active_location'],
                'semi_active_reference' => $reference,
                'semi_active_by' => $request->user()->id,
            ])->save();
            $this->audit->record('folder.transferred_semi_active', $folder, ['slip' => $reference, 'location' => $data['semi_active_location'], 'date' => $date]);
            $done[] = $folder->reference;
        }
        if (! $done) {
            return back()->with('error', __('No folder could be transferred: only closed folders still in the offices can be.'));
        }

        return redirect()->route('folders.semi-active.slip', $reference)
            ->with('status', __(':n folder(s) transferred to intermediate storage, slip :ref.', ['n' => count($done), 'ref' => $reference]))->with('norm', 'semi_active');
    }

    /** Printable transfer slip of the folders sent to intermediate storage together. */
    public function semiActiveSlip(Request $request, string $reference): View
    {
        $folders = Folder::query()->visibleTo($request->user())->where('semi_active_reference', $reference)
            ->with(['classification', 'orgUnit', 'semiActiveBy'])->withCount('documents')->orderBy('reference')->get();
        abort_if($folders->isEmpty(), 404);

        return view('folders.semi-active-slip', ['reference' => $reference, 'folders' => $folders]);
    }

    public static function nextTransferReference(): string
    {
        $prefix = 'INT-'.now()->format('Y').'-';
        $last = Folder::query()->where('semi_active_reference', 'like', $prefix.'%')->max('semi_active_reference');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Reference from the pattern of the settings: {code}, {year}, {serial} or
     * {serial:3} (number of the folder for this heading and year).
     * NRAA: {code}/{serial}/{year} -> 2141/15/2026.
     */
    public static function nextReference(ClassificationNode $heading): string
    {
        $pattern = Setting::get('folder_reference_pattern', '{code}/{year}/{serial:3}');
        $year = now()->format('Y');
        $count = Folder::query()->where('classification_node_id', $heading->id)->whereYear('opened_on', $year)->count();
        for ($n = $count + 1; ; $n++) {
            $reference = preg_replace_callback('/\{(code|year|serial)(?::(\d))?\}/', fn ($m) => match ($m[1]) {
                'code' => $heading->code,
                'year' => $year,
                'serial' => str_pad((string) $n, (int) ($m[2] ?? 1), '0', STR_PAD_LEFT),
            }, $pattern);
            if (! Folder::query()->where('reference', $reference)->exists()) {
                return $reference;
            }
        }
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
