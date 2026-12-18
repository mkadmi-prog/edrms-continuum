<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Heading of the classification scheme, at any depth. Common headings come
 * from a national scheme (e.g. NRAA 1000-4000) and keep their code; specific
 * headings are created by the organisation (e.g. from 5000).
 */
class ClassificationNode extends Model
{
    use HasLocalizedName;

    public const COMMON = 'common';

    public const SPECIFIC = 'specific';

    protected $attributes = ['depth' => 1, 'origin' => self::SPECIFIC, 'confidentiality' => 1];

    protected $fillable = [
        'parent_id', 'code', 'depth', 'origin', 'title_en', 'title_fr', 'title_ar',
        'description', 'scope_note', 'org_unit_id', 'confidentiality', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'confidentiality' => 'integer', 'depth' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (ClassificationNode $node) {
            if (! $node->sort_order) {
                $node->sort_order = self::sortKeyFor((string) $node->code);
            }
        });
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

    public function retentionRule(): HasOne
    {
        return $this->hasOne(RetentionRule::class);
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function isCommon(): bool
    {
        return $this->origin === self::COMMON;
    }

    public function title(): string
    {
        return $this->localized('title');
    }

    public function label(): string
    {
        return $this->code.' · '.$this->title();
    }

    public function levelName(): string
    {
        return ClassificationLevel::nameFor($this->depth);
    }

    /**
     * Folders go to an open heading whose level accepts folders and that has
     * no open sub-heading (folders are filed at the lowest level).
     */
    public function acceptsFolders(?bool $hasOpenChildren = null): bool
    {
        if ($this->isClosed() || ! ClassificationLevel::acceptsFolders($this->depth)) {
            return false;
        }
        $hasOpenChildren ??= $this->children()->whereNull('closed_at')->exists();

        return ! $hasOpenChildren;
    }

    /** The rule of this heading or, failing that, of the nearest ancestor. */
    public function effectiveRule(): ?RetentionRule
    {
        $node = $this;
        $guard = 0;
        while ($node && $guard++ < 20) {
            if ($node->retentionRule) {
                return $node->retentionRule;
            }
            $node = $node->parent;
        }

        return null;
    }

    /**
     * The nominative list under this heading: the names (lowest open
     * headings) a document filed here can take. A heading with no
     * sub-heading is its own single name.
     *
     * @return \Illuminate\Support\Collection<int, ClassificationNode>
     */
    public function nominalList(): \Illuminate\Support\Collection
    {
        $ids = $this->branchIds();
        $nodes = static::query()->whereIn('id', $ids)->whereNull('closed_at')->get();
        $parents = $nodes->pluck('parent_id')->filter()->flip();
        $leaves = $nodes->filter(fn ($n) => ! isset($parents[$n->id]));

        return $leaves->sortBy('sort_order')->values();
    }

    /** Ids of this heading and of all headings below it. */
    public function branchIds(): array
    {
        $all = static::query()->pluck('parent_id', 'id');
        $ids = [$this->id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($all as $id => $parent) {
                if ((int) $parent === $ids[$i]) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * Proposes the next free code under this heading (or at the top level).
     * NRAA profile: 5000 -> 5100 -> 5110 -> 5111 -> 1/5111.
     * Generic profile: PARENT.01, PARENT.02...
     */
    public static function suggestCode(?self $parent): string
    {
        $profile = Setting::get('classification_profile', 'generic');
        $siblings = static::query()->where('parent_id', $parent?->id)->pluck('code')->all();

        if ($profile === 'nraa') {
            if (! $parent) {
                $start = (int) config('edrms.classification_profiles.nraa.specific_start', 5000);
                $max = collect($siblings)->filter(fn ($c) => ctype_digit($c))->map(fn ($c) => (int) $c)->max();

                return (string) max($start, $max ? (int) (floor($max / 1000) * 1000 + 1000) : $start);
            }
            if (ctype_digit($parent->code) && strlen($parent->code) === 4) {
                $step = match (true) {
                    str_ends_with($parent->code, '000') => 100,
                    str_ends_with($parent->code, '00') => 10,
                    str_ends_with($parent->code, '0') => 1,
                    default => 0,
                };
                if ($step) {
                    $base = (int) $parent->code;
                    for ($k = 1; $k <= 9; $k++) {
                        $candidate = (string) ($base + $k * $step);
                        if (! in_array($candidate, $siblings, true) && ! static::query()->where('code', $candidate)->exists()) {
                            return $candidate;
                        }
                    }
                }
            }
            for ($k = 1; $k < 1000; $k++) {
                $candidate = $k.'/'.$parent->code;
                if (! static::query()->where('code', $candidate)->exists()) {
                    return $candidate;
                }
            }
        }

        if (! $parent) {
            return '';
        }
        for ($k = 1; $k < 1000; $k++) {
            $candidate = $parent->code.'.'.str_pad((string) $k, 2, '0', STR_PAD_LEFT);
            if (! static::query()->where('code', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $parent->code.'.';
    }

    /** @return array<int, array{node: self, depth: int, has_children: bool, has_open_children: bool}> */
    public static function tree(bool $includeClosed = true, ?array $onlyIds = null): array
    {
        $query = static::query()->with(['orgUnit', 'retentionRule'])->orderBy('sort_order')->orderBy('code');
        $nodes = $query->get();
        $byParent = $nodes->groupBy(fn ($n) => (int) $n->parent_id);
        $out = [];
        $walk = function (int $parentId, int $depth) use (&$walk, &$out, $byParent, $includeClosed, $onlyIds) {
            foreach ($byParent->get($parentId, collect()) as $node) {
                if (! $includeClosed && $node->isClosed()) {
                    continue;
                }
                $children = $byParent->get($node->id, collect());
                if ($onlyIds === null || in_array($node->id, $onlyIds, true)) {
                    $out[] = [
                        'node' => $node, 'depth' => $depth,
                        'has_children' => $children->isNotEmpty(),
                        'has_open_children' => $children->contains(fn ($c) => ! $c->isClosed()),
                    ];
                }
                $walk($node->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /** Numeric-aware sort key: 1000 < 1100 < 1110 < 1111 < 1/1111 < 2/1111 < 1112. */
    public static function sortKeyFor(string $code): int
    {
        if (preg_match('/^(\d+)\/(\d{4})$/', $code, $m)) {
            return (int) $m[2] * 1000 + (int) $m[1];
        }
        if (ctype_digit($code)) {
            return (int) $code * 1000;
        }

        return 0;
    }
}
