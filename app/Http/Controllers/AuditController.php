<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M9 Audit trail: consultation, export and verification of the hash chain.
 * There is deliberately no route to edit or delete an event.
 */
class AuditController extends Controller
{
    public function __construct(private AuditTrail $audit) {}

    public function index(Request $request): View
    {
        return view('audit.index', [
            'events' => $this->filtered($request)->orderByDesc('id')->paginate(50)->withQueryString(),
            'actions' => AuditEvent::query()->distinct()->orderBy('action')->pluck('action'),
            'total' => AuditEvent::query()->count(),
            'mine' => false,
        ]);
    }

    /** Students follow their own actions. */
    public function mine(Request $request): View
    {
        return view('audit.index', [
            'events' => AuditEvent::query()->where('user_id', $request->user()->id)->orderByDesc('id')->paginate(50),
            'actions' => collect(),
            'total' => null,
            'mine' => true,
        ]);
    }

    public function verify(): RedirectResponse
    {
        $result = $this->audit->verify();
        $this->audit->record('audit.verified', null, $result, 'Audit trail');

        return back()
            ->with($result['ok'] ? 'status' : 'error', $result['ok']
                ? __('Audit trail intact: :n events checked, the SHA-256 chain is unbroken.', ['n' => $result['checked']])
                : __('Audit trail BROKEN at event #:id (:reason). Every later event is unproven.', ['id' => $result['broken_at'], 'reason' => $result['reason']]))
            ->with('norm', 'audit');
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->orderBy('id');
        $this->audit->record('audit.exported', null, $request->only(['action', 'user', 'from', 'to']), 'Audit trail');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'occurred_at', 'user', 'action', 'object_type', 'object_id', 'object', 'details', 'ip', 'previous_hash', 'hash']);
            foreach ($query->cursor() as $e) {
                fputcsv($out, [
                    $e->id, $e->getRawOriginal('occurred_at'), $e->user_name, $e->action, $e->object_type, $e->object_id,
                    $e->object_label, $e->details ? json_encode($e->details, JSON_UNESCAPED_UNICODE) : '', $e->ip_address,
                    $e->previous_hash, $e->hash,
                ]);
            }
            fclose($out);
        }, 'audit-trail.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request): Builder
    {
        return AuditEvent::query()
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->input('action')))
            ->when($request->filled('user'), fn ($q) => $q->where('user_name', 'like', '%'.$request->input('user').'%'))
            ->when($request->filled('object'), fn ($q) => $q->where('object_label', 'like', '%'.$request->input('object').'%'))
            ->when($request->filled('from'), fn ($q) => $q->where('occurred_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('occurred_at', '<=', $request->date('to')->endOfDay()));
    }
}
