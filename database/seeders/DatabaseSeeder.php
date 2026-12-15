<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles and the administrator account are always created.
     * The fictitious demonstration organisation is added when EDRMS_DEMO=true.
     */
    public function run(): void
    {
        foreach (config('edrms.roles') as $key => $name) {
            Role::query()->updateOrCreate(['key' => $key], [
                'name' => $name,
                'description' => self::ROLE_DESCRIPTIONS[$key] ?? null,
            ]);
        }

        foreach (Setting::DEFAULTS as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        $admin = User::query()->updateOrCreate(
            ['email' => config('edrms.admin.email')],
            [
                'name' => config('edrms.admin.name'),
                'password' => config('edrms.admin.password'),
                'job_title' => 'System administrator (teacher)',
                'clearance' => 3,
                'is_active' => true,
                'locale' => 'en',
            ]
        );
        $admin->roles()->syncWithoutDetaching(Role::query()->whereIn('key', ['admin', 'records_manager'])->pluck('id'));

        if (config('edrms.demo')) {
            // The demonstration loads the national scheme itself, at the start of its story.
            $this->call(DemoSeeder::class);
        } elseif (config('edrms.nraa_scheme')) {
            app(\App\Services\Retention\NraaImporter::class)->import(true);
        } else {
            \App\Models\ClassificationLevel::applyProfile('generic');
        }
    }

    public const ROLE_DESCRIPTIONS = [
        'admin' => 'Technical settings, accounts, backups. Cannot alter the audit trail.',
        'records_manager' => 'Classification scheme, retention schedule, policy, disposition.',
        'archivist' => 'Archives, transfers, archival description.',
        'unit_head' => 'Approves, closes folders, sees all documents of the unit.',
        'agent' => 'Creates and declares documents in his or her unit.',
        'registry_clerk' => 'Registers incoming and outgoing mail.',
        'auditor' => 'Read-only control of the whole system and of the audit trail.',
        'observer' => 'Read-only discovery of the demonstration (students).',
    ];
}
