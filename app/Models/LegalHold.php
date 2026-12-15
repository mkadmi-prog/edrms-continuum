<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Legal hold (litigation, audit, inquiry): while active, no folder it covers
 * can be destroyed or transferred, whatever its retention rule says
 * (ISO 15489-1, disposition; MoReq2010, holds).
 */
class LegalHold extends Model
{
    protected $fillable = ['reference', 'title', 'reason', 'placed_by', 'placed_at'];

    protected function casts(): array
    {
        return ['placed_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function folders(): BelongsToMany
    {
        return $this->belongsToMany(Folder::class);
    }

    public function placer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function isActive(): bool
    {
        return $this->released_at === null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('released_at');
    }

    public static function nextReference(): string
    {
        $prefix = 'HOLD-'.now()->format('Y').'-';
        $last = static::query()->where('reference', 'like', $prefix.'%')->max('reference');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 3, '0', STR_PAD_LEFT);
    }
}
