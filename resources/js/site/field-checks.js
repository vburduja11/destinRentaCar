/*
 * Instant, friendly field checks (fix/input-validation). The server (App\Domain\Drivers\DriverChecks) is the real
 * gate; these run first on blur with the same rules and the same words, so most mistakes are fixed before Next.
 * Messages sit next to the field, are announced (aria-live, aria-describedby) and set aria-invalid.
 *
 *   <div x-data="fieldCheck('phone', { country: 'US' })"> … </div>
 *   checks: name, email, phone, license, zip, policy, date-from (data-from, data-message), date-until (data-until)
 */
// Loaded only on pages with a phone field (never on the home page bundle).
let phoneLib = null;
const loadPhone = () => (phoneLib ??= import('libphonenumber-js'));

const NAME = /^[\p{L}\p{M}][\p{L}\p{M} '\-.]*$/u;
const EMAIL = /^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i;
const ZIP = /^\d{5}(-\d{4})?$/;
const POLICY = /^[A-Za-z0-9][A-Za-z0-9 ./-]*$/;

export const MESSAGES = {
    name: "Use letters, spaces and ' - . only.",
    email: 'Enter an email like name@example.com.',
    phone: 'Enter a real phone number, like (850) 629-9209.',
    zip: 'Enter a 5-digit ZIP code (or ZIP+4).',
    policy: 'Use the policy number as printed on the card.',
};

// Common mailbox domains, as in App\Domain\Input\Emails (the server suggests the same fix).
const DOMAINS = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com', 'aol.com', 'live.com', 'msn.com', 'me.com', 'mac.com',
    'comcast.net', 'att.net', 'verizon.net', 'sbcglobal.net', 'bellsouth.net', 'cox.net', 'charter.net', 'ymail.com', 'protonmail.com',
    'proton.me', 'gmx.com', 'mail.com', 'aim.com', 'googlemail.com', 'hotmail.co.uk', 'yahoo.co.uk'];
const TLD_TYPOS = ['con', 'cmo', 'cm', 'om', 'comm', 'cpm', 'xom', 'vom', 'co'];

const distance = (a, b) => {
    const d = Array.from({ length: a.length + 1 }, (_, i) => [i, ...Array(b.length).fill(0)]);
    for (let j = 1; j <= b.length; j++) d[0][j] = j;
    for (let i = 1; i <= a.length; i++) for (let j = 1; j <= b.length; j++) {
        d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    }
    return d[a.length][b.length];
};

export function suggestEmail(value) {
    const email = value.trim().toLowerCase();
    const at = email.split('@');
    if (at.length !== 2 || !at[0] || !at[1] || DOMAINS.includes(at[1])) return null;
    const [local, domain] = at;
    const name = domain.split('.')[0];
    const tld = domain.slice(name.length + 1);
    if (TLD_TYPOS.includes(tld) && DOMAINS.includes(`${name}.com`)) return `${local}@${name}.com`;
    let best = null; let score = 3;
    for (const known of DOMAINS) { const s = distance(domain, known); if (s < score) { best = known; score = s; } }
    return best && domain.length >= 5 ? `${local}@${best}` : null;
}

export const clean = {
    name: (v) => v.replace(/[’‘`]/g, "'").replace(/\s+/g, ' ').trim(),
    license: (v) => v.replace(/\s+/g, '').toUpperCase(),
    email: (v) => v.trim().toLowerCase(),
};

export default function registerFieldChecks(Alpine, Livewire) {
    Alpine.data('fieldCheck', (check, options = {}) => ({
        error: '',
        server: options.server ?? false,     // a server message is on screen for this field
        suggestion: null,
        country: 'US',   // US by default; a number starting with + carries its own country

        lib: null,

        get invalid() { return Boolean(this.error || this.server); },

        init() {
            if (check === 'phone') loadPhone().then((lib) => { this.lib = lib; });
        },

        input(event) {
            this.error = '';
            this.server = false;                // typing hides the old server message
            this.suggestion = null;
            if (check === 'phone') this.formatPhone(event.target);
            if (check === 'license') {
                const pos = event.target.selectionStart;
                event.target.value = event.target.value.toUpperCase();
                event.target.setSelectionRange?.(pos, pos);
            }
        },

        blur(event) {
            const el = event.target;
            if (clean[check]) el.value = clean[check](el.value);
            this.error = this.problem(el.value, el.dataset);
            if (check === 'email' && !this.error) this.suggestion = suggestEmail(el.value);
            // Hand the cleaned value to Livewire (wire:model.blur) before it checks too.
            el.dispatchEvent(new Event('change', { bubbles: true }));
        },

        problem(value, data) {
            if (value === '') return '';
            switch (check) {
                case 'name': return NAME.test(value) ? '' : MESSAGES.name;
                case 'email': return EMAIL.test(value) ? '' : MESSAGES.email;
                case 'phone': return !this.lib || this.lib.isValidPhoneNumber(value, this.country) ? '' : MESSAGES.phone;
                case 'zip': return ZIP.test(value) ? '' : MESSAGES.zip;
                case 'policy': return POLICY.test(value) ? '' : MESSAGES.policy;
                case 'license': {
                    const [min, max] = [Number(data.min ?? 4), Number(data.max ?? 20)];
                    return /^[A-Z0-9-]+$/.test(value) && value.length >= min && value.length <= max
                        ? '' : `Use ${min}–${max} letters, numbers or dashes, as on the license.`;
                }
                case 'date-from': return data.from && value < data.from ? data.message : '';
                case 'date-until': return data.until && value > data.until ? data.message : '';
                default: return '';
            }
        },

        useSuggestion() {
            const el = this.$root.querySelector('input');
            el.value = this.suggestion;
            this.suggestion = null;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        },

        formatPhone(el) {
            // As you type: (850) 629-92… for US; +44 7400 … when it starts with a country code.
            if (!this.lib || el.value.length < 4 || el.value.length < (el.dataset.last ?? '').length) { el.dataset.last = el.value; return; }
            el.value = new this.lib.AsYouType(this.country).input(el.value);
            el.dataset.last = el.value;
        },

    }));

    // A failed Next/Save: scroll to the first message and put the cursor in that field (the hook in booking.js
    // does the same after any server round-trip that is not a blur check).
    Livewire.on('drc-invalid', () => requestAnimationFrame(() => requestAnimationFrame(() => {
        const bad = document.querySelector('main [aria-invalid="true"], main [data-field-error]');
        if (!bad) return;
        bad.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        (bad.matches('input, select, textarea') ? bad : bad.closest('[x-data]')?.querySelector('input, select, textarea'))?.focus({ preventScroll: true });
    })));
}
