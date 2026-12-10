// Stripe.js comes from js.stripe.com, as Stripe requires; card details go from the browser straight to Stripe.
let stripeJs;

export const loadStripe = () => (stripeJs ??= new Promise((resolve, reject) => {
    if (window.Stripe) return resolve(window.Stripe);
    const s = document.createElement('script');
    s.src = 'https://js.stripe.com/v3/';
    s.onload = () => resolve(window.Stripe);
    s.onerror = reject;
    document.head.appendChild(s);
}));
