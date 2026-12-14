<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Services\AuditTrail;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The audit trail is append-only and chained by SHA-256 (NF Z42-013, ISO 14641).
 */
class AuditTrailTest extends EdrmsTestCase
{
    public function test_the_chain_verifies_when_untouched(): void
    {
        $audit = app(AuditTrail::class);
        foreach (range(1, 5) as $i) {
            $audit->record('test.event', null, ['i' => $i, 'nested' => ['b' => 2, 'a' => 1]], 'Event '.$i);
        }
        $result = $audit->verify();
        $this->assertTrue($result['ok']);
        $this->assertSame(AuditEvent::query()->count(), $result['checked']);
    }

    public function test_altering_an_event_in_the_database_breaks_the_chain(): void
    {
        $audit = app(AuditTrail::class);
        foreach (range(1, 5) as $i) {
            $audit->record('test.event', null, ['i' => $i], 'Event '.$i);
        }
        $target = AuditEvent::query()->where('object_label', 'Event 3')->firstOrFail();

        // Simulates someone editing the table directly, bypassing the application.
        DB::table('audit_events')->where('id', $target->id)->update(['user_name' => 'Somebody else']);

        $result = $audit->verify();
        $this->assertFalse($result['ok']);
        $this->assertSame($target->id, $result['broken_at']);
    }

    public function test_deleting_an_event_breaks_the_chain(): void
    {
        $audit = app(AuditTrail::class);
        foreach (range(1, 4) as $i) {
            $audit->record('test.event', null, ['i' => $i], 'Event '.$i);
        }
        DB::table('audit_events')->where('object_label', 'Event 2')->delete();

        $this->assertFalse($audit->verify()['ok']);
    }

    public function test_the_model_refuses_updates_and_deletes(): void
    {
        $event = app(AuditTrail::class)->record('test.event');
        $this->expectException(LogicException::class);
        $event->update(['action' => 'forged']);
    }

    public function test_auditor_can_verify_but_agent_cannot_see_the_trail(): void
    {
        $auditor = $this->makeUser('auditor', $this->hr, 3);
        $agent = $this->makeUser('agent', $this->hr);

        $this->actingAs($auditor)->post(route('audit.verify'))->assertSessionHas('status');
        $this->actingAs($agent)->get(route('audit.index'))->assertForbidden();
        $this->actingAs($agent)->get(route('audit.mine'))->assertOk();
    }
}
