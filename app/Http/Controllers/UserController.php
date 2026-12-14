<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M1 Organisation: the nominative list of users, their unit, roles and clearance.
 */
class UserController extends Controller
{
    public function __construct(private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        $users = User::query()->with(['orgUnit', 'roles'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->input('q').'%')
                ->orWhere('email', 'like', '%'.$request->input('q').'%')))
            ->when($request->filled('unit'), fn ($q) => $q->where('org_unit_id', $request->integer('unit')))
            ->when($request->filled('role'), fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('key', $request->input('role'))))
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('users.index', [
            'users' => $users,
            'units' => OrgUnit::tree(),
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('users.form', $this->formData(new User(['clearance' => 1, 'is_active' => true, 'locale' => 'en'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = DB::transaction(function () use ($data) {
            $user = User::query()->create($data);
            $user->roles()->sync($data['roles']);

            return $user;
        });
        $this->audit->record('user.created', $user, [
            'email' => $user->email, 'org_unit_id' => $user->org_unit_id,
            'roles' => $user->roles()->pluck('key')->all(), 'clearance' => $user->clearance,
        ]);

        return redirect()->route('users.index')->with('status', __('User created.'));
    }

    public function edit(User $user): View
    {
        return view('users.form', $this->formData($user));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $before = $user->roles()->pluck('key')->all();
        $user->fill($data);
        $changes = collect($user->getDirty())->except(['password', 'remember_token'])->all();
        if ($user->isDirty('password')) {
            $changes['password'] = 'changed';
        }
        DB::transaction(function () use ($user, $data) {
            $user->save();
            $user->roles()->sync($data['roles']);
        });
        $after = $user->roles()->pluck('key')->all();
        if ($before !== $after) {
            $changes['roles'] = ['from' => $before, 'to' => $after];
        }
        $this->audit->record('user.updated', $user, $changes);

        return redirect()->route('users.index')->with('status', __('User updated.'));
    }

    public function importForm(): View
    {
        return view('users.import');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'email', 'job_title', 'unit_code', 'roles', 'clearance', 'password']);
            fputcsv($out, ['Student One', 'student1@example.edu', 'Records officer', 'FIN', 'agent', '1', 'ChangeMe2026!']);
            fclose($out);
        }, 'users-template.csv', ['Content-Type' => 'text/csv']);
    }

    /** Bulk creation of accounts, e.g. a whole class of students for a practical session. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($handle) ?: []);
        $units = OrgUnit::query()->pluck('id', 'code');
        $roles = Role::query()->pluck('id', 'key');
        $created = 0;
        $errors = [];
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($row)) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad($row, count($header), null));
            $roleKeys = array_filter(array_map('trim', explode('|', (string) ($r['roles'] ?? 'observer'))));
            $v = Validator::make($r, [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'unit_code' => ['nullable', Rule::in($units->keys()->all())],
                'clearance' => ['nullable', 'integer', 'between:0,3'],
                'password' => ['required', 'string', 'min:8'],
            ]);
            $unknown = array_diff($roleKeys, $roles->keys()->all());
            if ($v->fails() || $unknown) {
                $errors[] = __('Line :line: :msg', ['line' => $line, 'msg' => $unknown ? __('unknown role :r', ['r' => implode(', ', $unknown)]) : $v->errors()->first()]);

                continue;
            }
            $user = User::query()->create([
                'name' => $r['name'],
                'email' => $r['email'],
                'job_title' => $r['job_title'] ?? null,
                'org_unit_id' => $r['unit_code'] ? $units[$r['unit_code']] : null,
                'clearance' => (int) ($r['clearance'] ?? 1),
                'password' => Hash::make($r['password']),
                'is_active' => true,
                'locale' => 'en',
            ]);
            $user->roles()->sync($roles->only($roleKeys)->values()->all());
            $created++;
        }
        fclose($handle);

        $this->audit->record('user.imported', null, ['created' => $created, 'errors' => count($errors)], 'CSV import');

        return redirect()->route('users.index')
            ->with('status', __(':n users created.', ['n' => $created]))
            ->with('import_errors', $errors);
    }

    private function formData(User $user): array
    {
        return [
            'user' => $user,
            'units' => OrgUnit::tree(),
            'roles' => Role::query()->orderBy('id')->get(),
            'userRoles' => $user->exists ? $user->roles()->pluck('roles.id')->all() : [],
        ];
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'job_title' => ['nullable', 'string', 'max:255'],
            'org_unit_id' => ['nullable', 'integer', 'exists:org_units,id'],
            'clearance' => ['required', 'integer', 'between:0,3'],
            'locale' => ['required', Rule::in(array_keys(config('edrms.locales')))],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'roles' => ['array'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['roles'] = $data['roles'] ?? [];

        return $data;
    }
}
