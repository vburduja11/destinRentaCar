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
    // A file dropped next to a tile must not make the browser leave the page to show the image.
    ['dragover', 'drop'].forEach((type) => window.addEventListener(type, (e) => {
        if (e.dataTransfer?.types?.includes('Files') && !e.target.closest?.('[data-drop]')) e.preventDefault();
    }));

    Alpine.data('dropZone', (model, existing = null) => ({
        over: false,
        file: existing,
        error: '',
        scanning: false,
        progress: 0,
        // Hovering children fires dragleave on the tile: only clear when the pointer really left it.
        leave(e) {
            if (!this.$el.contains(e.relatedTarget)) this.over = false;
        },
        // Dropped files arrive as dataTransfer.files, or only as items (Photos app, another browser tab).
        drop(e) {
            const dt = e.dataTransfer;
            const fromItems = [...(dt?.items ?? [])].filter((i) => i.kind === 'file').map((i) => i.getAsFile()).filter(Boolean);
            this.take(dt?.files?.length ? dt.files : fromItems);
        },
        async take(files) {
            this.over = false;
            let f = files?.[0];
            if (!f) { this.error = 'That did not come through as a photo. Try browse instead.'; return; }
            this.error = '';
            // iPhone HEIC: turn it into a JPEG here (heic2any, loaded only when needed); the server takes JPEG.
            if (/\.(heic|heif)$/i.test(f.name) || /^image\/hei[cf]/.test(f.type)) {
                this.scanning = true;
                try {
                    const { default: heic2any } = await import('heic2any');
                    const out = await heic2any({ blob: f, toType: 'image/jpeg', quality: 0.9 });
                    f = new File([Array.isArray(out) ? out[0] : out], f.name.replace(/\.(heic|heif)$/i, '') + '.jpg', { type: 'image/jpeg' });
                } catch {
                    this.scanning = false;
                    this.error = 'We could not read this iPhone photo. Save it as JPEG, or take a screenshot of it, and try again.';
                    return;
                }
            }
            const looksLikePhoto = /^image\/(jpeg|png|webp|gif|bmp|avif)$/.test(f.type) || (f.type === '' && /\.(jpe?g|png|webp|gif|bmp|avif)$/i.test(f.name));
            if (!looksLikePhoto) { this.scanning = false; this.error = 'Use a photo (JPEG, PNG, WebP, GIF, BMP, AVIF or iPhone HEIC).'; return; }
            if (f.size > 15 * 1024 * 1024) { this.scanning = false; this.error = 'That photo is over 15 MB. Try a smaller one.'; return; }
            this.scanning = true;
            this.progress = 0;
            const started = performance.now();
            const name = f.name;
            const done = (ok) => {
                // Let the sweep finish one pass so the check never flashes.
                const wait = reduced() ? 0 : Math.max(0, 700 - (performance.now() - started));
                setTimeout(() => {
                    this.scanning = false;
                    // A refusal comes back from the server with its reason, shown under the tile.
                    this.file = ok ? name : null;
                }, wait);
            };
            this.$wire.upload(model, f,
                () => done(true),
                () => done(false),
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
