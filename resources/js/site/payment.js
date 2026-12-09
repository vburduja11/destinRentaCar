// Booking step 6: Stripe's Payment Element inside our card (Notion I6). Stripe.js is loaded from
// js.stripe.com as Stripe requires; card details go from the browser straight to Stripe.
let stripeJs;
const loadStripe = () => (stripeJs ??= new Promise((resolve, reject) => {
    if (window.Stripe) return resolve(window.Stripe);
    const s = document.createElement('script');
    s.src = 'https://js.stripe.com/v3/';
    s.onload = () => resolve(window.Stripe);
    s.onerror = reject;
    document.head.appendChild(s);
}));

export default function registerPayment(Alpine) {
    Alpine.data('stripePayment', () => ({
        ready: false,
        busy: false,
        error: '',
        stripe: null,
        elements: null,

        async init() {
            const { stripeKey, clientSecret, font } = this.$el.dataset;
            if (!stripeKey || !clientSecret) return;
            try {
                const Stripe = await loadStripe();
                this.stripe = Stripe(stripeKey);
            } catch {
                this.error = 'We could not reach our payment provider. Check your connection and reload the page.';
                return;
            }
            const css = getComputedStyle(document.documentElement);
            const token = (name, fallback) => css.getPropertyValue(name).trim() || fallback;
            this.elements = this.stripe.elements({
                clientSecret,
                fonts: font ? [{ family: 'Geist', src: `url(${font})`, weight: '100 900' }] : [],
                appearance: {
                    theme: 'stripe',
                    variables: {
                        fontFamily: 'Geist, system-ui, sans-serif',
                        colorPrimary: token('--color-gulf-deep', '#007a66'),
                        colorText: token('--color-ink', '#0f1a1c'),
                        colorDanger: token('--color-error', '#b42318'),
                        colorBackground: '#ffffff',
                        borderRadius: '16px',
                        spacingUnit: '4px',
                    },
                    rules: {
                        '.Input': { border: `1.5px solid ${token('--color-border', '#dde8e6')}`, boxShadow: 'none', padding: '16px' },
                        '.Input:focus': { borderColor: token('--color-gulf-deep', '#007a66'), boxShadow: 'none' },
                        '.Tab': { border: `1.5px solid ${token('--color-border', '#dde8e6')}`, boxShadow: 'none' },
                        '.Tab--selected': { borderColor: token('--color-gulf', '#00d1a8'), backgroundColor: token('--color-brand-soft', '#e6f8f4') },
                    },
                },
            });
            const { name } = this.$el.dataset;
            const element = this.elements.create('payment', {
                layout: 'tabs',
                defaultValues: { billingDetails: { name } },
                // Apple Pay and Google Pay yes; Link (Stripe's saved-checkout sign-up) is off for now.
                wallets: { applePay: 'auto', googlePay: 'auto', link: 'never' },
            });
            element.on('ready', () => { this.ready = true; });
            element.mount(this.$refs.element);
        },

        async submit() {
            if (this.busy || !this.elements) return;
            this.busy = true;
            this.error = '';
            // A fast tap before Stripe has finished drawing the form waits for it instead of being lost.
            for (let i = 0; !this.ready && i < 50; i++) await new Promise((r) => setTimeout(r, 100));
            const { error: invalid } = await this.elements.submit();
            if (invalid) {
                this.error = invalid.message;
                this.busy = false;
                return;
            }
            const { error } = await this.stripe.confirmPayment({
                elements: this.elements,
                confirmParams: { return_url: this.$el.dataset.returnUrl },
                redirect: 'if_required',
            });
            if (error) {
                // Card errors (declined, wrong code) come back here; the hold is still on.
                this.error = error.type === 'card_error' || error.type === 'validation_error'
                    ? error.message
                    : 'Something went wrong with the payment. Please try again.';
                this.busy = false;
                return;
            }
            // Paid without a redirect: the server checks with Stripe and books.
            await this.$wire.paid();
            this.busy = false;
        },
    }));
}
