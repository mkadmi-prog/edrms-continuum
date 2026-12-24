<?php

namespace App\Providers;

use App\Contracts\ClassificationAssistant;
use App\Contracts\OcrEngine;
use App\Contracts\SearchEngine;
use App\Models\User;
use App\Services\Assistant\LocalAssistant;
use App\Services\Ocr\NullOcrEngine;
use App\Services\Search\DatabaseSearchEngine;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Pluggable engines. To add a driver (e.g. Tesseract OCR, Meilisearch),
     * write a class implementing the contract and add it to these maps.
     */
    public const SEARCH_DRIVERS = [
        'database' => DatabaseSearchEngine::class,
    ];

    public const OCR_DRIVERS = [
        'none' => NullOcrEngine::class,
    ];

    public const ASSISTANT_DRIVERS = [
        'local' => LocalAssistant::class,
    ];

    public function register(): void
    {
        $this->app->singleton(ClassificationAssistant::class, function ($app) {
            $driver = config('edrms.drivers.assistant');

            return $app->make(self::ASSISTANT_DRIVERS[$driver] ?? throw new InvalidArgumentException("Unknown assistant driver [$driver]."));
        });

        $this->app->singleton(SearchEngine::class, function ($app) {
            $driver = config('edrms.drivers.search');

            return $app->make(self::SEARCH_DRIVERS[$driver] ?? throw new InvalidArgumentException("Unknown search driver [$driver]."));
        });

        $this->app->singleton(OcrEngine::class, function ($app) {
            $driver = config('edrms.drivers.ocr');

            return $app->make(self::OCR_DRIVERS[$driver] ?? throw new InvalidArgumentException("Unknown OCR driver [$driver]."));
        });
    }

    public function boot(): void
    {
        if (env('EDRMS_LOG_MISSING_TRANSLATIONS')) {
            app('translator')->handleMissingKeysUsing(function ($key, $replace, $locale) {
                if (in_array($locale, ['fr', 'ar'], true) && ! str_contains($key, '.')) {
                    file_put_contents(storage_path('logs/missing-'.$locale.'.txt'), $key."\n", FILE_APPEND);
                }

                return $key;
            });
        }

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Each ability of config/edrms.php becomes a gate.
        foreach (array_keys(config('edrms.abilities')) as $ability) {
            Gate::define($ability, fn (User $user) => $user->is_active && $user->hasAbility($ability));
        }

        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');
    }
}
