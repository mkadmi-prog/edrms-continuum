<?php

namespace App\Http\Controllers;

use App\Models\ClassificationLevel;
use App\Models\ClassificationNode;
use App\Models\Setting;
use App\Services\Retention\RetentionCalculator;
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
    public function __construct(private AuditTrail $audit, private RetentionCalculator $calculator) {}

    public function index(Request $request): View
    {
        $showClosed = $request->boolean('closed', true);
        $maxDepth = max(1, min(20, $request->integer('levels', 2)));
        $q = trim((string) $request->input('q'));
        $tree = ClassificationNode::tree($showClosed);
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $tree = array_values(array_filter($tree, fn ($r) => str_contains(mb_strtolower($r['node']->code.' '.$r['node']->title_en.' '.$r['node']->title_fr.' '.$r['node']->title_ar), $needle)));
        } else {
            $tree = array_values(array_filter($tree, fn ($r) => $r['depth'] < $maxDepth));
        }

        return view('classification.index', [
            'tree' => $tree,
            'q' => $q,
            'maxDepth' => $maxDepth,
            'deepest' => (int) ClassificationNode::query()->max('depth'),
            'levels' => ClassificationLevel::all_(),
            'showClosed' => $showClosed,
            'folderCounts' => Folder::query()->selectRaw('classification_node_id, count(*) as n')->groupBy('classification_node_id')->pluck('n', 'classification_node_id'),
        ]);
    }

    public function show(Request $request, ClassificationNode $node): View
    {
        $node->load(['parent', 'children.retentionRule', 'orgUnit', 'retentionRule']);

        return view('classification.show', [
            'node' => $node,
            'ancestors' => $this->ancestors($node),
            'rule' => $node->effectiveRule(),
            'folders' => Folder::query()->visibleTo($request->user())
                ->where('classification_node_id', $node->id)->with('orgUnit')->withCount('documents')
                ->orderBy('reference')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $parent = $request->filled('parent') ? ClassificationNode::query()->findOrFail($request->integer('parent')) : null;
        abort_if($parent && $parent->isClosed(), 422);

        return view('classification.form', [
            'node' => new ClassificationNode([
                'parent_id' => $parent?->id,
                'depth' => $parent ? $parent->depth + 1 : 1,
                'origin' => ClassificationNode::SPECIFIC,
                'code' => ClassificationNode::suggestCode($parent),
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
        $data['depth'] = $parent ? $parent->depth + 1 : 1;
        $data['origin'] = ClassificationNode::SPECIFIC;
        $this->checkSpecificCode($data['code'], $parent);

        $node = ClassificationNode::query()->create($data);
        $this->audit->record('classification.created', $node, $node->only(['code', 'depth', 'title_en', 'title_ar', 'parent_id']));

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
        if ($node->isCommon() && $data['code'] !== $node->code) {
            throw ValidationException::withMessages(['code' => __('The code of a common heading (national scheme) cannot be changed.')]);
        }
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
        $ids = $node->branchIds();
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
            fputcsv($out, ['code', 'depth', 'level', 'origin', 'parent_code', 'title_en', 'title_fr', 'title_ar', 'description', 'scope_note', 'unit', 'confidentiality', 'status', 'retention_rule']);
            $codes = ClassificationNode::query()->pluck('code', 'id');
            foreach (ClassificationNode::tree() as $row) {
                $n = $row['node'];
                fputcsv($out, [
                    $n->code, $n->depth, $n->levelName(), $n->origin, $codes[$n->parent_id] ?? null, $n->title_en, $n->title_fr, $n->title_ar,
                    $n->description, $n->scope_note, $n->orgUnit?->code,
                    config('edrms.confidentiality')[$n->confidentiality] ?? $n->confidentiality,
                    $n->isClosed() ? 'closed' : 'open',
                    $n->retentionRule?->rule_number,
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

    /** Levels page: names of the levels and whether folders can be opened there. */
    public function levels(): View
    {
        return view('classification.levels', [
            'levels' => ClassificationLevel::query()->orderBy('depth')->get(),
            'profiles' => config('edrms.classification_profiles'),
            'profile' => Setting::get('classification_profile', 'generic'),
            'pattern' => Setting::get('folder_reference_pattern', '{code}/{year}/{serial:3}'),
            'deepest' => (int) ClassificationNode::query()->max('depth'),
        ]);
    }

    public function updateLevels(Request $request): RedirectResponse
    {
        if ($request->filled('profile')) {
            $profile = $request->validate(['profile' => ['required', Rule::in(array_keys(config('edrms.classification_profiles')))]])['profile'];
            ClassificationLevel::applyProfile($profile);
            $this->audit->record('classification.levels_profile', null, ['profile' => $profile], 'Classification levels');

            return back()->with('status', __('Level names replaced by the selected profile.'));
        }
        $data = $request->validate([
            'levels' => ['required', 'array'],
            'levels.*.name_en' => ['required', 'string', 'max:80'],
            'levels.*.name_fr' => ['nullable', 'string', 'max:80'],
            'levels.*.name_ar' => ['nullable', 'string', 'max:80'],
            'new.name_en' => ['nullable', 'string', 'max:80'],
            'new.name_fr' => ['nullable', 'string', 'max:80'],
            'new.name_ar' => ['nullable', 'string', 'max:80'],
            'pattern' => ['required', 'string', 'max:60', 'regex:/\{serial(:\d)?\}/'],
        ]);
        foreach ($data['levels'] as $depth => $l) {
            ClassificationLevel::query()->updateOrCreate(['depth' => (int) $depth], [
                'name_en' => $l['name_en'], 'name_fr' => $l['name_fr'] ?? null, 'name_ar' => $l['name_ar'] ?? null,
                'accepts_folders' => $request->boolean("levels.$depth.accepts_folders"),
            ]);
        }
        if (! empty($data['new']['name_en'])) {
            ClassificationLevel::query()->create([
                'depth' => (int) ClassificationLevel::query()->max('depth') + 1,
                'name_en' => $data['new']['name_en'], 'name_fr' => $data['new']['name_fr'] ?? null, 'name_ar' => $data['new']['name_ar'] ?? null,
                'accepts_folders' => true,
            ]);
        }
        Setting::put('folder_reference_pattern', $data['pattern']);
        ClassificationLevel::flush();
        $this->audit->record('classification.levels_updated', null, ['levels' => count($data['levels']), 'pattern' => $data['pattern']], 'Classification levels');

        return back()->with('status', __('Levels saved.'));
    }

    /**
     * Import of specific headings (and optionally their retention rules) from
     * a CSV with the columns of the export. Common headings are never changed.
     */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:4096']]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $first = fgets($handle);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv($first));
        if (! in_array('code', $header, true)) {
            return back()->with('error', __('The file must have a "code" column.'));
        }
        $created = 0;
        $updated = 0;
        $errors = [];
        $line = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null));
            $code = trim((string) $row['code']);
            $parent = ! empty($row['parent_code']) ? ClassificationNode::query()->where('code', trim($row['parent_code']))->first() : null;
            if (! empty($row['parent_code']) && ! $parent) {
                $errors[] = __('Line :n: parent :code not found.', ['n' => $line, 'code' => $row['parent_code']]);

                continue;
            }
            if (! preg_match('/^[A-Za-z0-9.\/\-]+$/', $code) || (empty($row['title_en']) && empty($row['title_ar']))) {
                $errors[] = __('Line :n: invalid code or missing title.', ['n' => $line]);

                continue;
            }
            $existing = ClassificationNode::query()->where('code', $code)->first();
            if ($existing?->isCommon()) {
                $errors[] = __('Line :n: :code is a common heading and was left unchanged.', ['n' => $line, 'code' => $code]);

                continue;
            }
            $attributes = array_filter([
                'title_en' => $row['title_en'] ?? null, 'title_fr' => $row['title_fr'] ?? null, 'title_ar' => $row['title_ar'] ?? null,
                'description' => $row['description'] ?? null, 'scope_note' => $row['scope_note'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');
            if ($existing) {
                $existing->fill($attributes)->save();
                $updated++;
            } else {
                try {
                    $this->checkSpecificCode($code, $parent);
                } catch (ValidationException $e) {
                    $errors[] = __('Line :n:', ['n' => $line]).' '.collect($e->errors())->flatten()->first();

                    continue;
                }
                ClassificationNode::query()->create($attributes + [
                    'code' => $code, 'parent_id' => $parent?->id, 'depth' => $parent ? $parent->depth + 1 : 1,
                    'origin' => ClassificationNode::SPECIFIC, 'confidentiality' => 1,
                ]);
                $created++;
            }
        }
        fclose($handle);
        $this->audit->record('classification.imported', null, ['created' => $created, 'updated' => $updated, 'errors' => count($errors)], 'CSV import');

        return back()->with('status', __(':c headings created, :u updated.', ['c' => $created, 'u' => $updated]))
            ->with('import_errors', array_slice($errors, 0, 30));
    }

    /**
     * In the NRAA profile, the organisation's own functions start at 5000 so
     * that they never collide with the common functions 1000-4000.
     */
    private function checkSpecificCode(string $code, ?ClassificationNode $parent): void
    {
        if (Setting::get('classification_profile') !== 'nraa' || $parent) {
            return;
        }
        $start = (int) config('edrms.classification_profiles.nraa.specific_start', 5000);
        if (! ctype_digit($code) || (int) $code < $start) {
            throw ValidationException::withMessages(['code' => __('Functions specific to the organisation use numeric codes from :n (1000 to 4000 are the common functions).', ['n' => $start])]);
        }
    }

    private function validated(Request $request, ?ClassificationNode $node = null): array
    {
        return $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:classification_nodes,id'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9.\/\-]+$/', Rule::unique('classification_nodes')->ignore($node)],
            'title_en' => ['nullable', 'required_without:title_ar', 'string', 'max:255'],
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
