<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\Team;
use Illuminate\Database\Seeder;

/**
 * Items and teams from the KOBO_Warehouse XLSForm (spec section 8), with Phase 0 decisions:
 * - 4 cables are in metres (decimals allowed), all other items in pieces.
 * - Team "Ali" added; "Other" stays last and always asks for a typed name.
 * Safe to run again: existing names are left as they are.
 */
class MasterDataSeeder extends Seeder
{
    /** @var list<array{0:string,1:string}> [name, unit] in form order */
    public const ITEMS = [
        ['CT Enclosure', 'pcs'],
        ['Link fuse bracket', 'pcs'],
        ['Steel band', 'pcs'],
        ['Large Tiger teeth', 'pcs'],
        ['CT 200/5', 'pcs'],
        ['CT 600/5', 'pcs'],
        ['CT 800/5', 'pcs'],
        ['CT 1000/5', 'pcs'],
        ['CT 1600/5', 'pcs'],
        ['CT 2000/5', 'pcs'],
        ['CT 2500/5', 'pcs'],
        ['CT 3000/5', 'pcs'],
        ['CT 4000/5', 'pcs'],
        ['Link fuse - 10A', 'pcs'],
        ['Link fuse - 15A', 'pcs'],
        ['Link fuse - 20A', 'pcs'],
        ['Link fuse - 25A', 'pcs'],
        ['Link fuse - 40A', 'pcs'],
        ['Link fuse - 50A', 'pcs'],
        ['Link fuse - 60A', 'pcs'],
        ['Link fuse - 80A', 'pcs'],
        ['MCCB 100A', 'pcs'],
        ['MCCB 250A', 'pcs'],
        ['MCCB 400A', 'pcs'],
        ['Cable shoe 95', 'pcs'],
        ['Cable shoe 150', 'pcs'],
        ['NYY cable 3x2.5mm', 'm'],
        ['NYY cable 1x2.5mm', 'm'],
        ['Cable 1x95', 'm'],
        ['Cable 1x150', 'm'],
        ['Assembled enclosure MCCB 250', 'pcs'],
        ['Cable tie', 'pcs'],
        ['Screw 17', 'pcs'],
        ['Screw 19', 'pcs'],
    ];

    public const TEAMS = [
        'Kamaran', 'Shwan', 'Handren', 'Rzgar', 'Hasan', 'Arkan', 'Shalaw',
        'Abdulsalam', 'Diyar', 'Ali Salah', 'Jihad', 'Ali',
    ];

    public function run(): void
    {
        foreach (self::ITEMS as $i => [$name, $unit]) {
            Item::firstOrCreate(['name' => $name], ['unit' => $unit, 'sort_order' => ($i + 1) * 10]);
        }

        foreach (self::TEAMS as $i => $name) {
            Team::firstOrCreate(['name' => $name], ['sort_order' => ($i + 1) * 10]);
        }

        // "Other" is fixed and always last.
        Team::firstOrCreate(['name' => 'Other'], ['is_other' => true, 'sort_order' => 9999]);
    }
}
