// Booking flow helpers (D7 booking motion): hold timer, license drop zone + scan, step and error scrolling.
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default function registerBooking(Alpine, Livewire) {
    // "Held for you · 14:32". Amber in the last minute; at zero the component re-renders into the expired state.
    Alpine.data('holdTimer', (iso) => ({
        left: 0,
        timer: null,
        get label() {
            const s = Math.max(0, this.left);
            return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
        },
        get warn() { return this.left <= 60; },
        init() {
            const end = new Date(iso).getTime();
            const tick = () => {
                this.left = Math.round((end - Date.now()) / 1000);
                if (this.left <= 0) {
                    clearInterval(this.timer);
                    this.$wire?.$refresh();
                }
            };
            tick();
            this.timer = setInterval(tick, 1000);
        },
        destroy() { clearInterval(this.timer); },
    }));

    // Drop zone: drag over tints gulf; a chosen photo uploads straight away (Livewire temporary upload) with the
    // scan sweep while it goes, then a check. Next stores it as encrypted WebP. Any common photo format; iPhones
    // hand HEIC over as JPEG because the accept list is plain image/*.
    Alpine.data('dropZone', (model, existing = null) => ({
        over: false,
        file: existing,
        error: '',
        scanning: false,
        progress: 0,
        take(files) {
            this.over = false;
            const f = files?.[0];
            if (!f) return;
            if (/\.(heic|heif)$/i.test(f.name) || /^image\/hei[cf]/.test(f.type)) {
                this.error = 'This is an iPhone HEIC file. Upload it straight from your iPhone, or save it as JPEG first.';
                return;
            }
            if (!/^image\/(jpeg|png|webp|gif|bmp|avif)$/.test(f.type)) { this.error = 'Use a photo (JPEG, PNG, WebP, GIF, BMP or AVIF).'; return; }
            if (f.size > 15 * 1024 * 1024) { this.error = 'That photo is over 15 MB. Try a smaller one.'; return; }
            this.error = '';
            this.scanning = true;
            this.progress = 0;
            const started = performance.now();
            const done = (ok, message) => {
                // Let the sweep finish one pass so the check never flashes.
                const wait = reduced() ? 0 : Math.max(0, 700 - (performance.now() - started));
                setTimeout(() => {
                    this.scanning = false;
                    if (ok) { this.file = f.name; } else { this.error = message; }
                }, wait);
            };
            this.$wire.upload(model, f,
                () => done(true),
                () => done(false, 'That upload did not go through. Try again.'),
                (e) => { this.progress = e.detail.progress; });
        },
    }));

    // Step change: back to the top. Errors: scroll to and focus the first one (no shake).
    Livewire.on('step-changed', () => {
        window.scrollTo({ top: 0, behavior: reduced() ? 'auto' : 'smooth' });
    });
    Livewire.hook('commit', ({ succeed }) => {
        succeed(() => queueMicrotask(() => {
            const bad = document.querySelector('main [aria-invalid="true"]');
            if (bad && document.activeElement !== bad) {
                bad.scrollIntoView({ block: 'center', behavior: reduced() ? 'auto' : 'smooth' });
                bad.focus({ preventScroll: true });
            }
        }));
    });
}
