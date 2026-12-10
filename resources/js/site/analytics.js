// SEO part 6: Google Analytics 4, only when the owner set an ID (html[data-ga4]) and only after the visitor
// accepts cookies. Measures: search, select_item, begin_checkout, purchase (value), click_call, click_whatsapp.
// Elements opt in with data-track="event" (click), data-track-submit="event" (form) or data-track-view="event"
// (on page load); data-track-* attributes become the event's parameters.
const KEY = 'drc-cookie-consent';

export default function registerAnalytics(Alpine) {
    const id = document.documentElement.dataset.ga4;
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function gtag() { window.dataLayer.push(arguments); };
    window.drcTrack = (name, params = {}) => { if (id && consent() === 'granted') window.gtag('event', name, params); };

    function consent() {
        try { return localStorage.getItem(KEY); } catch { return null; }
    }

    function load() {
        if (!id || document.querySelector('script[src*="googletagmanager"]')) return;
        window.gtag('js', new Date());
        window.gtag('config', id, { anonymize_ip: true });
        const s = document.createElement('script');
        s.async = true;
        s.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(id)}`;
        document.head.appendChild(s);
        document.querySelectorAll('[data-track-view]').forEach((el) => window.drcTrack(el.dataset.trackView, params(el)));
    }

    function params(el) {
        const out = {};
        for (const [k, v] of Object.entries(el.dataset)) {
            if (!k.startsWith('track') || ['track', 'trackView', 'trackSubmit'].includes(k)) continue;
            const name = k.slice(5).replace(/^./, (c) => c.toLowerCase()).replace(/[A-Z]/g, (c) => `_${c.toLowerCase()}`);
            out[name] = /^\d+(\.\d+)?$/.test(v) ? Number(v) : v;
        }
        return out;
    }

    Alpine.data('cookieConsent', () => ({
        open: !!id && consent() === null,
        choose(value) {
            try { localStorage.setItem(KEY, value); } catch { /* private mode: ask again next time */ }
            this.open = false;
            if (value === 'granted') load();
        },
    }));

    if (!id) return;
    if (consent() === 'granted') load();

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[href]');
        if (link?.href.startsWith('tel:')) window.drcTrack('click_call');
        else if (link && /wa\.me|whatsapp/.test(link.href)) window.drcTrack('click_whatsapp');
        const el = e.target.closest('[data-track]');
        if (el) window.drcTrack(el.dataset.track, params(el));
    });
    document.addEventListener('submit', (e) => {
        const form = e.target.closest('[data-track-submit]');
        if (form) window.drcTrack(form.dataset.trackSubmit, params(form));
    }, true);
    // Livewire swaps the booking steps without a page load: track views that appear later too.
    document.addEventListener('livewire:navigated', () => document.querySelectorAll('[data-track-view]').forEach((el) => window.drcTrack(el.dataset.trackView, params(el))));
}
