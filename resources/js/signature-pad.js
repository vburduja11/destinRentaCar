// Finger, stylus or mouse signature on a 600 × 200 pad. Strokes go to the Livewire property `model`
// as [[x, y], …] lists in pad units, sent with the next action (no request per stroke).
export default function signaturePad(model) {
    return {
        strokes: [],
        empty: true,
        drawing: false,

        init() {
            const canvas = this.$refs.canvas;
            this.ctx = canvas.getContext('2d');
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
            const r = this.$refs.canvas.getBoundingClientRect();
            const x = Math.min(600, Math.max(0, ((e.clientX - r.left) / r.width) * 600));
            const y = Math.min(200, Math.max(0, ((e.clientY - r.top) / r.height) * 200));
            return [Math.round(x * 10) / 10, Math.round(y * 10) / 10];
        },

        start(e) {
            e.preventDefault();
            try {
                this.$refs.canvas.setPointerCapture(e.pointerId);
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
            const c = this.ctx;
            c.clearRect(0, 0, 600, 200);
            c.lineWidth = 3;
            c.lineCap = 'round';
            c.lineJoin = 'round';
            c.strokeStyle = getComputedStyle(this.$refs.canvas).color || '#0f1a1c';
            for (const stroke of this.strokes) {
                c.beginPath();
                stroke.forEach(([x, y], i) => (i ? c.lineTo(x, y) : c.moveTo(x, y)));
                if (stroke.length === 1) c.lineTo(stroke[0][0] + 0.1, stroke[0][1]);
                c.stroke();
            }
            this.empty = this.strokes.length === 0;
        },
    };
}
