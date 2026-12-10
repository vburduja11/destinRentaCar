// Admin (Filament) extras. Filament brings its own Livewire and Alpine; this only registers components.
import signaturePad from './signature-pad';
import depositAuth from './deposit-auth';
import registerPayment from './site/payment';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('signaturePad', signaturePad);
    window.Alpine.data('depositAuth', depositAuth);
    registerPayment(window.Alpine);   // "Pay on this iPad" (Figma A05): the same Payment Element as checkout
});

// Top bar bell: after any other Livewire action succeeds (Mark ready, approve a license, take a payment…),
// re-count straight away instead of waiting for the one-minute poll.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ component, succeed }) => {
        if (component.name === 'admin.notification-bell') return;
        succeed(() => queueMicrotask(() => {
            window.Livewire.getByName('admin.notification-bell').forEach((bell) => bell.$refresh());
        }));
    });
});
