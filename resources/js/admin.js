// Admin (Filament) extras. Filament brings its own Livewire and Alpine; this only registers components.
import signaturePad from './signature-pad';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('signaturePad', signaturePad);
});
