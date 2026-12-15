<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * An entry of the mail register (البريد الوارد والصادر). Incoming mail is
 * registered by the mail office, routed to the unit in charge, handled,
 * answered or closed, and filed in a folder; outgoing mail receives its
 * number when the mail office dispatches it (NRAA procedures guide, 3.1.3).
 */
class MailItem extends Model
{
    public const IN = 'in';

    public const OUT = 'out';

    public const IN_STATUSES = ['registered', 'assigned', 'in_progress', 'answered', 'closed'];

    public const OUT_STATUSES = ['pending', 'sent', 'cancelled'];

    protected $fillable = [
        'direction', 'status', 'channel', 'correspondent', 'correspondent_reference', 'letter_date',
        'received_on', 'sent_on', 'subject', 'summary', 'confidentiality', 'priority', 'due_on',
        'org_unit_id', 'assigned_to', 'classification_node_id', 'folder_id', 'document_id', 'reply_to_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'letter_date' => 'date', 'received_on' => 'date', 'sent_on' => 'date', 'due_on' => 'date',
            'registered_at' => 'datetime', 'closed_at' => 'datetime', 'confidentiality' => 'integer',
        ];
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function heading(): BelongsTo
    {
        return $this->belongsTo(ClassificationNode::class, 'classification_node_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(MailItem::class, 'reply_to_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(MailItem::class, 'reply_to_id');
    }

    public function routings(): HasMany
    {
        return $this->hasMany(MailRouting::class)->orderBy('id');
    }

    public function isIncoming(): bool
    {
        return $this->direction === self::IN;
    }

    public function isOpen(): bool
    {
        return $this->isIncoming() ? in_array($this->status, ['registered', 'assigned', 'in_progress'], true) : $this->status === 'pending';
    }

    public function isOverdue(): bool
    {
        return $this->isIncoming() && $this->isOpen() && $this->due_on && $this->due_on->lt(now()->startOfDay());
    }

    public function label(): string
    {
        return ($this->number ?? '—').' · '.$this->subject;
    }

    /** Mail the user may see: the whole register for the mail office, otherwise the mail of his or her units. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $query->where('confidentiality', '<=', $user->clearance);
        if ($user->hasAbility('mail.view_all')) {
            return $query;
        }
        $units = $user->visibleUnitIds();

        return $query->where(function (Builder $q) use ($user, $units) {
            $q->where('assigned_to', $user->id)->orWhere('created_by', $user->id);
            if ($units === null) {
                $q->orWhereNotNull('id');
            } elseif ($units) {
                $q->orWhereIn('org_unit_id', $units);
            }
        });
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('direction', self::IN)->whereIn('status', ['registered', 'assigned', 'in_progress'])
            ->whereNotNull('due_on')->whereDate('due_on', '<', now()->toDateString());
    }

    /** Gives the next number of the year: IN-2026-00001, OUT-2026-00001. */
    public function assignNumber(): void
    {
        $year = (int) now()->format('Y');
        $serial = (int) DB::table('mail_items')->where('direction', $this->direction)->where('year', $year)->lockForUpdate()->max('serial') + 1;
        $this->forceFill([
            'year' => $year, 'serial' => $serial,
            'number' => strtoupper($this->direction).'-'.$year.'-'.str_pad((string) $serial, 5, '0', STR_PAD_LEFT),
            'registered_at' => now(), 'registered_by' => auth()->id(),
        ]);
    }

    public static function channelLabel(?string $channel): string
    {
        return match ($channel) {
            'post' => __('Post'),
            'email' => __('Email'),
            'hand' => __('By hand'),
            'fax' => __('Fax'),
            'portal' => __('Electronic portal'),
            'internal' => __('Internal mail'),
            default => (string) $channel,
        };
    }

    public static function instructionLabel(?string $instruction): string
    {
        return match ($instruction) {
            'action' => __('For action'),
            'reply' => __('For reply'),
            'opinion' => __('For opinion'),
            'information' => __('For information'),
            default => (string) $instruction,
        };
    }

    public static function defaultDueOn(string $priority, $from = null): string
    {
        $days = config("edrms.mail.priorities.$priority", 14);

        return ($from ? \Illuminate\Support\Carbon::parse($from) : now())->copy()->addDays($days)->toDateString();
    }
}
