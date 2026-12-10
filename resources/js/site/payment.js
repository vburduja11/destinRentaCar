// Booking step 6: Stripe's Payment Element inside our card (Notion I6).
import { loadStripe } from '../stripe-loader';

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
                // Rule 19 can switch each wallet off (data-apple-pay / data-google-pay = never).
                wallets: { applePay: this.$el.dataset.applePay || 'auto', googlePay: this.$el.dataset.googlePay || 'auto', link: 'never' },
            });
            element.on('ready', () => { this.ready = true; });
            element.mount(this.$refs.element);
        },

        async submit() {
            if (this.busy || !this.elements) return;
            this.busy = true;
            this.error = '';
            // Called from the button, so read the settings from the x-data root ($el would be the button).
            const { mode, returnUrl } = this.$root.dataset;
            const setup = mode === 'setup'; // save a card without charging it (the deposit card, QA BUG-06)
            try {
                // A fast tap before Stripe has finished drawing the form waits for it instead of being lost.
                for (let i = 0; !this.ready && i < 50; i++) await new Promise((r) => setTimeout(r, 100));
                const { error: invalid } = await this.elements.submit();
                if (invalid) {
                    this.error = invalid.message;
                    return;
                }
                const confirm = setup ? this.stripe.confirmSetup : this.stripe.confirmPayment;
                const { error } = await confirm.call(this.stripe, {
                    elements: this.elements,
                    confirmParams: { return_url: returnUrl },
                    redirect: 'if_required',
                });
                if (error) {
                    // Card errors (declined, wrong code) come back here; the hold is still on.
                    this.error = error.type === 'card_error' || error.type === 'validation_error'
                        ? error.message
                        : (setup ? 'Something went wrong saving the card. Please try again.' : 'Something went wrong with the payment. Please try again.');
                    return;
                }
                // Done without a redirect: the server checks with Stripe.
                await (setup ? this.$wire.saved() : this.$wire.paid());
            } catch {
                // Never leave the button spinning: say so and let them try again.
                this.error = setup ? 'Something went wrong saving the card. Please try again.' : 'Something went wrong with the payment. Please try again.';
            } finally {
                this.busy = false;
            }
        },
    }));
}
