<?php

namespace App\Http\Controllers;

use App\Models\DispositionBatch;
use App\Models\DispositionItem;
use App\Models\Folder;
use App\Models\RetentionRule;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use App\Services\Retention\DispositionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Disposition: folders due, destruction lists, transfers to the archives authority. */
class DispositionController extends Controller
{
    public function __construct(private DispositionService $service, private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        $due = Folder::query()->due()->with(['classification', 'orgUnit', 'holds'])
            ->when($request->filled('action'), fn ($q) => $q->where('disposition_action', $request->input('action')))
            ->orderBy('disposition_due_on')->get();

        return view('disposition.index', [
            'due' => $due,
            'upcoming' => Folder::query()->whereNull('disposition_status')->whereNotNull('closed_on')
                ->whereBetween('disposition_due_on', [now()->addDay()->toDateString(), now()->addYear()->toDateString()])
                ->with('classification', 'orgUnit')->orderBy('disposition_due_on')->limit(30)->get(),
            'awaiting' => Folder::query()->whereNull('disposition_status')->whereNotNull('closed_on')
                ->whereNotNull('disposition_action')->whereNull('disposition_due_on')->with('classification')->limit(30)->get(),
            'toSemi' => Folder::query()->dueForSemiActive()->with('orgUnit')->orderBy('active_until')->get(),
            'slips' => Folder::query()->whereNotNull('semi_active_reference')->distinct()->orderByDesc('semi_active_reference')->limit(20)->pluck('semi_active_reference'),
            'batches' => DispositionBatch::query()->withCount('items')->with('creator')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([DispositionBatch::DESTRUCTION, DispositionBatch::TRANSFER])],
            'justification' => ['nullable', 'string', 'max:2000'],
            'folders' => ['nullable', 'array'],
            'folders.*' => ['integer'],
        ]);
        $batch = DispositionBatch::query()->create([
            'reference' => DispositionBatch::nextReference($data['type']), 'type' => $data['type'],
            'justification' => $data['justification'] ?? null, 'created_by' => $request->user()->id,
        ]);
        $this->audit->record('disposition.created', $batch, ['type' => $batch->type], $batch->reference);
        $result = $this->service->addFolders($batch, $data['folders'] ?? []);

        return redirect()->route('disposition.show', $batch)->with('status', __('List created.'))->with('refused', $result['refused'])->with('norm', 'disposition');
    }

    public function show(DispositionBatch $batch): View
    {
        $batch->load('items.folder.classification', 'items.folder.orgUnit', 'items.folder.holds', 'creator', 'submitter', 'approver', 'executor');

        return view('disposition.show', [
            'batch' => $batch,
            'candidates' => $batch->isEditable()
                ? Folder::query()->due()->whereIn('disposition_action', $batch->acceptedActions())
                    ->whereNotIn('id', $batch->items->pluck('folder_id'))->with('classification', 'holds')->orderBy('disposition_due_on')->get()
                    ->filter(fn ($f) => $this->service->ineligibility($batch, $f) === null)
                : collect(),
        ]);
    }

    public function addFolders(Request $request, DispositionBatch $batch): RedirectResponse
    {
        $data = $request->validate(['folders' => ['required', 'array'], 'folders.*' => ['integer']]);
        $result = $this->service->addFolders($batch, $data['folders']);

        return back()->with('status', __(':n folders added.', ['n' => count($result['added'])]))->with('refused', $result['refused']);
    }

    public function removeItem(DispositionBatch $batch, DispositionItem $item): RedirectResponse
    {
        abort_unless($item->disposition_batch_id === $batch->id, 404);
        $this->service->removeItem($batch, $item);

        return back()->with('status', __('Folder removed from the list.'));
    }

    public function submit(Request $request, DispositionBatch $batch): RedirectResponse
    {
        $this->service->submit($batch, $request->user());

        return back()->with('status', __('List submitted for approval.'))->with('norm', 'disposition');
    }

    public function approve(Request $request, DispositionBatch $batch): RedirectResponse
    {
        $data = $request->validate(['authority_reference' => ['nullable', 'string', 'max:255']]);
        $this->service->approve($batch, $request->user(), $data['authority_reference'] ?? null);

        return back()->with('status', __('List approved.'))->with('norm', 'disposition');
    }

    public function reject(Request $request, DispositionBatch $batch): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->service->reject($batch, $request->user(), $data['reason']);

        return back()->with('status', __('List returned to its author.'));
    }

    public function execute(Request $request, DispositionBatch $batch): RedirectResponse
    {
        @set_time_limit(300);
        $this->service->execute($batch, $request->user());

        return back()->with('status', $batch->type === DispositionBatch::DESTRUCTION ? __('Destruction executed. The certificate is available.') : __('Transfer executed. The package is available.'))
            ->with('norm', $batch->type === DispositionBatch::DESTRUCTION ? 'disposition' : 'transfer');
    }

    public function cancel(DispositionBatch $batch): RedirectResponse
    {
        $this->service->cancel($batch);

        return back()->with('status', __('List cancelled.'));
    }

    public function certificate(DispositionBatch $batch): View
    {
        abort_unless($batch->status === 'executed', 404);
        $batch->load('items.folder', 'approver', 'executor', 'creator');
        $this->audit->record('disposition.certificate_viewed', $batch, [], $batch->reference);

        return view('disposition.certificate', ['batch' => $batch, 'data' => $this->service->certificateData($batch)]);
    }

    public function package(DispositionBatch $batch): StreamedResponse
    {
        abort_unless($batch->package_path && DocumentCapture::disk()->exists($batch->package_path), 404);
        $this->audit->record('disposition.package_downloaded', $batch, ['sha256' => $batch->package_sha256], $batch->reference);

        return DocumentCapture::disk()->download($batch->package_path, $batch->reference.'.zip');
    }
}
