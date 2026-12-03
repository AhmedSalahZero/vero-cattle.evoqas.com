// feedPlan.js — the edits of steps 3 and 4 on the plan document, as in the V8 screens (pure functions, no network)
// 📌 Only the typed inputs change here; every figure shown beside them is calculated on the server.

export const FEED_REF_PRICE = 8000
export const MAX_PHASES = 4
const copy = (o) => JSON.parse(JSON.stringify(o))

export const isTonUnit = (u) => /^(t|ton|tons|tonne|tonnes|mt)$/i.test(String(u ?? '').trim())

/** A unit of measure was typed: ton means kg and 1,000 per ton, anything else one ration unit per stock unit. */
export function feedUnitDefaults(it) {
    if (isTonUnit(it.uom)) { it.rUom = 'kg'; it.conv = 1000 } else { it.rUom = String(it.uom ?? '').trim(); it.conv = 1 }
}

/** Typing the unit of measure resets the ration unit unless the user typed one; typing the ration unit or the conversion keeps it. */
export function setItemField(it, field, value) {
    it[field] = value
    if (field === 'uom' && !it.rCustom) feedUnitDefaults(it)
    else if (field === 'rUom' || field === 'conv') it.rCustom = true
}

const allPhases = (t) => (t.phases || []).concat(t.pbase || [])

export function addFeedItem(plan, months) {
    plan.feed.nid = (plan.feed.nid || 2) + 1
    const id = 'f' + plan.feed.nid
    const prices = {}
    for (const ym of months) prices[ym] = FEED_REF_PRICE
    plan.feed.cleared = false
    plan.feed.items.push({ id, name: 'New feed item', uom: 'ton', rUom: 'kg', conv: 1000, openQty: 0, openValue: 0, cover: 15, moq: 0, prices })
    for (const t of plan.types) for (const p of allPhases(t)) p.ration = p.ration || {}
    return id
}

export function removeFeedItem(plan, index) {
    const id = plan.feed.items[index].id
    plan.feed.items.splice(index, 1)
    if (!plan.feed.items.length) plan.feed.cleared = true
    for (const t of plan.types) for (const p of allPhases(t)) if (p.ration) delete p.ration[id]
}

/** The "…" button: copy the price of one month to every month on its right. */
export function fillPriceRight(item, months, from) {
    const v = item.prices[months[from]]
    for (let j = from + 1; j < months.length; j++) item.prices[months[j]] = v
}

/** Any edit of a phase makes the edited phases the type's base for the next cycle fit. */
export function syncPhaseBase(t) { t.pbase = t.phases.map((p) => ({ ...p, ration: { ...(p.ration || {}) } })) }

export function addPhase(t) {
    if (t.phases.length >= MAX_PHASES) return false
    const l = t.phases[t.phases.length - 1] || { adg: 1, ration: {} }
    t.phases.push({ m: 3, adg: l.adg, ration: { ...(l.ration || {}) } })
    syncPhaseBase(t)
    return true
}

export function removePhase(t, j) {
    if (t.phases.length <= 1) return false
    t.phases.splice(j, 1)
    syncPhaseBase(t)
    return true
}

export const clampPhaseMonths = (v) => Math.min(24, Math.max(0, Math.round(v)))
export const clampMort = (v) => Math.min(100, Math.max(0, v))
export const cloneRation = copy
