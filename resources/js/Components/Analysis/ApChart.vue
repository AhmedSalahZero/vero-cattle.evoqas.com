<script setup>
/**
 * ApChart.vue — the four small charts of Analysis & Planning (plain SVG, no library)
 * ─────────────────────────────────────────────────────────────────
 * Component Plan
 *  1. Props     — kind: 'stack' | 'lines' | 'donut' | 'hbar' | 'group' (grouped columns, negatives allowed)
 *                        | 'waterfall' (steps[{ name, v, total? }])
 *                 plain: true → x labels are shown as sent (reports); false → the overview's year-less month labels
 *                 labels[] (x categories or row names)
 *                 series[{ name, v[], color? }]   (stack, lines; hbar uses series[0])
 *                 items[{ name, value }]          (donut)
 *                 unit (text for tooltips), digits (decimals shown)
 *  2. Actions   — hover/focus a mark: its name and value show in a tooltip (title text)
 *  3. Content   — one SVG + a legend (always when 2+ series; none for a single series)
 *  4. Filters   — none
 *  5. Permissions — none
 *  6. Mobile/RTL — SVG scales to the card width; text uses the page font; numbers locale-formatted
 *
 * Colours: only the --c1…--c8 tokens of financial-studio.css (approved palette, light and dark).
 * Marks: thin, 2px surface gap between stacked pieces, no dual axis, grid recessive.
 */
import { computed } from 'vue'
import { useLocale } from '@/Composables/useLocale'

const props = defineProps({
    kind:   { type: String, required: true },
    labels: { type: Array, default: () => [] },
    series: { type: Array, default: () => [] },
    items:  { type: Array, default: () => [] },
    steps:  { type: Array, default: () => [] },
    unit:   { type: String, default: '' },
    digits: { type: Number, default: 1 },
    plain:  { type: Boolean, default: false },
})
const xlab = (lab) => (props.plain ? String(lab) : String(lab).slice(2))

const { isRtl } = useLocale()
const fmt = (v, d = props.digits) =>
    v == null ? '—' : Number(v).toLocaleString(isRtl.value ? 'ar-EG' : 'en-US', { minimumFractionDigits: d, maximumFractionDigits: d })

const PALETTE = ['var(--c1)', 'var(--c2)', 'var(--c3)', 'var(--c4)', 'var(--c5)', 'var(--c7)']
const GREY = 'var(--c6)'
const colorOf = (s, i) => s.color || (s.other ? GREY : PALETTE[i % PALETTE.length])

const W = 600, H = 250, L = 46, R = 10, T = 12, B = 30
const pw = W - L - R, ph = H - T - B

// "nice" top of the axis
function niceMax(v) {
    if (!(v > 0)) return 1
    const p = Math.pow(10, Math.floor(Math.log10(v)))
    const f = v / p
    return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p
}

// ── stacked columns ─────────────────────────────────────────────
const stackTotals = computed(() => props.labels.map((_, i) => props.series.reduce((s, x) => s + Math.max(0, x.v[i] ?? 0), 0)))
const stackTop = computed(() => niceMax(Math.max(0, ...stackTotals.value)))
const bw = computed(() => Math.min(34, (pw / Math.max(1, props.labels.length)) * 0.62))
const xAt = (i, n) => L + (pw / Math.max(1, n)) * (i + 0.5)
const yAt = (v, top) => T + ph - (v / top) * ph

const bars = computed(() => {
    const out = []
    props.labels.forEach((lab, i) => {
        let acc = 0
        props.series.forEach((s, si) => {
            const v = Math.max(0, s.v[i] ?? 0)
            if (!v) return
            const y1 = yAt(acc + v, stackTop.value), y0 = yAt(acc, stackTop.value)
            out.push({ x: xAt(i, props.labels.length) - bw.value / 2, y: y1, w: bw.value, h: Math.max(0, y0 - y1 - 2), c: colorOf(s, si), tip: `${lab} · ${s.name}: ${fmt(v)} ${props.unit}` })
            acc += v
        })
    })
    return out
})

