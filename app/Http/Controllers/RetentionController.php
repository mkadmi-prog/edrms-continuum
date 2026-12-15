<?php

namespace App\Http\Controllers;

use App\Models\ClassificationNode;
use App\Models\OrgUnit;
use App\Models\RetentionRule;
use App\Services\AuditTrail;
use App\Services\Retention\NraaImporter;
use App\Services\Retention\RetentionCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M3 Retention schedule (ISO 15489-1 disposition authority; MoReq2010
 * disposal schedules; Omani law 60/2007 and the NRAA common schedule).
 */
class RetentionController extends Controller
{
    public function __construct(private AuditTrail $audit, private RetentionCalculator $calculator) {}

    public function index(Request $request): View
    {
        $rules = RetentionRule::query()->with('heading', 'orgUnit')
            ->join('classification_nodes', 'classification_nodes.id', '=', 'retention_rules.classification_node_id')
            ->select('retention_rules.*')
            ->when($request->filled('disposition'), fn ($q) => $q->where('final_disposition', $request->input('disposition')))
            ->when($request->filled('origin'), fn ($q) => $q->where('retention_rules.origin', $request->input('origin')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->where(fn ($w) => $w->where('classification_nodes.code', 'like', $term)
                    ->orWhere('classification_nodes.title_ar', 'like', $term)
                    ->orWhere('classification_nodes.title_en', 'like', $term)
                    ->orWhere('retention_rules.rule_number', 'like', $term)
                    ->orWhere('retention_rules.responsible_unit', 'like', $term));
            })
            ->orderBy('classification_nodes.sort_order')->orderBy('classification_nodes.code')
            ->paginate(50)->withQueryString();

        return view('retention.index', [
            'rules' => $rules,
            'counts' => RetentionRule::query()->selectRaw('final_disposition, count(*) as n')->groupBy('final_disposition')->pluck('n', 'final_disposition'),
        ]);
    }

    public function edit(ClassificationNode $node): View
    {
        return view('retention.form', [
            'node' => $node,
            'rule' => $node->retentionRule ?? new RetentionRule([
                'primary_copy' => true, 'active_trigger' => 'closure', 'final_disposition' => RetentionRule::DESTROY,
                'org_unit_id' => $node->org_unit_id, 'origin' => ClassificationNode::SPECIFIC,
            ]),
            'inherited' => $node->retentionRule ? null : $node->parent?->effectiveRule(),
            'units' => OrgUnit::tree(),
        ]);
    }

    public function update(Request $request, ClassificationNode $node): RedirectResponse
    {
        $rule = $node->retentionRule;
        $data = $request->validate([
            'rule_number' => ['nullable', 'string', 'max:20', Rule::unique('retention_rules')->ignore($rule)],
            'org_unit_id' => ['nullable', 'integer', 'exists:org_units,id'],
            'responsible_unit' => ['nullable', 'string', 'max:255'],
            'active_years' => ['nullable', 'integer', 'between:0,200'],
            'active_trigger' => ['required', Rule::in(['closure', 'event'])],
            'active_event' => ['nullable', 'required_if:active_trigger,event', 'string', 'max:255'],
            'semi_active_years' => ['nullable', 'integer', 'between:0,200'],
            'semi_active_event' => ['nullable', 'string', 'max:255'],
            'final_disposition' => ['required', Rule::in(array_keys(config('edrms.dispositions')))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'legal_basis' => ['nullable', 'string', 'max:255'],
        ]);
        $data['primary_copy'] = $request->boolean('primary_copy');
        $data['secondary_copy'] = $request->boolean('secondary_copy');

        if ($rule) {
            $rule->fill($data);
            $changes = $rule->getDirty();
            $rule->save();
            $this->audit->record('retention.rule_updated', $node, $changes);
        } else {
            $rule = $node->retentionRule()->create($data + ['origin' => ClassificationNode::SPECIFIC, 'source' => __('Defined in the system')]);
            $this->audit->record('retention.rule_created', $node, $rule->only(['active_years', 'semi_active_years', 'final_disposition']));
        }
        $count = $this->calculator->refreshBranch($node);

        return redirect()->route('classification.show', $node)
            ->with('status', __('Retention rule saved; :n folders recalculated.', ['n' => $count]))->with('norm', 'retention');
    }

    public function destroy(ClassificationNode $node): RedirectResponse
    {
        $rule = $node->retentionRule;
        abort_unless($rule, 404);
        if ($rule->origin === ClassificationNode::COMMON) {
            return back()->with('error', __('A rule of the national schedule cannot be deleted; correct it instead.'));
        }
        $rule->delete();
        $this->audit->record('retention.rule_deleted', $node);
        $this->calculator->refreshBranch($node->fresh());

        return redirect()->route('classification.show', $node)->with('status', __('Retention rule deleted.'));
    }

    public function export(): StreamedResponse
    {
        $this->audit->record('retention.exported', null, [], 'CSV export');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['rule', 'code', 'title_ar', 'title_en', 'responsible', 'primary_copy', 'secondary_copy', 'active_years', 'active_trigger', 'active_event', 'semi_active_years', 'semi_active_event', 'final_disposition', 'notes', 'origin', 'source']);
            RetentionRule::query()->with('heading', 'orgUnit')->get()
                ->sortBy(fn ($r) => $r->heading->sort_order)->each(function ($r) use ($out) {
                    fputcsv($out, [
                        $r->rule_number, $r->heading->code, $r->heading->title_ar, $r->heading->title_en,
                        $r->orgUnit?->code ?? $r->responsible_unit, $r->primary_copy ? 1 : 0, $r->secondary_copy ? 1 : 0,
                        $r->active_years, $r->active_trigger, $r->active_event, $r->semi_active_years, $r->semi_active_event,
                        RetentionRule::dispositionAbbr($r->final_disposition), $r->notes, $r->origin, $r->source,
                    ]);
                });
            fclose($out);
        }, 'retention-schedule.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importNraa(Request $request, NraaImporter $importer): RedirectResponse
    {
        @set_time_limit(300);
        $result = $importer->import($request->boolean('with_retention'));

        return redirect()->route('classification.index')
            ->with('status', __('NRAA common scheme loaded: :h headings, :r retention rules.', ['h' => $result['headings'], 'r' => $result['rules']]))
            ->with('norm', 'retention');
    }
}
