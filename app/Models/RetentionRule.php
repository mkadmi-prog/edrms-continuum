<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Rule of the retention schedule (ISO 15489-1, disposition authority;
 * MoReq2010, disposal schedule). Active period (current, فترة جارية), then
 * semi-active period (intermediate, فترة وسيطة), then final disposition:
 * permanent (ح.د), review/selection (إن) or destruction (إت).
 *
 * The active period starts at the closure of the folder (trigger "closure")
 * or at an event recorded on the folder (trigger "event"), such as the end of
 * a contract or of an employee's service.
 */
class RetentionRule extends Model
{
    public const PERMANENT = 'permanent';

    public const REVIEW = 'review';

    public const DESTROY = 'destroy';

    protected $attributes = ['active_trigger' => 'closure', 'origin' => 'specific', 'primary_copy' => true, 'secondary_copy' => false];

    protected $fillable = [
        'rule_number', 'classification_node_id', 'origin', 'responsible_unit', 'org_unit_id',
        'primary_copy', 'secondary_copy', 'active_years', 'active_trigger', 'active_event',
        'semi_active_years', 'semi_active_event', 'final_disposition', 'notes', 'legal_basis', 'source',
    ];

    protected function casts(): array
    {
        return [
            'primary_copy' => 'boolean', 'secondary_copy' => 'boolean',
            'active_years' => 'integer', 'semi_active_years' => 'integer',
        ];
    }

    public function heading(): BelongsTo
    {
        return $this->belongsTo(ClassificationNode::class, 'classification_node_id');
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function isEventBased(): bool
    {
        return $this->active_trigger === 'event';
    }

    public function dispositionLabel(): string
    {
        $d = config('edrms.dispositions.'.$this->final_disposition);
        if (! $d) {
            return (string) $this->final_disposition;
        }
        $locale = app()->getLocale();

        return ($d[$locale] ?? $d['en']).' ('.$d['abbr'].')';
    }

    public static function dispositionAbbr(?string $code): string
    {
        return config("edrms.dispositions.$code.abbr", (string) $code);
    }

    /** Human summary, e.g. "1 + 10 years, then Destruction (إت)". */
    public function summary(): string
    {
        $active = $this->active_years !== null ? $this->active_years : '?';
        $semi = $this->semi_active_years ?? 0;

        return trans_choice(':a + :s year|:a + :s years', (int) $semi, ['a' => $active, 's' => $semi]).' → '.$this->dispositionLabel();
    }

    /**
     * Dates of a folder under this rule.
     *
     * @return array{start: ?Carbon, active_until: ?Carbon, due_on: ?Carbon}
     */
    public function datesFor(Folder $folder): array
    {
        $start = $this->isEventBased() ? $folder->trigger_event_on : $folder->closed_on;
        if (! $start) {
            return ['start' => null, 'active_until' => null, 'due_on' => null];
        }
        $start = Carbon::parse($start)->startOfDay();
        $activeUntil = $start->copy()->addYears((int) ($this->active_years ?? 0));
        $due = $activeUntil->copy()->addYears((int) ($this->semi_active_years ?? 0));

        return ['start' => $start, 'active_until' => $activeUntil, 'due_on' => $due];
    }
}
