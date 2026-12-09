/*
 * Homepage search (Figma 274:1317 desktop bar, 287:578 mobile card). Plain GET form to /book,
 * so it works without JavaScript too; Alpine only formats the labels and opens the pickers.
 */
const fmt = new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
const fmtShort = new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric' });

export function dateLabel(value, short = false) {
    if (!value) return 'Choose a date';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return 'Choose a date';
    const parts = (short && d.getMinutes() === 0 ? fmtShort : fmt).formatToParts(d);
    const get = (t) => parts.filter((p) => p.type === t).map((p) => p.value).join('');
    const time = short && d.getMinutes() === 0 ? `${get('hour')} ${get('dayPeriod')}` : `${get('hour')}:${get('minute')} ${get('dayPeriod')}`;
    return `${get('weekday')}, ${get('month')} ${get('day')} · ${time}`;
}

export default function registerSearch(Alpine) {
    Alpine.data('searchForm', (initial) => ({
        pickup: initial.pickup,
        ret: initial.return,
        place: initial.place,
        returnPlace: initial.place,
        elsewhere: false,
        places: initial.places,
        placeOpen: false,
        returnPlaceOpen: false,
        label(value, short = false) {
            return dateLabel(value, short);
        },
        placeLabel(code) {
            return this.places.find((p) => p.code === code)?.label ?? 'Choose a place';
        },
        placeTitle(code) {
            const p = this.places.find((x) => x.code === code);
            return p ? p.title + (p.free ? ' · Free' : '') : 'Choose a place';
        },
        open(ref) {
            const input = this.$refs[ref];
            try {
                input.showPicker();
            } catch {
                input.focus();
            }
        },
        choose(code, which = 'place') {
            this[which] = code;
            this.placeOpen = false;
            this.returnPlaceOpen = false;
        },
        init() {
            this.$watch('pickup', (v) => {
                if (this.ret && v && new Date(this.ret) <= new Date(v)) {
                    const d = new Date(v);
                    d.setDate(d.getDate() + 3);
                    this.ret = toLocalInput(d);
                }
            });
        },
    }));
}

function toLocalInput(d) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
