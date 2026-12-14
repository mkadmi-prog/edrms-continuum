<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One event of the audit trail. Events are append-only: the model refuses
 * any update or delete. Integrity is proven by the SHA-256 chain
 * (see App\Services\AuditTrail::verify()).
 */
class AuditEvent extends Model
{
    public $timestamps = false;

    /** Microsecond precision: the stored timestamp is part of the hashed content. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'occurred_at', 'user_id', 'user_name', 'action', 'object_type', 'object_id',
        'object_label', 'details', 'ip_address', 'previous_hash', 'hash',
    ];

    protected function casts(): array
    {
        return ['details' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit events are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit events are append-only.'));
    }
}
