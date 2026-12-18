<?php

namespace App\Models;

use App\Exceptions\RecordLockedException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    public const DRAFT = 'draft';

    public const RECORD = 'record';

    /** Content destroyed under an approved disposition; the metadata stub remains. */
    public const DESTROYED = 'destroyed';

    protected $attributes = ['status' => self::DRAFT];

    protected $fillable = [
        'uuid', 'identifier', 'title', 'description', 'folder_id', 'classification_node_id', 'document_type_id',
        'org_unit_id', 'created_by', 'author', 'document_date', 'language', 'keywords',
        'confidentiality', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'document_date' => 'date',
            'declared_at' => 'datetime',
            'confidentiality' => 'integer',
        ];
    }

    /**
     * The record protection is enforced here, at the lowest level:
     * once declared, a record can be neither modified nor deleted.
     */
    protected static function booted(): void
    {
        static::updating(function (Document $document) {
            if (in_array($document->getOriginal('status'), [self::RECORD, self::DESTROYED], true)) {
                throw new RecordLockedException;
            }
        });

        static::deleting(function (Document $document) {
            if (in_array($document->getOriginal('status'), [self::RECORD, self::DESTROYED], true)) {
                throw new RecordLockedException;
            }
        });
    }

    /** The name chosen from the nominative list of the classification scheme. */
    public function nominal(): BelongsTo
    {
        return $this->belongsTo(ClassificationNode::class, 'classification_node_id');
    }

    /** Classification of the document: its own name in the list, or failing that its folder's heading. */
    public function heading(): ?ClassificationNode
    {
        return $this->nominal ?? $this->folder?->classification;
    }

    /** Retention rule that governs the document (its own heading's, else the folder's). */
    public function effectiveRule(): ?RetentionRule
    {
        return $this->heading()?->effectiveRule() ?? $this->folder?->classification?->effectiveRule();
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function declarer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declared_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->ofMany('version', 'max');
    }

    public function isRecord(): bool
    {
        return $this->status === self::RECORD;
    }

    public function workflows(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkflowInstance::class)->latest('id');
    }

    public function hasRunningWorkflow(): bool
    {
        return $this->workflows()->where('status', 'running')->exists();
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isDestroyed(): bool
    {
        return $this->status === self::DESTROYED;
    }

    public function label(): string
    {
        return $this->identifier.' · '.$this->title;
    }

    /** Documents the user is allowed to see (unit scope and clearance). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $units = $user->visibleUnitIds();
        if ($units !== null) {
            $query->whereIn('org_unit_id', $units);
        }

        return $query->where('confidentiality', '<=', $user->clearance);
    }
}
