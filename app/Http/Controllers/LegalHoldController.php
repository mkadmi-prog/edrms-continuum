<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Models\LegalHold;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Legal holds: suspend the disposition of folders needed for litigation, audit or inquiry. */
class LegalHoldController extends Controller
{
    public function __construct(private AuditTrail $audit) {}

    public function index(): View
    {
        return view('holds.index', ['holds' => LegalHold::query()->withCount('folders')->with('placer')->orderByDesc('placed_at')->get()]);
    }

    public function create(): View
    {
        return view('holds.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
            'folders' => ['nullable', 'string', 'max:5000'],
        ]);
        $hold = LegalHold::query()->create([
            'reference' => LegalHold::nextReference(), 'title' => $data['title'], 'reason' => $data['reason'],
            'placed_by' => $request->user()->id, 'placed_at' => now(),
        ]);
        $this->audit->record('hold.placed', $hold, ['title' => $hold->title], $hold->reference);
        $missing = $this->attach($hold, (string) ($data['folders'] ?? ''));

        return redirect()->route('holds.show', $hold)->with('status', __('Legal hold placed.'))->with('norm', 'holds')
            ->with('error', $missing ? __('Unknown references: :list', ['list' => implode(', ', $missing)]) : null);
    }

    public function show(LegalHold $hold): View
    {
        return view('holds.show', ['hold' => $hold->load('folders.classification', 'folders.orgUnit', 'placer', 'releaser')]);
    }

    public function addFolders(Request $request, LegalHold $hold): RedirectResponse
    {
        abort_unless($hold->isActive(), 422);
        $missing = $this->attach($hold, (string) $request->input('folders'));

        return back()->with('status', __('Folders added to the hold.'))
            ->with('error', $missing ? __('Unknown references: :list', ['list' => implode(', ', $missing)]) : null);
    }

    public function release(Request $request, LegalHold $hold): RedirectResponse
    {
        $data = $request->validate(['release_reason' => ['required', 'string', 'max:255']]);
        $hold->forceFill(['released_at' => now(), 'released_by' => $request->user()->id, 'release_reason' => $data['release_reason']])->save();
        $this->audit->record('hold.released', $hold, ['reason' => $data['release_reason'], 'folders' => $hold->folders()->count()], $hold->reference);

        return back()->with('status', __('Legal hold released.'));
    }

    /** Attaches folders given by reference (one per line or comma-separated). */
    private function attach(LegalHold $hold, string $references): array
    {
        $refs = array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $references)));
        if (! $refs) {
            return [];
        }
        $folders = Folder::query()->whereIn('reference', $refs)->get();
        $hold->folders()->syncWithoutDetaching($folders->pluck('id'));
        if ($folders->isNotEmpty()) {
            $this->audit->record('hold.folders_added', $hold, ['folders' => $folders->pluck('reference')->all()], $hold->reference);
        }

        return array_values(array_diff($refs, $folders->pluck('reference')->all()));
    }
}
