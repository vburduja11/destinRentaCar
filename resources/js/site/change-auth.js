// Manage My Booking: the bank asked for 3-D Secure on a change. Stripe.js shows it; the server then
// reads the charge back from Stripe before the change is applied.
import { loadStripe } from '../stripe-loader';

export default function registerChangeAuth(Alpine) {
    Alpine.data('changeAuth', (stripeKey) => ({
        async start({ secret, change }) {
            try {
                const Stripe = await loadStripe();
                await Stripe(stripeKey).handleNextAction({ clientSecret: secret });
            } catch {
                // The server check below reports what happened.
            }
            await this.$wire.confirmed(change);
        },
    }));
}
