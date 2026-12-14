<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrgUnit extends Model
{
    use HasLocalizedName;

    protected $fillable = [
        'code', 'name_en', 'name_fr', 'name_ar', 'parent_id',
        'head_user_id', 'description', 'dissolved_on',
    ];

    protected function casts(): array
    {
        return ['dissolved_on' => 'date'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(OrgUnit::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(OrgUnit::class, 'parent_id')->orderBy('code');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isDissolved(): bool
    {
        return $this->dissolved_on !== null;
    }

    public function label(): string
    {
        return $this->code.' · '.$this->localized();
    }

    /** The unit itself and all its descendants. */
    public static function descendantIdsOf(int $id): array
    {
        $all = static::query()->pluck('parent_id', 'id');
        $result = [$id];
        $queue = [$id];
        while ($queue) {
            $current = array_shift($queue);
            foreach ($all as $childId => $parentId) {
                if ((int) $parentId === $current && ! in_array($childId, $result, true)) {
                    $result[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $result;
    }

    /** Flat list ordered as a tree, each item with its depth. */
    public static function tree(): array
    {
        $units = static::query()->orderBy('code')->get();
        $byParent = $units->groupBy(fn ($u) => (int) $u->parent_id);
        $out = [];
        $walk = function (int $parentId, int $depth) use (&$walk, &$out, $byParent) {
            foreach ($byParent->get($parentId, collect()) as $unit) {
                $out[] = ['unit' => $unit, 'depth' => $depth];
                $walk($unit->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }
}
