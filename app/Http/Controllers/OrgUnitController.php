<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrgUnitController extends Controller
{
    public function __construct(private AuditTrail $audit) {}

    public function index(): View
    {
        return view('org-units.index', [
            'tree' => OrgUnit::tree(),
            'counts' => User::query()->selectRaw('org_unit_id, count(*) as n')->groupBy('org_unit_id')->pluck('n', 'org_unit_id'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('org-units.form', [
            'unit' => new OrgUnit(['parent_id' => $request->integer('parent') ?: null]),
            'tree' => OrgUnit::tree(),
            'users' => User::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $unit = OrgUnit::query()->create($this->validated($request));
        $this->audit->record('org_unit.created', $unit, $unit->only(['code', 'name_en', 'parent_id']));

        return redirect()->route('org-units.index')->with('status', __('Unit created.'));
    }

    public function edit(OrgUnit $orgUnit): View
    {
        return view('org-units.form', [
            'unit' => $orgUnit,
            'tree' => collect(OrgUnit::tree())
                ->reject(fn ($row) => in_array($row['unit']->id, OrgUnit::descendantIdsOf($orgUnit->id), true))
                ->values()->all(),
            'users' => User::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, OrgUnit $orgUnit): RedirectResponse
    {
        $data = $this->validated($request, $orgUnit);
        $orgUnit->fill($data);
        $changes = $orgUnit->getDirty();
        $orgUnit->save();
        $this->audit->record($orgUnit->wasChanged('dissolved_on') && $orgUnit->dissolved_on ? 'org_unit.dissolved' : 'org_unit.updated', $orgUnit, $changes);

        return redirect()->route('org-units.index')->with('status', __('Unit updated.'));
    }

    private function validated(Request $request, ?OrgUnit $unit = null): array
    {
        $excluded = $unit ? OrgUnit::descendantIdsOf($unit->id) : [];

        return $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('org_units')->ignore($unit)],
            'name_en' => ['required', 'string', 'max:255'],
            'name_fr' => ['nullable', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:org_units,id', Rule::notIn($excluded)],
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'dissolved_on' => ['nullable', 'date'],
        ]);
    }
}