// ── lines ───────────────────────────────────────────────────────
const lineTop = computed(() => niceMax(Math.max(0, ...props.series.flatMap((s) => s.v.filter((x) => x != null)))))
// lines may go below zero (e.g. cumulative cash): same scale rule as the grouped columns
const lineVals = computed(() => props.series.flatMap((s) => s.v.filter((x) => x != null)))
const lineMin = computed(() => { const m = Math.min(0, ...lineVals.value); return m < 0 ? -niceMax(-m) : 0 })
const lY = (v) => T + ph - ((v - lineMin.value) / (lineTop.value - lineMin.value)) * ph
const lTicks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => { const v = lineMin.value + (lineTop.value - lineMin.value) * f; return { y: lY(v), v } }))
const lTickDigits = computed(() => { const step = (lineTop.value - lineMin.value) / 4; return step >= 10 ? 0 : step >= 1 ? 1 : step >= 0.1 ? 2 : 3 })
const lines = computed(() => props.series.map((s, si) => {
    const pts = s.v.map((v, i) => (v == null ? null : [xAt(i, props.labels.length), lY(v), v, i]))
    let d = '', pen = false
    pts.forEach((p) => { if (!p) { pen = false; return } d += `${pen ? 'L' : 'M'}${p[0].toFixed(1)},${p[1].toFixed(1)} `; pen = true })
    return { name: s.name, c: colorOf(s, si), d, pts: pts.filter(Boolean) }
}))

const axisTop = computed(() => (props.kind === 'stack' ? stackTop.value : lineTop.value))

// ── grouped columns (values may be negative or missing) ─────────
const gVals = computed(() => props.series.flatMap((s) => s.v.filter((x) => x != null)))
const gMax = computed(() => niceMax(Math.max(0, ...gVals.value)))
const gMin = computed(() => { const m = Math.min(0, ...gVals.value); return m < 0 ? -niceMax(-m) : 0 })
const gY = (v) => T + ph - ((v - gMin.value) / (gMax.value - gMin.value)) * ph
const gTicks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => { const v = gMin.value + (gMax.value - gMin.value) * f; return { y: gY(v), v } }))
const gBars = computed(() => {
    const n = props.labels.length, k = Math.max(1, props.series.length)
    const slot = pw / Math.max(1, n), gw = Math.min(slot * 0.74, 44 * k), w = gw / k
    const out = []
    props.labels.forEach((lab, i) => props.series.forEach((s, si) => {
        const v = s.v[i]
        if (v == null) return
        const y0 = gY(0), y1 = gY(v)
        out.push({ x: L + slot * i + (slot - gw) / 2 + w * si + 1, y: Math.min(y0, y1), w: Math.max(2, w - 2), h: Math.max(1, Math.abs(y0 - y1)), c: v < 0 ? 'var(--neg)' : colorOf(s, si), tip: `${lab} · ${s.name}: ${fmt(v)} ${props.unit}` })
    }))
    return out
})

// ── waterfall ───────────────────────────────────────────────────
const wf = computed(() => {
    let run = 0
    const rows = props.steps.map((st) => {
        const from = st.total ? 0 : run
        const to = st.total ? st.v : run + st.v
        run = st.total ? st.v : to
        return { name: st.name, v: st.v, lo: Math.min(from, to), hi: Math.max(from, to), total: !!st.total }
    })
    const hi = Math.max(0, ...rows.map((r) => r.hi)), lo = Math.min(0, ...rows.map((r) => r.lo))
    const top = niceMax(hi), bot = lo < 0 ? -niceMax(-lo) : 0
    const y = (v) => T + ph - ((v - bot) / (top - bot)) * ph
    const slot = pw / Math.max(1, rows.length), w = Math.min(54, slot * 0.62)
    return rows.map((r, i) => ({ ...r, x: L + slot * i + (slot - w) / 2, w, y: y(r.hi), h: Math.max(1, y(r.lo) - y(r.hi)), cx: L + slot * (i + 0.5), c: r.total ? 'var(--c1)' : r.v < 0 ? 'var(--neg)' : 'var(--pos)', tip: `${r.name}: ${fmt(r.v, 2)} ${props.unit}` }))
})
const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => ({ y: yAt(axisTop.value * f, axisTop.value), v: axisTop.value * f })))
const showLabel = (i) => props.labels.length <= 8 || i % Math.ceil(props.labels.length / 8) === 0

// ── donut ───────────────────────────────────────────────────────
const donutTotal = computed(() => props.items.reduce((s, x) => s + Math.max(0, x.value), 0))
const arcs = computed(() => {
    const out = [], cx = 100, cy = 100, r = 80, ri = 52
    let a0 = -Math.PI / 2
    props.items.forEach((it, i) => {
        const share = donutTotal.value ? Math.max(0, it.value) / donutTotal.value : 0
        if (!share) return
        const a1 = a0 + share * Math.PI * 2 - (share < 1 ? 0.012 : 0)
        const big = a1 - a0 > Math.PI ? 1 : 0
        const p = (rad, a) => [cx + rad * Math.cos(a), cy + rad * Math.sin(a)]
        const [x0, y0] = p(r, a0), [x1, y1] = p(r, a1), [x2, y2] = p(ri, a1), [x3, y3] = p(ri, a0)
        out.push({
            d: share >= 0.9999
                ? `M${cx},${cy - r} A${r},${r} 0 1 1 ${cx - 0.01},${cy - r} L${cx - 0.01},${cy - ri} A${ri},${ri} 0 1 0 ${cx},${cy - ri} Z`
                : `M${x0},${y0} A${r},${r} 0 ${big} 1 ${x1},${y1} L${x2},${y2} A${ri},${ri} 0 ${big} 0 ${x3},${y3} Z`,
            c: colorOf(it, i), name: it.name, share, value: it.value,
            tip: `${it.name}: ${fmt(it.value, 2)} ${props.unit} (${fmt(share * 100, 0)}%)`,
        })
        a0 += share * Math.PI * 2
    })
    return out
})

