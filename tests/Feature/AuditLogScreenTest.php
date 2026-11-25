<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Item;
use App\Support\AuditLogger;
use Tests\TestCase;

/** The audit log screen: Manager and Auditor can read and filter it; nobody can change it (spec section 10). */
class AuditLogScreenTest extends TestCase
{
    public function test_manager_and_auditor_can_read_controller_cannot(): void
    {
        $this->actingAs($this->manager())->get(route('audit.index'))->assertOk()->assertSee(__('audit.read_only'));
        $this->actingAs($this->auditor())->get(route('audit.index'))->assertOk();
        $this->actingAs($this->controller())->get(route('audit.index'))->assertForbidden();
    }

    public function test_entries_show_who_what_old_and_new_values_and_ip(): void
    {
        $manager = $this->manager(['name' => 'Boss']);
        $this->actingAs($manager)->put(route('settings.items.update', Item::where('name', 'Steel band')->first()),
            ['name' => 'Steel band 20mm', 'unit' => 'pcs', 'is_active' => '1'], ['REMOTE_ADDR' => '10.9.8.7']);

        $this->actingAs($this->auditor())->get(route('audit.index'))
            ->assertSee(__('audit.actions.updated'))
            ->assertSee(__('audit.models.Item'))
            ->assertSee('Boss')
            ->assertSee('10.9.8.7')
            ->assertSee('Steel band')
            ->assertSee('Steel band 20mm');
    }

    public function test_filters(): void
    {
        $a = $this->manager(['name' => 'Alpha']);
        $b = $this->manager(['name' => 'Bravo']);
        $la = AuditLogger::record('login', null, null, null, $a->id);
        $lb = AuditLogger::record('logout', null, null, null, $b->id);
        $old = AuditLogger::record('login', null, null, null, $b->id);
        AuditLog::whereKey($old->id)->toBase()->update(['created_at' => now()->subDays(10)]);

        $this->actingAs($this->auditor());
        $see = fn (array $f) => $this->get(route('audit.index', $f))->assertOk();

        $see(['user' => $a->id])->assertSee('data-testid="audit-'.$la->id.'"', false)->assertDontSee('data-testid="audit-'.$lb->id.'"', false);
        $see(['action' => 'logout'])->assertSee('data-testid="audit-'.$lb->id.'"', false)->assertDontSee('data-testid="audit-'.$la->id.'"', false);
        $see(['from' => now('Asia/Baghdad')->subDays(2)->toDateString()])->assertDontSee('data-testid="audit-'.$old->id.'"', false);
        $see(['to' => now('Asia/Baghdad')->subDays(5)->toDateString()])->assertSee('data-testid="audit-'.$old->id.'"', false)
            ->assertDontSee('data-testid="audit-'.$la->id.'"', false);
    }

    public function test_there_is_no_way_to_change_the_log_over_http(): void
    {
        $log = AuditLogger::record('login');
        $this->actingAs($this->manager());

        $this->put('/audit-log/'.$log->id, ['action' => 'x'])->assertStatus(404);
        $this->delete('/audit-log/'.$log->id)->assertStatus(404);
        $this->post(route('audit.index'))->assertStatus(405);
        $this->assertSame('login', $log->fresh()->action);
    }

    public function test_every_logged_action_has_a_label_in_both_languages(): void
    {
        $actions = ['created', 'updated', 'deleted', 'submitted', 'approved', 'rejected', 'login', 'logout',
            'login_failed', 'login_locked', 'password_changed', 'password_reset', 'role_changed', 'report_exported'];
        foreach (['en', 'ckb'] as $lang) {
            app()->setLocale($lang);
            foreach ($actions as $a) {
                $this->assertNotSame('audit.actions.'.$a, __('audit.actions.'.$a), "$lang: $a");
            }
        }
    }
}
