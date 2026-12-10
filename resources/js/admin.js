// Admin (Filament) extras. Filament brings its own Livewire and Alpine; this only registers components.
import signaturePad from './signature-pad';
import depositAuth from './deposit-auth';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('signaturePad', signaturePad);
    window.Alpine.data('depositAuth', depositAuth);
});
