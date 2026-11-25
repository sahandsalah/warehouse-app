// Livewire + Alpine are bundled here (instead of auto-injected) so our Alpine helpers
// are registered before Alpine starts. Layout uses @livewireScriptConfig.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import itemList from './item-list';
import receiptPhoto from './receipt-photo';

Alpine.data('itemList', itemList);
Alpine.data('receiptPhoto', receiptPhoto);

Livewire.start();

// Install-only service worker (no caching, see public/sw.js) so the app can be added to the home screen.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
