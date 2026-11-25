<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Team;
use Tests\TestCase;

/** Items and teams in Settings (spec section 8): add, rename, reorder, deactivate, never hard-delete if used. */
class SettingsItemsTeamsTest extends TestCase
{
    public function test_manager_adds_an_item_at_the_end_of_the_list(): void
    {
        $this->actingAs($this->manager())
            ->post(route('settings.items.store'), ['name' => '  Earth rod  ', 'unit' => 'pcs'])
            ->assertRedirect(route('settings.items.index'));

        $this->assertSame('Earth rod', Item::ordered()->get()->last()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'created', 'model' => 'Item', 'user_id' => auth()->id()]);
    }

    public function test_item_validation(): void
    {
        $this->actingAs($this->manager());

        $this->post(route('settings.items.store'), ['name' => 'CT 200/5', 'unit' => 'pcs'])->assertSessionHasErrors('name');
        $this->post(route('settings.items.store'), ['name' => '', 'unit' => 'pcs'])->assertSessionHasErrors('name');
        $this->post(route('settings.items.store'), ['name' => 'Wire', 'unit' => 'kg'])->assertSessionHasErrors('unit');
    }

    public function test_rename_change_unit_and_deactivate_are_audited_with_old_and_new_values(): void
    {
        $item = Item::where('name', 'Steel band')->firstOrFail();

        $this->actingAs($this->manager())->put(route('settings.items.update', $item), [
            'name' => 'Steel band 20mm', 'unit' => 'm', 'is_active' => '0',
        ])->assertRedirect(route('settings.items.index'));

        $item->refresh();
        $this->assertSame('Steel band 20mm', $item->name);
        $this->assertSame('m', $item->unit->value);
        $this->assertFalse($item->is_active);

        $log = AuditLog::where(['action' => 'updated', 'model' => 'Item', 'model_id' => $item->id])->latest('id')->firstOrFail();
        $this->assertSame(['name' => 'Steel band', 'unit' => 'pcs', 'is_active' => true], $log->old_values);
        $this->assertSame(['name' => 'Steel band 20mm', 'unit' => 'm', 'is_active' => false], $log->new_values);
        $this->assertNotNull($log->ip);
    }

    public function test_unit_cannot_switch_to_pieces_when_decimal_quantities_exist(): void
    {
        $cable = Item::where('name', 'Cable 1x95')->firstOrFail();
        $this->transactionUsing($cable, null, '12.50');

        $this->actingAs($this->manager())->put(route('settings.items.update', $cable), [
            'name' => $cable->name, 'unit' => 'pcs', 'is_active' => '1',
        ])->assertSessionHasErrors('unit');
        $this->assertSame('m', $cable->fresh()->unit->value);

        // Whole-number quantities only → switching is fine.
        $other = Item::where('name', 'Cable 1x150')->firstOrFail();
        $this->transactionUsing($other, null, '12.00');
        $this->put(route('settings.items.update', $other), ['name' => $other->name, 'unit' => 'pcs', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
    }

    public function test_unused_item_can_be_deleted_but_used_item_only_deactivated(): void
    {
        $this->actingAs($this->manager());
        $unused = Item::where('name', 'Screw 19')->firstOrFail();
        $used = Item::where('name', 'Screw 17')->firstOrFail();
        $this->transactionUsing($used);

        $this->delete(route('settings.items.destroy', $unused))->assertRedirect(route('settings.items.index'));
        $this->assertModelMissing($unused);

        $this->delete(route('settings.items.destroy', $used))->assertSessionHasErrors('delete');
        $this->assertModelExists($used);
        $this->get(route('settings.items.edit', $used))->assertDontSee(__('settings.delete_hint'));
    }

    public function test_items_reorder_with_up_and_down(): void
    {
        $this->actingAs($this->manager());
        $second = Item::ordered()->skip(1)->firstOrFail();   // Link fuse bracket

        $this->post(route('settings.items.move', [$second, 'up']));
        $this->assertSame('Link fuse bracket', Item::ordered()->first()->name);

        $this->post(route('settings.items.move', [$second, 'down']));
        $this->assertSame('CT Enclosure', Item::ordered()->first()->name);

        // Moving the first item up does nothing.
        $first = Item::ordered()->first();
        $this->post(route('settings.items.move', [$first, 'up']));
        $this->assertTrue(Item::ordered()->first()->is($first));

        $this->post(route('settings.items.move', [$first, 'sideways']))->assertNotFound();
    }

    public function test_manager_adds_renames_and_deactivates_a_team_and_other_stays_last(): void
    {
        $this->actingAs($this->manager());

        $this->post(route('settings.teams.store'), ['name' => 'Karwan'])->assertRedirect(route('settings.teams.index'));
        $teams = Team::ordered()->pluck('name')->all();
        $this->assertSame(['Karwan', 'Other'], array_slice($teams, -2));

        $team = Team::where('name', 'Karwan')->firstOrFail();
        $this->put(route('settings.teams.update', $team), ['name' => 'Karwan B', 'is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($team->fresh()->is_active);
        $this->assertSame('Karwan B', $team->fresh()->name);

        $this->post(route('settings.teams.store'), ['name' => 'shwan'])->assertSessionHasErrors('name');   // duplicate (case-insensitive collation)
    }

    public function test_other_team_is_fixed(): void
    {
        $this->actingAs($this->manager());
        $other = Team::where('is_other', true)->firstOrFail();

        $this->get(route('settings.teams.edit', $other))->assertForbidden();
        $this->put(route('settings.teams.update', $other), ['name' => 'Others', 'is_active' => '0'])->assertForbidden();
        $this->delete(route('settings.teams.destroy', $other))->assertForbidden();
        $this->post(route('settings.teams.move', [$other, 'up']))->assertForbidden();

        $this->assertSame('Other', $other->fresh()->name);
        $this->assertTrue($other->fresh()->is_active);

        // Moving the last normal team down never jumps past "Other".
        $ali = Team::where('name', 'Ali')->firstOrFail();
        $this->post(route('settings.teams.move', [$ali, 'down']));
        $this->assertSame('Other', Team::ordered()->get()->last()->name);
    }

    public function test_used_team_cannot_be_deleted(): void
    {
        $this->actingAs($this->manager());
        $team = Team::where('name', 'Kamaran')->firstOrFail();
        $this->transactionUsing(Item::first(), $team);

        $this->delete(route('settings.teams.destroy', $team))->assertSessionHasErrors('delete');
        $this->assertModelExists($team);
    }
}
