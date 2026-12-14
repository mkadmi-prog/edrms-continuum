<?php

namespace Tests\Feature;

use App\Models\ClassificationNode;
use App\Models\Folder;
use App\Models\OrgUnit;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class EdrmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected OrgUnit $hr;

    protected OrgUnit $fin;

    protected ClassificationNode $activity;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('records');
        $this->seed(DatabaseSeeder::class);

        $this->hr = OrgUnit::query()->create(['code' => 'HR', 'name_en' => 'Human Resources']);
        $this->fin = OrgUnit::query()->create(['code' => 'FIN', 'name_en' => 'Finance']);
        $function = ClassificationNode::query()->create(['code' => 'HR', 'level' => 'function', 'title_en' => 'HR management', 'confidentiality' => 1]);
        $this->activity = ClassificationNode::query()->create(['code' => 'HR.01', 'level' => 'activity', 'title_en' => 'Recruitment', 'parent_id' => $function->id, 'confidentiality' => 1]);
    }

    protected function makeUser(string $role, ?OrgUnit $unit = null, int $clearance = 1): User
    {
        $user = User::query()->create([
            'name' => ucfirst($role).' '.uniqid(), 'email' => uniqid($role).'@test.local', 'password' => 'password',
            'org_unit_id' => $unit?->id, 'clearance' => $clearance, 'is_active' => true,
        ]);
        $user->roles()->sync(Role::query()->where('key', $role)->pluck('id'));

        return $user;
    }

    protected function makeFolder(OrgUnit $unit, int $confidentiality = 1): Folder
    {
        return Folder::query()->create([
            'reference' => 'HR.01/2026/'.uniqid(), 'title' => 'Test folder', 'classification_node_id' => $this->activity->id,
            'org_unit_id' => $unit->id, 'confidentiality' => $confidentiality, 'opened_on' => now()->toDateString(),
        ]);
    }

    protected function pdf(string $name = 'letter.pdf', string $content = '%PDF-1.4 test'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
