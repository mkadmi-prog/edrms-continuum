<?php

namespace Tests\Feature;

use App\Models\ClassificationNode;
use App\Models\Document;
use Illuminate\Support\Str;

/**
 * Access follows roles, units and clearance (ISO/IEC 27001, MoReq2010 roles).
 */
class AccessControlTest extends EdrmsTestCase
{
    private function document(int $confidentiality, $unit): Document
    {
        $folder = $this->makeFolder($unit, 1);

        return Document::query()->create([
            'uuid' => (string) Str::uuid(), 'identifier' => 'EDC-2026-'.random_int(100000, 999999),
            'title' => 'Doc '.$confidentiality, 'folder_id' => $folder->id, 'org_unit_id' => $unit->id,
            'confidentiality' => $confidentiality,
        ]);
    }

    public function test_users_only_see_documents_of_their_unit(): void
    {
        $hrDoc = $this->document(1, $this->hr);
        $finDoc = $this->document(1, $this->fin);
        $agent = $this->makeUser('agent', $this->hr);

        $this->actingAs($agent)->get(route('documents.show', $hrDoc))->assertOk();
        $this->actingAs($agent)->get(route('documents.show', $finDoc))->assertForbidden();
        $this->actingAs($agent)->get(route('documents.index'))->assertSee($hrDoc->identifier)->assertDontSee($finDoc->identifier);
    }

    public function test_confidential_documents_are_invisible_without_clearance(): void
    {
        $secret = $this->document(2, $this->hr);
        $agent = $this->makeUser('agent', $this->hr, 1);
        $head = $this->makeUser('unit_head', $this->hr, 2);

        $this->actingAs($agent)->get(route('documents.show', $secret))->assertForbidden();
        $this->actingAs($agent)->get(route('documents.index'))->assertDontSee($secret->identifier);
        $this->actingAs($head)->get(route('documents.show', $secret))->assertOk();
    }

    public function test_records_manager_sees_all_units_within_clearance(): void
    {
        $finDoc = $this->document(1, $this->fin);
        $rm = $this->makeUser('records_manager', $this->hr, 1);
        $this->actingAs($rm)->get(route('documents.show', $finDoc))->assertOk();
    }

    public function test_only_authorised_roles_manage_the_classification_scheme(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $rm = $this->makeUser('records_manager', $this->hr);
        $payload = ['code' => 'FIN', 'title_en' => 'Financial management', 'confidentiality' => 1];

        $this->actingAs($agent)->post(route('classification.store'), $payload)->assertForbidden();
        $this->actingAs($rm)->post(route('classification.store'), $payload)->assertRedirect();
        $this->assertDatabaseHas('classification_nodes', ['code' => 'FIN', 'level' => 'function']);
    }

    public function test_closing_a_heading_closes_its_branch_and_blocks_new_folders(): void
    {
        $rm = $this->makeUser('records_manager', $this->hr);
        $function = ClassificationNode::query()->where('code', 'HR')->first();

        $this->actingAs($rm)->post(route('classification.close', $function), ['reason' => 'Reorganisation'])->assertRedirect();
        $this->assertTrue($this->activity->refresh()->isClosed());

        $agent = $this->makeUser('agent', $this->hr);
        $this->actingAs($agent)->post(route('folders.store'), [
            'title' => 'New', 'classification_node_id' => $this->activity->id, 'org_unit_id' => $this->hr->id,
            'confidentiality' => 1, 'opened_on' => now()->toDateString(),
        ])->assertSessionHasErrors('classification_node_id');
    }

    public function test_locked_account_after_repeated_failures(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => $agent->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $agent->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_users_cannot_sign_in(): void
    {
        $agent = $this->makeUser('agent', $this->hr);
        $agent->forceFill(['is_active' => false])->save();
        $this->post('/login', ['email' => $agent->email, 'password' => 'password']);
        $this->assertGuest();
    }
}
