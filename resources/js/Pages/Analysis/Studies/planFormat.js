// planFormat.js — small helpers shared by the plan pages (Assumptions, Purchase Plan)
// 📌 Numbers typed in Arabic digits are read the same as English digits; the server does all calculations.

const AR = '٠١٢٣٤٥٦٧٨٩'
const AR2 = '۰۱۲۳۴۵۶۷۸۹'

/** Read a typed number. Arabic digits, an Arabic decimal comma or separator and thousands commas are accepted. Not a number → null. */
export function parseNum(v) {
    if (typeof v === 'number') return Number.isFinite(v) ? v : null
    if (v === null || v === undefined) return null
    let s = String(v).trim()
    if (s === '') return null
    s = s.replace(/[٠-٩]/g, (d) => String(AR.indexOf(d))).replace(/[۰-۹]/g, (d) => String(AR2.indexOf(d)))
    s = s.replace(/[٫]/g, '.').replace(/[٬,\s]/g, '')
    if (!/^[-+]?(\d+\.?\d*|\.\d+)$/.test(s)) return null
    const n = Number(s)
    return Number.isFinite(n) ? n : null
}

/** Show a number with thousands separators; digits follow the page language. */
export function pfmt(n, dec = 0, lang = 'en-GB') {
    if (n === null || n === undefined || n === '' || !Number.isFinite(Number(n))) return '—'
    return new Intl.NumberFormat(lang, { minimumFractionDigits: dec, maximumFractionDigits: dec }).format(Number(n))
}

export function getPath(obj, path) {
    return path.split('.').reduce((o, k) => (o === null || o === undefined ? undefined : o[k]), obj)
}

export function setPath(obj, path, value) {
    const keys = path.split('.')
    let o = obj
    for (let i = 0; i < keys.length - 1; i++) {
        if (o[keys[i]] === null || typeof o[keys[i]] !== 'object') o[keys[i]] = /^\d+$/.test(keys[i + 1]) ? [] : {}
        o = o[keys[i]]
    }
    o[keys[keys.length - 1]] = value
}

/** PHP writes an empty map as [] — the page needs {} so keys can be added. */
const asMap = (v) => (Array.isArray(v) ? (v.length ? Object.assign({}, v) : {}) : (v && typeof v === 'object' ? v : {}))

export function normalizePlan(plan) {
    if (!plan || typeof plan !== 'object') return plan
    plan.growth = asMap(plan.growth)
    plan.scenarios = asMap(plan.scenarios)
    for (const k of ['low', 'base', 'high']) plan.scenarios[k] = asMap(plan.scenarios[k])
    plan.feed = plan.feed && typeof plan.feed === 'object' ? plan.feed : { nid: 2, items: [] }
    plan.feed.items = (plan.feed.items || []).map((it) => ({ ...it, prices: asMap(it.prices) }))
    plan.types = (plan.types || []).map((t) => ({
        ...t,
        buys: { ...asMap(t.buys), head: asMap(t.buys?.head), w: asMap(t.buys?.w), ppk: asMap(t.buys?.ppk) },
        sells: { ...asMap(t.sells), ppk: asMap(t.sells?.ppk) },
        phases: (t.phases || []).map((p) => ({ ...p, ration: asMap(p.ration) })),
        pbase: asMap(t.pbase),
    }))
    plan.open = plan.open || []
    plan.basis = plan.basis || []
    return plan
}

/** Basis lines may be old plain strings or {en, ar}. */
export function basisLines(plan, rtl) {
    return (plan?.basis || []).map((b) => (typeof b === 'string' ? b : (rtl ? (b.ar || b.en) : (b.en || b.ar)) || '')).filter(Boolean)
}
