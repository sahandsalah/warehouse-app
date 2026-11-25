<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Unit;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Support\Reorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Manager-only item list (spec section 8): add, rename, change unit, reorder, deactivate.
 * An item used in any transaction can never be deleted, only deactivated.
 */
class ItemController extends Controller
{
    public function index(): View
    {
        return view('settings.items.index', ['items' => Item::ordered()->get()]);
    }

    public function create(): View
    {
        return view('settings.items.form', ['item' => new Item(['unit' => Unit::Pieces, 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        Item::create($data + ['is_active' => true, 'sort_order' => (int) Item::max('sort_order') + 10]);

        return redirect()->route('settings.items.index')->with('success', __('settings.item_saved'));
    }

    public function edit(Item $item): View
    {
        return view('settings.items.form', compact('item'));
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $data = $this->validated($request, $item);

        // Saved decimal quantities would become invalid if the unit switched to pieces.
        if ($data['unit'] === Unit::Pieces->value && $item->unit === Unit::Metres && $item->hasFractionalQuantities()) {
            throw ValidationException::withMessages(['unit' => __('settings.unit_has_decimals')]);
        }

        $item->update($data + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('settings.items.index')->with('success', __('settings.item_saved'));
    }

    public function destroy(Item $item): RedirectResponse
    {
        if ($item->isUsed()) {
            return back()->withErrors(['delete' => __('settings.used_cannot_delete')]);
        }
        $item->delete();

        return redirect()->route('settings.items.index')->with('success', __('settings.item_deleted'));
    }

    public function move(Item $item, string $direction): RedirectResponse
    {
        Reorder::move($item, Item::query(), $direction);

        return back();
    }

    private function validated(Request $request, ?Item $item): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('items', 'name')->ignore($item?->id)],
            'unit' => ['required', new Enum(Unit::class)],
        ]);
    }
}
