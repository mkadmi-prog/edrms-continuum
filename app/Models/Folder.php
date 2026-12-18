<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model
{
    protected $fillable = [
        'reference', 'title', 'description', 'classification_node_id', 'org_unit_id',
        'confidentiality', 'opened_by', 'opened_on', 'trigger_event_on',
    ];

    /** Lifecycle stages (ISO 15489-1 / continuum: current, semi-current, disposition). */
    public const STAGES = ['active', 'semi_active', 'due', 'awaiting_event', 'unscheduled', 'destroyed', 'transferred'];

    protected function casts(): array
    {
        return [
            'opened_on' => 'date', 'closed_on' => 'date', 'confidentiality' => 'integer',
            'trigger_event_on' => 'date', 'active_until' => 'date', 'semi_active_on' => 'date', 'disposition_due_on' => 'date',
            'disposed_at' => 'datetime',
        ];
    }

    public function classification(): BelongsTo
    {
        return $this->belongsTo(ClassificationNode::class, 'classification_node_id');
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function holds(): BelongsToMany
    {
        return $this->belongsToMany(LegalHold::class);
    }

    public function isOnHold(): bool
    {
        return $this->holds()->whereNull('released_at')->exists();
    }

    public function isDisposed(): bool
    {
        return $this->disposition_status !== null;
    }

    public function stage(): string
    {
        if ($this->disposition_status) {
            return $this->disposition_status;
        }
        if (! $this->disposition_action) {
            return 'unscheduled';
        }
        if (! $this->disposition_due_on) {
            // A closed folder without dates waits for the event that starts its retention.
            return $this->isClosed() ? 'awaiting_event' : 'active';
        }
        if (! $this->isClosed()) {
            return 'active';
        }
        $today = now()->startOfDay();
        if ($this->semi_active_on) {
            // Transferred to intermediate storage: semi-active until disposition is due.
            return $today->lt($this->disposition_due_on) ? 'semi_active' : 'due';
        }
        if ($this->active_until && $today->lt($this->active_until)) {
            return 'active';
        }

        return $today->lt($this->disposition_due_on) ? 'semi_active' : 'due';
    }

    public function semiActiveBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'semi_active_by');
    }

    /** A closed folder still kept in the office, not yet transferred to intermediate storage. */
    public function canGoSemiActive(): bool
    {
        return $this->isClosed() && ! $this->isDisposed() && $this->semi_active_on === null
            && $this->disposition_action !== null;
    }

    /** Closed folders whose active period is over and that are still in the offices. */
    public function scopeDueForSemiActive(Builder $query): Builder
    {
        return $query->whereNull('disposition_status')->whereNotNull('closed_on')->whereNull('semi_active_on')
            ->whereNotNull('active_until')->whereDate('active_until', '<=', now()->toDateString())
            ->where(fn ($q) => $q->whereNull('disposition_due_on')->orWhereDate('disposition_due_on', '>', now()->toDateString()));
    }

    public function isClosed(): bool
    {
        return $this->closed_on !== null;
    }

    public function label(): string
    {
        return $this->reference.' · '.$this->title;
    }

    /** Folders the user is allowed to see (unit scope and clearance). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $units = $user->visibleUnitIds();
        if ($units !== null) {
            $query->whereIn('org_unit_id', $units);
        }

        return $query->where('confidentiality', '<=', $user->clearance);
    }

    /** Closed folders whose retention has expired and that are not yet disposed of. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->whereNull('disposition_status')->whereNotNull('closed_on')
            ->whereNotNull('disposition_due_on')->whereDate('disposition_due_on', '<=', now()->toDateString());
    }
}
