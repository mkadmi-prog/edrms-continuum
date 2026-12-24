<?php

use App\Models\DocumentVersion;
use App\Models\Setting;
use App\Services\AuditTrail;
use App\Services\DocumentCapture;
use App\Services\Retention\NraaImporter;
use App\Services\Retention\RetentionCalculator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

/*
| Maintenance commands of EDRMS-Continuum. On Plesk, add one scheduled task
| running "php artisan schedule:run" every minute (see docs/INSTALL.md).
*/

Artisan::command('edrms:verify-audit', function (AuditTrail $audit) {
    $result = $audit->verify();
    $audit->record('audit.verified', null, $result + ['by' => 'scheduler'], 'Audit trail');
    $result['ok']
        ? $this->info("Audit trail intact ({$result['checked']} events).")
        : $this->error("Audit trail broken at event #{$result['broken_at']} ({$result['reason']}).");

    return $result['ok'] ? 0 : 1;
})->purpose('Verify the SHA-256 chain of the audit trail');

Artisan::command('edrms:fixity', function (DocumentCapture $capture, AuditTrail $audit) {
    $checked = 0;
    $failed = [];
    foreach (DocumentVersion::query()->whereNull('destroyed_at')->with('document')->cursor() as $version) {
        $checked++;
        if (! $capture->checkFixity($version)) {
            $failed[] = $version->document->identifier.' v'.$version->version;
        }
    }
    $audit->record('fixity.checked_all', null, ['checked' => $checked, 'failed' => $failed], 'All files');
    $failed ? $this->error('Altered or missing: '.implode(', ', $failed)) : $this->info("$checked files intact.");

    return $failed ? 1 : 0;
})->purpose('Recompute the SHA-256 of every stored file');

Artisan::command('edrms:demo-reset {--force : Do not ask for confirmation}', function () {
    if (! config('edrms.demo')) {
        $this->error('EDRMS_DEMO is false: the demonstration cannot be reset on this installation.');

        return 1;
    }
    if (! $this->option('force') && ! $this->confirm('Erase ALL data and reload the demonstration?')) {
        return 1;
    }
    // Decisions taken with the assistant by real accounts (not the public demo ones) survive the reset.
    $kept = \Illuminate\Support\Facades\Schema::hasTable('assistant_decisions')
        ? \Illuminate\Support\Facades\DB::table('assistant_decisions as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where(fn ($q) => $q->whereNull('u.email')->orWhere('u.email', 'not like', '%@demo.edrms'))
            ->orderBy('a.id')->get(['a.*', 'u.email as owner_email'])->map(fn ($r) => (array) $r)->all()
        : [];
    Storage::disk(config('edrms.storage_disk'))->deleteDirectory('');
    foreach (Storage::disk(config('edrms.storage_disk'))->directories() as $dir) {
        Storage::disk(config('edrms.storage_disk'))->deleteDirectory($dir);
    }
    $this->call('migrate:fresh', ['--force' => true, '--seed' => true]);
    foreach ($kept as $row) {
        $row['user_id'] = $row['owner_email'] ? \App\Models\User::query()->where('email', $row['owner_email'])->value('id') : null;
        $row['document_id'] = null; // demonstration documents are recreated
        unset($row['id'], $row['owner_email']);
        \Illuminate\Support\Facades\DB::table('assistant_decisions')->insert($row);
    }
    if ($kept) {
        app(AuditTrail::class)->record('assistant.decisions_kept', null, ['rows' => count($kept), 'sha256' => hash('sha256', json_encode(array_column($kept, 'uuid')))], 'Demonstration reset');
    }
    $this->call('cache:clear');
    $this->info('Demonstration reloaded.');

    return 0;
})->purpose('Erase everything and reload the fictitious demonstration');

Artisan::command('edrms:import-nraa {--scheme-only : Import the classification scheme without the retention schedule}', function (NraaImporter $importer) {
    $result = $importer->import(! $this->option('scheme-only'));
    $this->info("NRAA common scheme loaded: {$result['headings']} headings, {$result['rules']} retention rules.");

    return 0;
})->purpose('Load the common classification scheme and retention schedule of the NRAA (Oman)');

Artisan::command('edrms:retention-refresh', function (RetentionCalculator $calculator, AuditTrail $audit) {
    $n = $calculator->refreshAll();
    $due = \App\Models\Folder::query()->due()->count();
    $audit->record('retention.refreshed', null, ['folders' => $n, 'due' => $due], 'Retention schedule');
    $this->info("$n folders recomputed, $due due for disposition.");

    return 0;
})->purpose('Recompute retention dates of all folders');

Schedule::command('edrms:retention-refresh')->dailyAt('02:15');
Schedule::command('edrms:verify-audit')->dailyAt('02:30');
Schedule::command('edrms:fixity')->weeklyOn(0, '02:45');
Schedule::command('edrms:demo-reset --force')->dailyAt('03:15')
    ->when(fn () => config('edrms.demo') && Setting::flag('demo_mode'));
