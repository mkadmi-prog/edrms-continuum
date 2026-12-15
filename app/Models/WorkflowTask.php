<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowTask extends Model
{
    protected $fillable = ['workflow_instance_id', 'step', 'name', 'action', 'assignee_user_id', 'assignee_role', 'assignee_unit_id', 'status', 'due_on'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'due_on' => 'date'];
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class, 'workflow_instance_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function assigneeUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'assignee_unit_id');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public static function actionLabel(?string $action): string
    {
        return match ($action) {
            'review' => __('Review'),
            'approve' => __('Approval'),
            'sign' => __('Signature'),
            default => (string) $action,
        };
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** Who should act, in words. */
    public function assigneeLabel(): string
    {
        if ($this->assignee) {
            return $this->assignee->name;
        }
        $role = $this->assignee_role ? __(config('edrms.roles.'.$this->assignee_role, $this->assignee_role)) : '';

        return trim($role.($this->assigneeUnit ? ' · '.$this->assigneeUnit->code : ''));
    }

    public function canBeActedOnBy(User $user): bool
    {
        if (! $this->isPending()) {
            return false;
        }
        if ($this->assignee_user_id) {
            return $this->assignee_user_id === $user->id;
        }
        if ($this->assignee_role && ! $user->hasRole($this->assignee_role)) {
            return false;
        }

        return ! $this->assignee_unit_id || $user->org_unit_id === $this->assignee_unit_id;
    }

    /** Pending tasks the user can act on. */
    public function scopeFor(Builder $query, User $user): Builder
    {
        return $query->where('status', 'pending')->where(function (Builder $q) use ($user) {
            $q->where('assignee_user_id', $user->id)
                ->orWhere(fn (Builder $r) => $r->whereNull('assignee_user_id')->whereIn('assignee_role', $user->roleKeys() ?: ['-'])
                    ->where(fn (Builder $u) => $u->whereNull('assignee_unit_id')->orWhere('assignee_unit_id', $user->org_unit_id)));
        });
    }
}
