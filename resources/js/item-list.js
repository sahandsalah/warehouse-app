/**
 * Items section of the transaction form (spec section 5), running in the browser so taps are instant:
 * search, "show only items with quantity", minus/plus buttons, running total,
 * and an instant warning when a quantity is above what is available.
 * The server checks everything again when saving.
 *
 * Quantities live in Livewire's `quantities` (entangled, sent with the next server call).
 */
const EASTERN_DIGITS = { '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9',
    '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4', '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9', '٫': '.', ',': '.' };

export function normalise(value) {
    return String(value ?? '').trim().replace(/[٠-٩۰-۹٫,]/g, (c) => EASTERN_DIGITS[c]);
}

// Called as itemList(items, $wire.entangle('quantities'), $wire.entangle('available')) from the Blade view.
export default (items, quantities, available) => ({
    items,
    search: '',
    onlyWithQty: false,
    quantities,
    available,

    qty(id) {
        const n = parseFloat(normalise(this.quantities?.[id]));
        return Number.isFinite(n) && n > 0 ? n : 0;
    },

    setQty(id, value) {
        this.quantities = { ...this.quantities, [id]: value };
    },

    onInput(id, event) {
        const clean = normalise(event.target.value);
        if (clean !== event.target.value) event.target.value = clean;
        this.setQty(id, clean);
    },

    step(item, delta) {
        const next = Math.max(0, Math.min(100000, Math.round((this.qty(item.id) + delta) * 100) / 100));
        this.setQty(item.id, next === 0 ? '' : String(next));
    },

    availableFor(id) {
        if (this.available === null || this.available === undefined) return null;   // imports: no limit
        return Number(this.available[id] ?? 0);
    },

    isOver(item) {
        const have = this.availableFor(item.id);
        return have !== null && this.qty(item.id) > have + 0.0001;
    },

    get anyOver() {
        return this.items.some((i) => this.isOver(i));
    },

    visible(item) {
        if (this.onlyWithQty && this.qty(item.id) === 0) return false;
        const s = this.search.trim().toLowerCase();
        return s === '' || item.name.toLowerCase().includes(s);
    },

    get countWithQty() {
        return this.items.filter((i) => this.qty(i.id) > 0).length;
    },

    get totalUnits() {
        const total = this.items.reduce((sum, i) => sum + this.qty(i.id), 0);
        return Math.round(total * 100) / 100;
    },

    format(n) {
        return String(Math.round(Number(n) * 100) / 100);
    },
});
