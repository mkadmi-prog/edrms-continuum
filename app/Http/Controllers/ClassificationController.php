<?php

namespace App\Http\Controllers;

use App\Models\ClassificationNode;
use App\Models\Folder;
use App\Models\OrgUnit;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M2 Classification scheme (ISO 15489-1, business classification; MoReq2010
 * classification service). Headings are closed, never deleted.
 */
class ClassificationController extends Controller
{
    public function __construct(private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        $showClosed = $request->boolean('closed', true);

        return view('classification.index', [
            'tree' => ClassificationNode::tree($showClosed),
            'showClosed' => $showClosed,
            'folderCounts' => Folder::query()->selectRaw('classification_node_id, count(*) as n')->groupBy('classification_node_id')->pluck('n', 'classification_node_id'),
        ]);
    }

    public function show(Request $request, ClassificationNode $node): View
    {
        $node->load(['parent', 'children', 'orgUnit']);

        return view('classification.show', [
            'node' => $node,
            'ancestors' => $this->ancestors($node),
            'folders' => Folder::query()->visibleTo($request->user())
                ->where('classification_node_id', $node->id)->with('orgUnit')->withCount('documents')
                ->orderBy('reference')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $parent = $request->filled('parent') ? ClassificationNode::query()->findOrFail($request->integer('parent')) : null;
        abort_if($parent && ($parent->isClosed() || ! $parent->childLevel()), 422);

        return view('classification.form', [
            'node' => new ClassificationNode([
                'parent_id' => $parent?->id,
                'level' => $parent?->childLevel() ?? 'function',
                'code' => $parent ? $parent->code.'.' : '',
                'confidentiality' => $parent?->confidentiality ?? 1,
                'org_unit_id' => $parent?->org_unit_id,
            ]),
            'parent' => $parent,
            'units' => OrgUnit::tree(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $parent = $data['parent_id'] ? ClassificationNode::query()->find($data['parent_id']) : null;
        if ($parent && $parent->isClosed()) {
            throw ValidationException::withMessages(['parent_id' => __('A closed heading cannot receive new sub-headings.')]);
        }
        $data['level'] = $parent?->childLevel() ?? 'function';
        if (! $data['level']) {
            throw ValidationException::withMessages(['parent_id' => __('A transaction cannot have sub-headings.')]);
        }

        $node = ClassificationNode::query()->create($data);
        $this->audit->record('classification.created', $node, $node->only(['code', 'level', 'title_en', 'parent_id']));

        return redirect()->route('classification.show', $node)->with('status', __('Heading created.'));
    }

    public function edit(ClassificationNode $node): View
    {
        return view('classification.form', [
            'node' => $node,
            'parent' => $node->parent,
            'units' => OrgUnit::tree(),
        ]);
    }

    public function update(Request $request, ClassificationNode $node): RedirectResponse
    {
        $data = collect($this->validated($request, $node))->except(['parent_id'])->all();
        $node->fill($data);
        $changes = $node->getDirty();
        $node->save();
        $this->audit->record('classification.updated', $node, $changes);

        return redirect()->route('classification.show', $node)->with('status', __('Heading updated.'));
    }

    /** Closing a heading closes its whole branch; existing folders keep their link. */
    public function close(Request $request, ClassificationNode $node): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $ids = $this->branchIds($node);
        ClassificationNode::query()->whereIn('id', $ids)->whereNull('closed_at')
            ->update(['closed_at' => now(), 'closed_reason' => $data['reason']]);
        $this->audit->record('classification.closed', $node, ['reason' => $data['reason'], 'headings' => count($ids)]);

        return back()->with('status', __('Heading closed.'))->with('norm', 'classification_close');
    }

    public function reopen(ClassificationNode $node): RedirectResponse
    {
        if ($node->parent && $node->parent->isClosed()) {
            return back()->with('error', __('Reopen the parent heading first.'));
        }
        $node->forceFill(['closed_at' => null, 'closed_reason' => null])->save();
        $this->audit->record('classification.reopened', $node);

        return back()->with('status', __('Heading reopened.'));
    }

    public function export(): StreamedResponse
    {
        $this->audit->record('classification.exported', null, [], 'CSV export');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['code', 'level', 'parent_code', 'title_en', 'title_fr', 'title_ar', 'description', 'scope_note', 'unit', 'confidentiality', 'status']);
            foreach (ClassificationNode::tree() as $row) {
                $n = $row['node'];
                fputcsv($out, [
                    $n->code, $n->level, $n->parent?->code, $n->title_en, $n->title_fr, $n->title_ar,
                    $n->description, $n->scope_note, $n->orgUnit?->code,
                    config('edrms.confidentiality')[$n->confidentiality] ?? $n->confidentiality,
                    $n->isClosed() ? 'closed' : 'open',
                ]);
            }
            fclose($out);
        }, 'classification-scheme.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function ancestors(ClassificationNode $node): array
    {
        $chain = [];
        $current = $node->parent;
        while ($current) {
            array_unshift($chain, $current);
            $current = $current->parent;
        }

        return $chain;
    }

    private function branchIds(ClassificationNode $node): array
    {
        $all = ClassificationNode::query()->pluck('parent_id', 'id');
        $ids = [$node->id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($all as $id => $parent) {
                if ((int) $parent === $ids[$i]) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    private function validated(Request $request, ?ClassificationNode $node = null): array
    {
        return $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:classification_nodes,id'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9.\-]+$/', Rule::unique('classification_nodes')->ignore($node)],
            'title_en' => ['required', 'string', 'max:255'],
            'title_fr' => ['nullable', 'string', 'max:255'],
            'title_ar' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scope_note' => ['nullable', 'string', 'max:2000'],
            'org_unit_id' => ['nullable', 'integer', 'exists:org_units,id'],
            'confidentiality' => ['required', 'integer', 'between:0,3'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]) + ['sort_order' => 0, 'parent_id' => null];
    }
}
