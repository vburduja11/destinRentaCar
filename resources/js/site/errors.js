/*
 * Error pages (Figma "Website — Error pages"): one action per scene, announced in the hint (aria-live).
 * The CSS in motion.css does the moving; this only switches state classes and the message.
 */
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, reduced() ? 0 : ms));
const clock = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

export default function registerErrorPages(Alpine) {
    Alpine.data('errorScene', (code, retryAfter = 0) => ({
        state: '',
        message: null,
        ready: code !== 429,
        busy: false,
        left: retryAfter,

        init() {
            this.message = this.$el.querySelector('[aria-live] [x-text]')?.textContent.trim() ?? '';
            if (code === 429) this.countdown();
            if (code === 503) this.watchForReturn();
        },

        async act() {
            if (this.busy) return;
            this.busy = true;
            const steps = {
                404: async () => {
                    if (this.state === 'is-back') { this.message = 'Already free! Pick a place to go below.'; return; }
                    this.state = 'is-pushing';
                    this.message = 'Heave… ho…';
                    await wait(700);
                    this.state = 'is-free';
                    await wait(900);
                    this.state = 'is-back';
                    this.message = 'Free! Where to next?';
                },
                403: async () => {
                    this.state = 'is-honking';
                    this.message = 'Beep beep! Still closed, sorry.';
                    await wait(800);
                    this.state = '';
                },
                419: async () => {
                    this.state = 'is-paid';
                    this.message = 'Meter topped up. Refresh the page to carry on.';
                },
                429: async () => {
                    if (this.ready) { this.message = 'Green light! Try again now.'; return; }
                    this.state = 'is-honking';
                    this.message = `Honking won’t help. Green light in ${clock(this.left)}.`;
                    await wait(800);
                    this.state = '';
                },
                500: async () => {
                    this.state = 'is-fixing';
                    this.message = 'Tightening…';
                    await wait(1800);
                    this.state = 'is-fixed';
                    this.message = 'Tightened. Try again?';
                },
                503: async () => {
                    this.state = this.state === 'is-raised' ? '' : 'is-raised';
                    this.message = this.state ? 'Up on the lift. We check every 30 seconds and reload when we are back.' : 'Back down. Still tuning.';
                },
            };
            await (steps[code] ?? (async () => {}))();
            this.busy = false;
        },

        countdown() {
            const tick = setInterval(() => {
                this.left = Math.max(0, this.left - 1);
                if (this.left > 0) {
                    if (!this.busy) this.message = `Green light in ${clock(this.left)}`;
                    return;
                }
                clearInterval(tick);
                this.ready = true;
                this.state = 'is-green';
                this.message = 'Green light! Try again now.';
            }, 1000);
        },

        watchForReturn() {
            setInterval(async () => {
                try {
                    const res = await fetch(window.location.href, { method: 'HEAD', cache: 'no-store' });
                    if (res.ok) window.location.reload();
                } catch { /* still down */ }
            }, 30000);
        },
    }));
}
