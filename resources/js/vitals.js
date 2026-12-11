// Real-visitor Core Web Vitals (SEO phase 2): LCP, CLS and INP from each indexable page, sent once when the
// page is hidden. No cookies and nothing personal: the path, the metric, its value and phone or desktop.
import { onCLS, onINP, onLCP } from 'web-vitals';

const device = window.matchMedia('(max-width: 1023px)').matches ? 'mobile' : 'desktop';
const send = ({ name, value }) => {
    const body = new FormData();
    body.append('path', location.pathname);
    body.append('metric', name);
    body.append('value', String(Math.round(value * 1000) / 1000));
    body.append('device', device);
    navigator.sendBeacon?.('/_vitals', body);
};
onLCP(send);
onCLS(send);
onINP(send);
