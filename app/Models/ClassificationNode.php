<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassificationNode extends Model
{
    use HasLocalizedName;

    public const LEVELS = ['function', 'activity', 'transaction'];

    protected $fillable = [
        'parent_id', 'code', 'level', 'title_en', 'title_fr', 'title_ar',
        'description', 'scope_note', 'org_unit_id', 'confidentiality', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'confidentiality' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(ClassificationNode::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(ClassificationNode::class, 'parent_id')->orderBy('sort_order')->orderBy('code');
    }

    public function orgUnit(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class);
    }

    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function title(): string
    {
        return $this->localized('title');
    }

    public function label(): string
    {
        return $this->code.' · '.$this->title();
    }

    /** The level a child of this node must have. */
    public function childLevel(): ?string
    {
        $i = array_search($this->level, self::LEVELS, true);

        return self::LEVELS[$i + 1] ?? null;
    }

    /** Folders may only be attached to the lowest levels (activity or transaction). */
    public function acceptsFolders(): bool
    {
        return ! $this->isClosed() && $this->level !== 'function';
    }

    /** @return array<int, array{node: self, depth: int}> */
    public static function tree(bool $includeClosed = true): array
    {
        $query = static::query()->with(['orgUnit', 'parent'])->orderBy('sort_order')->orderBy('code');
        if (! $includeClosed) {
            $query->whereNull('closed_at');
        }
        $nodes = $query->get();
        $byParent = $nodes->groupBy(fn ($n) => (int) $n->parent_id);
        $out = [];
        $walk = function (int $parentId, int $depth) use (&$walk, &$out, $byParent) {
            foreach ($byParent->get($parentId, collect()) as $node) {
                $out[] = ['node' => $node, 'depth' => $depth];
                $walk($node->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }
}
