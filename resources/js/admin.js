// Admin (Filament) extras. Filament brings its own Livewire and Alpine; this only registers components.
import signaturePad from './signature-pad';
import depositAuth from './deposit-auth';
import registerPayment from './site/payment';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('signaturePad', signaturePad);
    window.Alpine.data('depositAuth', depositAuth);
    registerPayment(window.Alpine);   // "Pay on this iPad" (Figma A05): the same Payment Element as checkout
});
