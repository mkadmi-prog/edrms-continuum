<?php

namespace App\Models\Concerns;

/**
 * Returns the name (or title) in the interface language, falling back to English.
 */
trait HasLocalizedName
{
    public function localized(string $base = 'name'): string
    {
        $locale = app()->getLocale();
        $value = $this->{$base.'_'.$locale} ?? null;

        return $value ?: (string) $this->{$base.'_en'};
    }
}
