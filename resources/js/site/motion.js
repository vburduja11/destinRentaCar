/*
 * Alpine helpers for the website motion (Figma D7). Registered on Livewire's Alpine.
 * Everything checks prefers-reduced-motion and lands on the final state instead.
 */
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default function registerMotion(Alpine) {
    // Homepage FAQ for the mobile answer sheet; filled by the page.
    Alpine.store('faq', []);


    // x-reveal: fade up once when 20% visible. Children with style="--i:n" stagger 80 ms.
    Alpine.directive('reveal', (el, { modifiers }, { cleanup }) => {
        const target = el;
        target.classList.add('drc-reveal');
        if (reduced() || !('IntersectionObserver' in window)) {
            target.classList.add('is-in');
            return;
        }
        const io = new IntersectionObserver((entries) => {
            entries.forEach((e) => {
                if (e.isIntersecting) {
                    target.classList.add('is-in');
                    io.disconnect();
                }
            });
        }, { threshold: 0.2 });
        io.observe(target);
        cleanup(() => io.disconnect());
    });

    // How it works page: which step is being read, and how far along the road the car is (0..1).
    Alpine.data('tripProgress', (count) => ({
        step: 0,
        progress: 0,
        frame: null,
        init() {
            const update = () => {
                this.frame = null;
                const tops = [...this.$el.querySelectorAll('[data-step]')].map((el) => el.getBoundingClientRect().top);
                const line = window.innerHeight * 0.55;
                let i = 0;
                while (i < tops.length - 1 && tops[i + 1] <= line) i++;
                const span = i < tops.length - 1 ? tops[i + 1] - tops[i] : 1;
                const frac = tops[i] > line ? 0 : Math.min(1, Math.max(0, (line - tops[i]) / span));
                this.step = tops[0] > line ? 0 : i;
                this.progress = Math.min(1, (i + (i < count - 1 ? frac : 0)) / (count - 1));
            };
            const onScroll = () => { if (!this.frame) this.frame = requestAnimationFrame(update); };
            window.addEventListener('scroll', onScroll, { passive: true });
            window.addEventListener('resize', onScroll);
            update();
        },
    }));

    // FAQ page: search filters questions as you type; topic links follow the group in view.
    // Delivery map: tap a place and the car drives there from our Miramar Beach office along #drc-drive-{key},
    // drawing a trail, then pulses on arrival. Reduced motion: it is simply there.
    Alpine.data('coastDrive', (notes = {}) => ({
        notes,
        hover: null,
        target: null,
        driving: false,
        announce: '',
        run: 0,
        get active() {
            return this.hover ?? (['vps', 'ecp', 'dts', 'office'].includes(this.target) ? this.target : null);
        },
        get note() {
            return this.notes[this.target] ?? [];
        },
        init() {
            this.car = this.$root.querySelector('.drc-map-car');
            this.trail = this.$root.querySelector('.drc-map-trail');
        },
        go(key) {
            const path = this.$root.querySelector(`#drc-drive-${key}`);
            if (!path || !this.car) return;
            const run = ++this.run;
            const total = path.getTotalLength();
            const [name, text] = this.notes[key] ?? [key, ''];
            this.target = key;
            this.trail.setAttribute('d', path.getAttribute('d'));
            this.trail.style.strokeDasharray = `${total} ${total}`;
            this.car.classList.remove('is-arrived');
            const place = (t) => {
                const pt = path.getPointAtLength(total * t);
                this.car.setAttribute('transform', `translate(${pt.x.toFixed(1)} ${pt.y.toFixed(1)})`);
                this.trail.style.strokeDashoffset = String(total * (1 - t));
            };
            const arrive = () => {
                place(1);
                this.driving = false;
                this.announce = `${name}. ${text}`;
                void this.car.getBBox();
                this.car.classList.add('is-arrived');
            };
            if (reduced()) return arrive();
            this.driving = true;
            this.announce = `Driving from our office to ${name}.`;
            const ms = Math.min(3200, Math.max(900, total * 4.2));
            const t0 = performance.now();
            const ease = (k) => (k < 0.5 ? 4 * k * k * k : 1 - (-2 * k + 2) ** 3 / 2);
            const tick = (now) => {
                if (run !== this.run) return;              // a newer trip took over
                const k = Math.min(1, (now - t0) / ms);
                place(ease(k));
                k < 1 ? requestAnimationFrame(tick) : arrive();
            };
            requestAnimationFrame(tick);
        },
    }));

    Alpine.data('faqPage', () => ({
        query: '',
        topic: null,
        shown: 0,
        init() {
            this.$watch('query', () => this.$nextTick(() => this.count()));
            this.$nextTick(() => this.count());
            const groups = [...this.$el.querySelectorAll('[data-group]')];
            this.topic = groups[0]?.dataset.group ?? null;
            if ('IntersectionObserver' in window) {
                const io = new IntersectionObserver((entries) => {
                    entries.filter((e) => e.isIntersecting).forEach((e) => { this.topic = e.target.dataset.group; });
                }, { rootMargin: '-30% 0px -60% 0px' });
                groups.forEach((g) => io.observe(g));
            }
            const hash = window.location.hash.slice(1);
            if (hash) this.$nextTick(() => this.$el.querySelector(`#${CSS.escape(hash)} button`)?.click());
        },
        terms() {
            return this.query.toLowerCase().split(/\s+/).filter(Boolean);
        },
        matches(el) {
            const text = el.dataset.text ?? '';
            return this.terms().every((t) => text.includes(t));
        },
        groupVisible(el) {
            return [...el.querySelectorAll('[data-faq]')].some((q) => this.matches(q));
        },
        count() {
            this.shown = [...this.$el.querySelectorAll('[data-faq]')].filter((q) => this.matches(q)).length;
        },
    }));

    // Odometer: each digit rolls to its new value (600 ms tide-out). Screen readers get the plain total.
    Alpine.data('odometer', (cents = 0) => ({
        cents,
        digits: [],
        init() {
            this.render(this.cents);
            this.$watch('cents', (v) => this.render(v));
        },
        render(v) {
            const text = (Math.round(v) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            this.digits = text.split('').map((ch) => ({ ch, isDigit: /\d/.test(ch), offset: /\d/.test(ch) ? Number(ch) : 0 }));
        },
        get label() {
            return '$' + (Math.round(this.cents) / 100).toLocaleString('en-US', { minimumFractionDigits: 2 });
        },
    }));

    // Mobile floating nav: hides on scroll down, returns on scroll up (200 ms).
    Alpine.data('scrollNav', () => ({
        hidden: false,
        last: 0,
        init() {
            if (reduced()) return;
            this.last = window.scrollY;
            window.addEventListener('scroll', () => {
                const y = window.scrollY;
                if (Math.abs(y - this.last) < 6) return;
                this.hidden = y > this.last && y > 120;
                this.last = y;
            }, { passive: true });
        },
    }));

    // Bottom sheet (mobile): slides up, backdrop 40%, Escape and drag down close it, focus returns.
    Alpine.data('sheet', () => ({
        open: false,
        payload: null,
        dragY: 0,
        startY: null,
        opener: null,
        show() {
            this.opener = document.activeElement;
            this.open = true;
            document.documentElement.classList.add('overflow-hidden');
            this.$nextTick(() => this.$refs.close?.focus());
        },
        hide() {
            if (!this.open) return;
            this.open = false;
            this.dragY = 0;
            document.documentElement.classList.remove('overflow-hidden');
            this.opener?.focus?.();
        },
        dragStart(e) { this.startY = e.touches ? e.touches[0].clientY : e.clientY; },
        dragMove(e) {
            if (this.startY === null) return;
            const y = e.touches ? e.touches[0].clientY : e.clientY;
            this.dragY = Math.max(0, y - this.startY);
        },
        dragEnd() {
            if (this.dragY > 90) this.hide();
            this.dragY = 0;
            this.startY = null;
        },
    }));

    // Fleet carousel: arrows or swipe, 400 ms slide, no autoplay.
    Alpine.data('carousel', (count, perView = 1) => ({
        index: 0,
        count,
        perView,
        get pages() { return Math.max(1, this.count - this.perView + 1); },
        go(i) { this.index = Math.min(Math.max(i, 0), this.pages - 1); },
        next() { this.go(this.index + 1); },
        prev() { this.go(this.index - 1); },
        touchX: null,
        touchStart(e) { this.touchX = e.touches[0].clientX; },
        touchEnd(e) {
            if (this.touchX === null) return;
            const dx = e.changedTouches[0].clientX - this.touchX;
            if (Math.abs(dx) > 40) dx < 0 ? this.next() : this.prev();
            this.touchX = null;
        },
    }));
}
