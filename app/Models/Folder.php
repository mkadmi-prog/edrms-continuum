<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model
{
    protected $fillable = [
        'reference', 'title', 'description', 'classification_node_id', 'org_unit_id',
        'confidentiality', 'opened_by', 'opened_on',
    ];

    protected function casts(): array
    {
        return ['opened_on' => 'date', 'closed_on' => 'date', 'confidentiality' => 'integer'];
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
}
