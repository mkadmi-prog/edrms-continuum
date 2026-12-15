<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Models\MailItem;
use App\Models\OrgUnit;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use App\Services\Mail\MailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M5 Incoming and outgoing mail register. */
class MailController extends Controller
{
    public function __construct(private MailService $mail, private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $direction = in_array($request->input('direction'), ['in', 'out', 'all'], true) ? $request->input('direction') : 'in';
        $items = MailItem::query()->visibleTo($user)->with('orgUnit', 'assignee')
            ->when($direction !== 'all', fn ($q) => $q->where('direction', $direction))
            ->when($request->input('state') === 'open', fn ($q) => $q->whereIn('status', ['registered', 'assigned', 'in_progress', 'pending']))
            ->when($request->input('state') === 'overdue', fn ($q) => $q->overdue())
            ->when($request->input('state') === 'mine', fn ($q) => $q->where('assigned_to', $user->id))
            ->when($request->filled('org_unit_id'), fn ($q) => $q->where('org_unit_id', $request->integer('org_unit_id')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->where(fn ($w) => $w->where('number', 'like', $term)->orWhere('subject', 'like', $term)
                    ->orWhere('correspondent', 'like', $term)->orWhere('correspondent_reference', 'like', $term));
            })
            ->orderByRaw('registered_at is null desc')->orderByDesc('registered_at')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        $visible = MailItem::query()->visibleTo($user);

        return view('mail.index', [
            'items' => $items,
            'direction' => $direction,
            'units' => OrgUnit::tree(),
            'counts' => [
                'open' => (clone $visible)->where('direction', 'in')->whereIn('status', ['registered', 'assigned', 'in_progress'])->count(),
                'overdue' => (clone $visible)->overdue()->count(),
                'pending' => (clone $visible)->where('direction', 'out')->where('status', 'pending')->count(),
                'mine' => (clone $visible)->where('assigned_to', $user->id)->whereIn('status', ['assigned', 'in_progress'])->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $direction = $request->input('direction') === 'out' ? 'out' : 'in';
        abort_if($direction === 'in' && ! $request->user()->hasAbility('mail.register'), 403);
        abort_if($request->user()->hasRole('observer') && ! $request->user()->hasAbility('mail.register'), 403);
        $replyTo = $request->filled('reply_to') ? MailItem::query()->visibleTo($request->user())->findOrFail($request->integer('reply_to')) : null;

        return view('mail.create', [
            'direction' => $direction,
            'replyTo' => $replyTo,
            'units' => OrgUnit::tree(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'org_unit_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $direction = $request->input('direction') === 'out' ? 'out' : 'in';
        abort_if($direction === 'in' && ! $user->hasAbility('mail.register'), 403);
        abort_if($user->hasRole('observer') && ! $user->hasAbility('mail.register'), 403);
        $data = $request->validate([
            'channel' => ['required', Rule::in(config('edrms.mail.channels'))],
            'correspondent' => ['required', 'string', 'max:255'],
            'correspondent_reference' => ['nullable', 'string', 'max:80'],
            'letter_date' => ['nullable', 'date'],
            'received_on' => ['nullable', 'date', 'before_or_equal:today'],
            'subject' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'confidentiality' => ['required', 'integer', 'between:0,3'],
            'priority' => ['required', Rule::in(array_keys(config('edrms.mail.priorities')))],
            'due_on' => ['nullable', 'date'],
            'org_unit_id' => [$direction === 'out' ? 'required' : 'nullable', 'integer', 'exists:org_units,id'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'instruction' => ['nullable', Rule::in(config('edrms.mail.instructions'))],
            'routing_comment' => ['nullable', 'string', 'max:255'],
            'reply_to_id' => ['nullable', 'integer', 'exists:mail_items,id'],
            'file' => ['nullable', 'file', 'max:'.config('edrms.max_upload_kb')],
        ]);
        $data['confidentiality'] = min((int) $data['confidentiality'], $user->clearance);
        $file = $request->file('file');
        unset($data['file']);

        if ($direction === 'in') {
            $mail = $this->mail->registerIncoming($data, $file, $user);
            $message = __('Mail registered under number :n.', ['n' => $mail->number]);
        } else {
            $mail = $this->mail->prepareOutgoing(collect($data)->except(['received_on', 'assigned_to', 'instruction', 'routing_comment'])->all(), $file, $user);
            $message = __('Outgoing mail prepared. The mail office will give it its number when it is dispatched.');
            if ($user->hasAbility('mail.register') && $request->boolean('dispatch_now')) {
                $this->mail->dispatch($mail, $user);
                $message = __('Outgoing mail registered under number :n.', ['n' => $mail->number]);
            }
        }

        return redirect()->route('mail.show', $mail)->with('status', $message)->with('norm', 'mail');
    }

    public function show(Request $request, MailItem $mail): View
    {
        $user = $request->user();
        $this->authorizeView($user, $mail);
        $mail->load('orgUnit', 'assignee', 'registrar', 'heading', 'folder', 'document', 'replyTo', 'replies', 'routings.fromUser', 'routings.toUnit', 'routings.toUser');
        $this->audit->record('mail.viewed', $mail, [], $mail->label());

        return view('mail.show', [
            'mail' => $mail,
            'canHandle' => $this->canHandle($user, $mail),
            'units' => OrgUnit::tree(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'org_unit_id']),
            'folders' => Folder::query()->visibleTo($user)->whereNull('closed_on')->with('classification')
                ->when($mail->classification_node_id, fn ($q) => $q->orderByRaw('classification_node_id = ? desc', [$mail->classification_node_id]))
                ->orderBy('reference')->get(),
        ]);
    }

    public function route(Request $request, MailItem $mail): RedirectResponse
    {
        $this->authorizeHandle($request->user(), $mail);
        $data = $request->validate([
            'org_unit_id' => ['required', 'integer', 'exists:org_units,id'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'instruction' => ['required', Rule::in(config('edrms.mail.instructions'))],
            'comment' => ['nullable', 'string', 'max:255'],
        ]);
        $this->mail->route($mail, $request->user(), (int) $data['org_unit_id'], $data['assigned_to'] ?? null, $data['instruction'], $data['comment'] ?? null);

        return back()->with('status', __('Mail routed.'))->with('norm', 'mail');
    }

    public function take(Request $request, MailItem $mail): RedirectResponse
    {
        $this->authorizeHandle($request->user(), $mail);
        $this->mail->takeCharge($mail, $request->user());

        return back()->with('status', __('You are now in charge of this mail.'));
    }

    public function file(Request $request, MailItem $mail): RedirectResponse
    {
        $this->authorizeHandle($request->user(), $mail);
        $data = $request->validate(['folder_id' => ['required', 'integer', 'exists:folders,id']]);
        $folder = Folder::query()->visibleTo($request->user())->findOrFail($data['folder_id']);
        $document = $this->mail->file($mail, $folder, $request->user());

        return back()->with('status', $document
            ? __('Mail filed in :f; the letter is now document :id (draft, to declare).', ['f' => $folder->reference, 'id' => $document->identifier])
            : __('Mail filed in :f.', ['f' => $folder->reference]))->with('norm', 'mail');
    }

    public function close(Request $request, MailItem $mail): RedirectResponse
    {
        $this->authorizeHandle($request->user(), $mail);
        $data = $request->validate(['closing_note' => ['required', 'string', 'max:255']]);
        $this->mail->close($mail, $data['closing_note']);

        return back()->with('status', __('Mail closed.'));
    }

    public function dispatch(Request $request, MailItem $mail): RedirectResponse
    {
        abort_unless($request->user()->hasAbility('mail.register'), 403);
        $this->mail->dispatch($mail, $request->user());

        return back()->with('status', __('Outgoing mail registered under number :n.', ['n' => $mail->number]))->with('norm', 'mail');
    }

    public function attachment(Request $request, MailItem $mail): StreamedResponse
    {
        $this->authorizeView($request->user(), $mail);
        abort_unless($mail->attachment_path && DocumentCapture::disk()->exists($mail->attachment_path), 404);
        $this->audit->record('mail.attachment_downloaded', $mail, ['sha256' => $mail->attachment_sha256], $mail->label());

        return DocumentCapture::disk()->download($mail->attachment_path, $mail->attachment_name);
    }

    public function view(Request $request, MailItem $mail): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeView($request->user(), $mail);
        abort_unless($mail->attachment_path && DocumentCapture::disk()->exists($mail->attachment_path), 404);
        $this->audit->record('mail.attachment_viewed', $mail, [], $mail->label());

        return \App\Support\Preview::response($mail->attachment_path, $mail->attachment_name);
    }

    /** The register itself, to print: one line per mail, in number order. */
    public function register(Request $request): View
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'direction' => ['nullable', Rule::in(['in', 'out'])]]);
        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        $direction = $data['direction'] ?? 'in';
        $items = MailItem::query()->visibleTo($request->user())->where('direction', $direction)->whereNotNull('number')
            ->whereDate('registered_at', '>=', $from)->whereDate('registered_at', '<=', $to)
            ->with('orgUnit', 'folder')->orderBy('year')->orderBy('serial')->get();

        return view('mail.register', compact('items', 'from', 'to', 'direction'));
    }

    private function canHandle(User $user, MailItem $mail): bool
    {
        if ($user->hasRole('observer', 'auditor') && ! $user->hasAbility('mail.register')) {
            return false;
        }
        if ($user->hasAbility('mail.register') || $mail->assigned_to === $user->id || $mail->created_by === $user->id) {
            return true;
        }
        $units = $user->visibleUnitIds();

        return $units === null || in_array($mail->org_unit_id, $units, true);
    }

    private function authorizeView(User $user, MailItem $mail): void
    {
        abort_unless(MailItem::query()->visibleTo($user)->whereKey($mail->id)->exists(), 403);
    }

    private function authorizeHandle(User $user, MailItem $mail): void
    {
        $this->authorizeView($user, $mail);
        abort_unless($this->canHandle($user, $mail), 403);
    }
}
