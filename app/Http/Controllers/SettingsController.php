<?php

namespace App\Http\Controllers;

use App\Contracts\OcrEngine;
use App\Contracts\SearchEngine;
use App\Models\AuditEvent;
use App\Models\DocumentVersion;
use App\Models\Setting;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(SearchEngine $search, OcrEngine $ocr): View
    {
        return view('settings.edit', [
            'organisation' => Setting::get('organisation_name'),
            'pedagogical' => Setting::flag('pedagogical_mode'),
            'demo' => Setting::flag('demo_mode'),
            'learning' => Setting::flag('assistant_learning'),
            'drivers' => ['search' => $search->name(), 'ocr' => $ocr->name(), 'assistant' => app(\App\Contracts\ClassificationAssistant::class)->name(), 'storage' => config('edrms.storage_disk')],
            'usage' => [
                'files' => DocumentVersion::query()->count(),
                'bytes' => (int) DocumentVersion::query()->sum('size'),
                'events' => AuditEvent::query()->count(),
                'database' => $this->databaseSize(),
            ],
            'modules' => config('edrms.modules'),
        ]);
    }

    public function update(Request $request, AuditTrail $audit): RedirectResponse
    {
        $data = $request->validate(['organisation_name' => ['required', 'string', 'max:255']]);
        $new = [
            'organisation_name' => $data['organisation_name'],
            'pedagogical_mode' => $request->boolean('pedagogical_mode') ? '1' : '0',
            'demo_mode' => $request->boolean('demo_mode') ? '1' : '0',
            'assistant_learning' => $request->boolean('assistant_learning') ? '1' : '0',
        ];
        $changes = [];
        foreach ($new as $key => $value) {
            if (Setting::get($key) !== $value) {
                $changes[$key] = $value;
            }
            Setting::put($key, $value);
        }
        $audit->record('settings.updated', null, $changes, 'Settings');

        return back()->with('status', __('Settings saved.'));
    }

    /** Approximate size of the database in MB (MySQL), to watch the hosting quota. */
    private function databaseSize(): ?float
    {
        try {
            if (DB::getDriverName() === 'mysql') {
                $bytes = DB::selectOne('SELECT SUM(data_length + index_length) AS s FROM information_schema.tables WHERE table_schema = DATABASE()')->s;

                return round($bytes / 1048576, 1);
            }
            if (DB::getDriverName() === 'sqlite') {
                $path = DB::connection()->getDatabaseName();

                return is_file($path) ? round(filesize($path) / 1048576, 1) : null;
            }
        } catch (\Throwable) {
        }

        return null;
    }
}
