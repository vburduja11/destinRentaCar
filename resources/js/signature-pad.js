// Finger, stylus or mouse signature on a 600 × 200 pad. Strokes go to the Livewire property `model`
// as [[x, y], …] lists in pad units, sent with the next action (no request per stroke).
//
// Each pad keeps its own canvas in this closure, found inside its own element. ($refs is not used:
// Alpine runs init() before the pad's children register their refs, so with two pads on one page,
// the renter's pad could pick up the clerk's canvas.)
export default function signaturePad(model) {
    let canvas = null;
    let ctx = null;

    return {
        strokes: [],
        empty: true,
        drawing: false,

        init() {
            canvas = this.$el.querySelector('canvas');
            ctx = canvas.getContext('2d');
            const existing = this.$wire.get(model);
            if (Array.isArray(existing) && existing.length) {
                this.strokes = existing;
                this.redraw();
            }
            canvas.addEventListener('pointerdown', (e) => this.start(e));
            canvas.addEventListener('pointermove', (e) => this.move(e));
            ['pointerup', 'pointercancel', 'pointerleave'].forEach((t) => canvas.addEventListener(t, () => this.end()));
        },

        point(e) {
            const r = canvas.getBoundingClientRect();
            const x = Math.min(600, Math.max(0, ((e.clientX - r.left) / r.width) * 600));
            const y = Math.min(200, Math.max(0, ((e.clientY - r.top) / r.height) * 200));
            return [Math.round(x * 10) / 10, Math.round(y * 10) / 10];
        },

        start(e) {
            e.preventDefault();
            try {
                canvas.setPointerCapture(e.pointerId);
            } catch {
                // Synthetic or already-released pointer: drawing still works without capture.
            }
            this.drawing = true;
            this.empty = false;
            this.strokes.push([this.point(e)]);
            this.redraw();
        },

        move(e) {
            if (!this.drawing) return;
            const stroke = this.strokes[this.strokes.length - 1];
            const p = this.point(e);
            const last = stroke[stroke.length - 1];
            if (Math.hypot(p[0] - last[0], p[1] - last[1]) < 1.5) return;
            stroke.push(p);
            this.redraw();
        },

        end() {
            if (!this.drawing) return;
            this.drawing = false;
            this.$wire.$set(model, this.strokes, false);
        },

        clear() {
            this.strokes = [];
            this.empty = true;
            this.redraw();
            this.$wire.$set(model, [], false);
        },

        redraw() {
            if (!ctx) return;
            ctx.clearRect(0, 0, 600, 200);
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = getComputedStyle(canvas).color || '#0f1a1c';
            for (const stroke of this.strokes) {
                ctx.beginPath();
                stroke.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)));
                if (stroke.length === 1) ctx.lineTo(stroke[0][0] + 0.1, stroke[0][1]);
                ctx.stroke();
            }
            this.empty = this.strokes.length === 0;
        },
    };
}
