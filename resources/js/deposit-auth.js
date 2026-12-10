// Counter iPad: the bank asked for 3-D Secure on the deposit hold. The renter finishes it here with
// Stripe.js; the server then reads the hold back from Stripe (never trusting the browser alone).
import { loadStripe } from './stripe-loader';

export default function depositAuth(stripeKey, clientSecret, depositId) {
    return {
        busy: false,
        error: '',
        async start() {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            try {
                const Stripe = await loadStripe();
                const { error } = await Stripe(stripeKey).handleNextAction({ clientSecret });
                if (error) this.error = error.message ?? 'The bank did not approve the hold. Try again or use another card.';
            } catch {
                this.error = 'We could not reach our payment provider. Check the connection and try again.';
            }
            await this.$wire.refreshDeposit(depositId);
            this.busy = false;
        },
    };
}
