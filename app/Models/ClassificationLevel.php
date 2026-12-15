<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Name of each level of the classification scheme. The scheme may be deeper
 * than the named levels: deeper levels are called "Level n" and accept folders.
 */
class ClassificationLevel extends Model
{
    use Concerns\HasLocalizedName;

    protected $primaryKey = 'depth';

    public $incrementing = false;

    protected $fillable = ['depth', 'name_en', 'name_fr', 'name_ar', 'accepts_folders'];

    protected function casts(): array
    {
        return ['accepts_folders' => 'boolean', 'depth' => 'integer'];
    }

    /** @var array<int, self>|null */
    private static ?array $cache = null;

    /** @return array<int, self> */
    public static function all_(): array
    {
        if (self::$cache === null) {
            self::$cache = Schema::hasTable('classification_levels')
                ? static::query()->orderBy('depth')->get()->keyBy('depth')->all()
                : [];
        }

        return self::$cache;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function nameFor(int $depth): string
    {
        $level = self::all_()[$depth] ?? null;

        return $level ? $level->localized('name') : __('Level :n', ['n' => $depth]);
    }

    public static function acceptsFolders(int $depth): bool
    {
        $level = self::all_()[$depth] ?? null;

        return $level ? $level->accepts_folders : true;
    }

    /** Replaces the level names by those of a profile from config/edrms.php. */
    public static function applyProfile(string $profile): void
    {
        $levels = config("edrms.classification_profiles.$profile.levels", []);
        static::query()->delete();
        foreach ($levels as $depth => $l) {
            static::query()->create([
                'depth' => $depth, 'name_en' => $l['en'], 'name_fr' => $l['fr'], 'name_ar' => $l['ar'],
                'accepts_folders' => $l['folders'],
            ]);
        }
        Setting::put('classification_profile', $profile);
        Setting::put('folder_reference_pattern', config("edrms.classification_profiles.$profile.reference_pattern"));
        self::flush();
    }
}
