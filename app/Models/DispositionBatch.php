<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A destruction list or a transfer list: proposed, approved by another
 * person (with the authorisation of the archives authority), then executed.
 */
class DispositionBatch extends Model
{
    public const DESTRUCTION = 'destruction';

    public const TRANSFER = 'transfer';

    public const STATUSES = ['draft', 'submitted', 'approved', 'executed', 'cancelled'];

    protected $fillable = ['reference', 'type', 'status', 'justification', 'created_by'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'approved_at' => 'datetime', 'executed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(DispositionItem::class, 'disposition_batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    /** The disposition codes a folder must carry to enter this list. */
    public function acceptedActions(): array
    {
        return $this->type === self::DESTRUCTION
            ? [RetentionRule::DESTROY, RetentionRule::REVIEW]
            : [RetentionRule::PERMANENT, RetentionRule::REVIEW];
    }

    public function typeLabel(): string
    {
        return $this->type === self::DESTRUCTION ? __('Destruction list') : __('Transfer to the archives authority');
    }

    public static function nextReference(string $type): string
    {
        $prefix = ($type === self::DESTRUCTION ? 'DES' : 'TRF').'-'.now()->format('Y').'-';
        $last = static::query()->where('reference', 'like', $prefix.'%')->max('reference');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 3, '0', STR_PAD_LEFT);
    }
}
