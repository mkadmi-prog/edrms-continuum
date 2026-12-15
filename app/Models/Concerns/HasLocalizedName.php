<?php

namespace App\Models\Concerns;

/**
 * Returns the name (or title) in the interface language, falling back to English, then Arabic, then French.
 */
trait HasLocalizedName
{
    public function localized(string $base = 'name'): string
    {
        $locale = app()->getLocale();
        $value = $this->{$base.'_'.$locale} ?? null;

        if ($value) {
            return $value;
        }
        foreach (['en', 'ar', 'fr'] as $fallback) {
            if ($v = $this->{$base.'_'.$fallback} ?? null) {
                return $v;
            }
        }

        return '';
    }
}