// ── horizontal bars (positive and negative) ─────────────────────
const hv = computed(() => props.series[0]?.v ?? [])
const hMax = computed(() => niceMax(Math.max(0, ...hv.value.map((x) => Math.abs(x ?? 0)))))
const hNeg = computed(() => hv.value.some((x) => x < 0))
const hZero = computed(() => (hNeg.value ? 150 + (W - 150 - 40) * 0.25 : 150))
const hScale = computed(() => ((W - 150 - 40) * (hNeg.value ? 0.75 : 1)) / hMax.value)
const hRows = computed(() => props.labels.map((lab, i) => {
    const v = hv.value[i] ?? 0, w = Math.abs(v) * hScale.value
    return { lab, v, y: 8 + i * 26, x: v < 0 ? hZero.value - w : hZero.value, w, neg: v < 0, tip: `${lab}: ${fmt(v, 0)} ${props.unit}` }
}))
const hHeight = computed(() => Math.max(60, props.labels.length * 26 + 16))
const trim = (s, n) => (s.length > n ? s.slice(0, n - 1) + '…' : s)
</script>

<template>
    <div class="apchart">
        <!-- stacked columns -->
        <svg v-if="kind === 'stack'" :viewBox="`0 0 ${W} ${H}`" role="img" class="apc-svg">
            <g class="apc-grid">
                <g v-for="t in ticks" :key="t.y">
                    <line :x1="L" :x2="W - R" :y1="t.y" :y2="t.y" />
                    <text :x="L - 6" :y="t.y + 4" text-anchor="end">{{ fmt(t.v, t.v < 10 && t.v % 1 ? 1 : 0) }}</text>
                </g>
            </g>
            <rect v-for="(b, i) in bars" :key="i" :x="b.x" :y="b.y" :width="b.w" :height="b.h" rx="3" :fill="b.c" tabindex="0"><title>{{ b.tip }}</title></rect>
            <text v-for="(lab, i) in labels" v-show="showLabel(i)" :key="lab" :x="xAt(i, labels.length)" :y="H - 10" text-anchor="middle" class="apc-x">{{ xlab(lab) }}</text>
        </svg>

        <!-- lines -->
        <svg v-else-if="kind === 'lines'" :viewBox="`0 0 ${W} ${H}`" role="img" class="apc-svg">
            <g class="apc-grid">
                <g v-for="t in lTicks" :key="t.y">
                    <line :x1="L" :x2="W - R" :y1="t.y" :y2="t.y" />
                    <text :x="L - 6" :y="t.y + 4" text-anchor="end">{{ fmt(t.v, lTickDigits) }}</text>
                </g>
            </g>
            <line v-if="lineMin < 0" :x1="L" :x2="W - R" :y1="lY(0)" :y2="lY(0)" class="apc-axis" />
            <g v-for="(ln, i) in lines" :key="i">
                <path :d="ln.d" fill="none" :stroke="ln.c" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                <circle v-for="p in ln.pts" :key="p[3]" :cx="p[0]" :cy="p[1]" r="4" :fill="ln.c" class="apc-dot" tabindex="0">
                    <title>{{ labels[p[3]] }} · {{ ln.name }}: {{ fmt(p[2], 2) }} {{ unit }}</title>
                </circle>
            </g>
            <text v-for="(lab, i) in labels" v-show="showLabel(i)" :key="lab" :x="xAt(i, labels.length)" :y="H - 10" text-anchor="middle" class="apc-x">{{ xlab(lab) }}</text>
        </svg>

        <!-- grouped columns -->
        <svg v-else-if="kind === 'group'" :viewBox="`0 0 ${W} ${H}`" role="img" class="apc-svg">
            <g class="apc-grid">
                <g v-for="t in gTicks" :key="t.y">
                    <line :x1="L" :x2="W - R" :y1="t.y" :y2="t.y" />
                    <text :x="L - 6" :y="t.y + 4" text-anchor="end">{{ fmt(t.v, Math.abs(t.v) < 10 && t.v % 1 ? 1 : 0) }}</text>
                </g>
            </g>
            <line :x1="L" :x2="W - R" :y1="gY(0)" :y2="gY(0)" class="apc-axis" />
            <rect v-for="(b, i) in gBars" :key="i" :x="b.x" :y="b.y" :width="b.w" :height="b.h" rx="3" :fill="b.c" tabindex="0"><title>{{ b.tip }}</title></rect>
            <text v-for="(lab, i) in labels" v-show="showLabel(i)" :key="lab + i" :x="xAt(i, labels.length)" :y="H - 10" text-anchor="middle" class="apc-x">{{ trim(xlab(lab), 12) }}</text>
        </svg>

        <!-- waterfall -->
        <svg v-else-if="kind === 'waterfall'" :viewBox="`0 0 ${W} ${H}`" role="img" class="apc-svg">
            <rect v-for="(r, i) in wf" :key="i" :x="r.x" :y="r.y" :width="r.w" :height="r.h" rx="3" :fill="r.c" tabindex="0"><title>{{ r.tip }}</title></rect>
            <text v-for="(r, i) in wf" :key="'v' + i" :x="r.cx" :y="r.y - 5" text-anchor="middle" class="apc-val">{{ fmt(r.v, 2) }}</text>
            <text v-for="(r, i) in wf" :key="'n' + i" :x="r.cx" :y="H - 10" text-anchor="middle" class="apc-x">{{ trim(r.name, 14) }}</text>
        </svg>

        <!-- donut -->
        <div v-else-if="kind === 'donut'" class="apc-donut">
            <svg viewBox="0 0 200 200" role="img">
                <path v-for="(a, i) in arcs" :key="i" :d="a.d" :fill="a.c" tabindex="0"><title>{{ a.tip }}</title></path>
            </svg>
        </div>

        <!-- horizontal bars -->
        <svg v-else :viewBox="`0 0 ${W} ${hHeight}`" role="img" class="apc-svg">
            <line :x1="hZero" :x2="hZero" :y1="0" :y2="hHeight" class="apc-axis" />
            <g v-for="r in hRows" :key="r.lab">
                <text :x="144" :y="r.y + 14" text-anchor="end" class="apc-x">{{ trim(r.lab, 22) }}</text>
                <rect :x="r.x" :y="r.y + 2" :width="Math.max(r.w, 1)" height="16" rx="3" :fill="r.neg ? 'var(--neg)' : 'var(--c3)'" tabindex="0"><title>{{ r.tip }}</title></rect>
                <text :x="r.neg ? r.x - 6 : r.x + r.w + 6" :y="r.y + 14" :text-anchor="r.neg ? 'end' : 'start'" class="apc-val">{{ fmt(r.v, 0) }}</text>
            </g>
        </svg>

        <!-- legend: always for 2+ series; donut lists its items -->
        <ul v-if="kind === 'donut'" class="apc-legend">
            <li v-for="(a, i) in arcs" :key="i"><i :style="{ background: a.c }"></i><span>{{ a.name }}</span><b>{{ fmt(a.share * 100, 0) }}%</b></li>
        </ul>
        <ul v-else-if="(kind === 'stack' || kind === 'lines' || kind === 'group') && series.length > 1" class="apc-legend">
            <li v-for="(s, i) in series" :key="i"><i :style="{ background: colorOf(s, i) }"></i><span>{{ s.name }}</span></li>
        </ul>
    </div>
</template>

<style scoped>
.apchart { width: 100%; }
.apc-svg { width: 100%; height: auto; display: block; }
.apc-grid line { stroke: var(--line); stroke-width: 1; }
.apc-grid text, .apc-x { fill: var(--mute); font-size: 11px; }
.apc-val { fill: var(--ink); font-size: 11px; font-weight: 600; }
.apc-axis { stroke: var(--line-2); stroke-width: 1; }
.apc-dot { stroke: var(--card); stroke-width: 2; }
rect:focus, circle:focus, path:focus { outline: 2px solid var(--blue); outline-offset: 1px; }
.apc-donut { max-width: 220px; margin: 0 auto; }
.apc-legend { list-style: none; display: flex; flex-wrap: wrap; gap: 4px 14px; padding: 0; margin: 8px 0 0; font-size: 12px; color: var(--ink); }
.apc-legend li { display: inline-flex; align-items: center; gap: 6px; }
.apc-legend i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.apc-legend b { color: var(--mute); font-weight: 600; }
</style>
