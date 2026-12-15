<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Every text of the interface written as __('...') must exist in the French
 * and Arabic translation files, with the same :placeholders.
 */
class TranslationTest extends TestCase
{
    public function test_every_interface_string_is_translated(): void
    {
        $files = array_merge(
            glob(resource_path('views/*.blade.php')),
            glob(resource_path('views/*/*.blade.php')),
            glob(app_path('*/*.php')),
            glob(app_path('*/*/*.php')),
            glob(app_path('*/*/*/*.php')),
        );
        $keys = [];
        foreach ($files as $file) {
            preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:\\\\'|[^'])*)'/", file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $keys[str_replace("\\'", "'", $key)] = basename($file);
            }
        }
        $this->assertGreaterThan(400, count($keys));

        foreach (['fr', 'ar'] as $locale) {
            $translations = json_decode(file_get_contents(lang_path("$locale.json")), true, 512, JSON_THROW_ON_ERROR);
            $missing = array_diff_key($keys, $translations);
            $this->assertSame([], $missing, "Missing $locale translations");
            foreach (array_keys($keys) as $key) {
                preg_match_all('/:[a-z]+/', $key, $a);
                preg_match_all('/:[a-z]+/', $translations[$key], $b);
                sort($a[0]);
                sort($b[0]);
                $this->assertSame($a[0], $b[0], "Placeholders differ in $locale for: $key");
            }
        }
    }
}
