<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Support\AuditLogger;
use LogicException;
use Tests\TestCase;

/** The audit log is append-only: nobody can edit or delete it (spec section 10). */
class AuditLogTest extends TestCase
{
    public function test_entries_cannot_be_changed(): void
    {
        $log = AuditLogger::record('test');

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_entries_cannot_be_deleted(): void
    {
        $log = AuditLogger::record('test');

        try {
            $log->delete();
            $this->fail('Delete should have been refused.');
        } catch (LogicException) {
            $this->assertModelExists($log);
        }
    }

    public function test_entry_records_who_what_and_ip(): void
    {
        $user = $this->manager();
        $this->actingAs($user)->post(route('settings.teams.store'), ['name' => 'Karwan'], ['REMOTE_ADDR' => '10.1.2.3']);

        $log = AuditLog::where(['action' => 'created', 'model' => 'Team'])->latest('id')->firstOrFail();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('Karwan', $log->new_values['name']);
        $this->assertSame('10.1.2.3', $log->ip);
        $this->assertNotNull($log->created_at);
    }
}
