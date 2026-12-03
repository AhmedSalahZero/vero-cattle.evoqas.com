<script setup>
/**
 * Analysis/Studies/Index.vue — Financial Studies: the list of studies
 * ─────────────────────────────────────────────────────────────────
 * A company can have many studies. Each row opens one study (13 steps + Variance + Share).
 *
 * Component Plan
 *  1. Props     — company, studies[{id,name,notes,status,scenario,start_ym,end_ym,months,docs{plan,fin,var},
 *                 last_opened_at,updated_at}], can{create,edit,delete}, lengths[], multiple, launcherUrl
 *  2. Actions   — New study · Open · Edit (name, notes, status) · Duplicate · Share (F8: opens the links of the study —
 *                 create, copy, delete a read-only link) · Archive / Restore · Delete (confirm)
 *  3. Table     — grouped by the year the plan starts (each year folds open / shut, with its count of complete studies).
 *                 Columns: Study (name, notes) · Period · Progress (the pages the user fills in, Complete / In progress) ·
 *                 Created / Modified (who and when) · Actions (Edit · Results · Actuals · Variance · Copy · Delete · More: Share, Archive)
 *  4. Filters   — status (Current = draft + active · Archived · All) and a name search; both on the page, no request
 *  5. Permissions — create: New / Duplicate · edit: Edit / Archive / Share · delete: Delete. Others see the list and Open.
 *  6. Mobile/RTL — the table scrolls sideways inside .tw; text uses logical alignment; months are formatted in the page language
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import AnalysisLayout from '@/Layouts/AnalysisLayout.vue'
import SharePanel from './Fields/SharePanel.vue'
import { useLocale } from '@/Composables/useLocale'
import { STEPS } from './steps.js'

const props = defineProps({
    company:     Object,
    studies:     { type: Array, default: () => [] },
    can:         { type: Object, default: () => ({}) },
    lengths:     { type: Array, default: () => [12, 18, 24, 36, 48, 60] },
    multiple:    Boolean,
    launcherUrl: String,
})

const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)

// ── Words ─────────────────────────────────────────────────────────
const STATUS = {
    draft:    { en: 'Draft',    ar: 'مسودة',   cls: 'b-amber' },
    active:   { en: 'Active',   ar: 'نشطة',    cls: 'b-green' },
    archived: { en: 'Archived', ar: 'مؤرشفة',  cls: '' },
}
const SCEN = { low: { en: 'Low', ar: 'منخفض' }, base: { en: 'Base', ar: 'أساسي' }, high: { en: 'High', ar: 'مرتفع' } }
const statusText = (s) => (STATUS[s] ? L(STATUS[s].en, STATUS[s].ar) : s)
const scenText = (s) => (SCEN[s] ? L(SCEN[s].en, SCEN[s].ar) : s)

const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const ymLabel = (ym) => {
    if (!ym) return '—'
    const [y, m] = ym.split('-').map(Number)
    return new Intl.DateTimeFormat(lang.value, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1)))
}
const dateLabel = (iso) => (iso ? new Intl.DateTimeFormat(lang.value, { dateStyle: 'medium' }).format(new Date(iso)) : '—')

// ── Filters ───────────────────────────────────────────────────────
const view = ref('current')
const search = ref('')
const visible = computed(() => {
    const q = search.value.trim().toLowerCase()
    return props.studies.filter((s) => {
        if (view.value === 'current' && s.status === 'archived') return false
        if (view.value === 'archived' && s.status !== 'archived') return false
        return !q || s.name.toLowerCase().includes(q) || (s.notes || '').toLowerCase().includes(q)
    })
})
const archivedCount = computed(() => props.studies.filter((s) => s.status === 'archived').length)

// ── New study ─────────────────────────────────────────────────────
const nextMonth = () => {
    const d = new Date()
    const t = new Date(d.getFullYear(), d.getMonth() + 1, 1)
    return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}`
}
const creating = ref(false)
const createForm = useForm({ name: '', notes: '', start_ym: nextMonth(), months: 24, scenario: 'base' })
function openCreate() {
    createForm.reset()
    createForm.clearErrors()
    createForm.start_ym = nextMonth()
    creating.value = true
}
function submitCreate() {
    createForm.post(route('ap.studies.store'), { preserveScroll: true, onSuccess: () => { creating.value = false } })
}

// ── Edit ──────────────────────────────────────────────────────────
const editing = ref(null)
const editForm = useForm({ name: '', notes: '', status: 'draft' })
function openEdit(s) {
    editing.value = s
    editForm.clearErrors()
    editForm.name = s.name
    editForm.notes = s.notes || ''
    editForm.status = s.status
}
function submitEdit() {
    editForm.put(route('ap.studies.update', editing.value.id), { preserveScroll: true, onSuccess: () => { editing.value = null } })
}

// ── Row actions ───────────────────────────────────────────────────
const open = (s) => router.get(route('ap.studies.show', s.id))
const duplicate = (s) => router.post(route('ap.studies.duplicate', s.id), {}, { preserveScroll: true })
const setStatus = (s, status) => router.put(route('ap.studies.update', s.id), { status }, { preserveScroll: true })

const deleting = ref(null)
const sharing = ref(null)
function doDelete() {
    router.delete(route('ap.studies.destroy', deleting.value.id), { preserveScroll: true, onFinish: () => { deleting.value = null } })
}

// ── Grouping by year, as in the V8 list ──────────────────────────
const yearOf = (s) => (s.start_ym || '').slice(0, 4) || '—'
const groups = computed(() => {
    const m = new Map()
    visible.value.forEach((s) => { const y = yearOf(s); if (!m.has(y)) m.set(y, []); m.get(y).push(s) })
    return [...m.entries()].sort((a, b) => b[0].localeCompare(a[0])).map(([year, rows]) => ({
        year,
        rows,
        complete: rows.filter((r) => r.complete === 'complete').length,
        partial: rows.filter((r) => r.complete === 'partial').length,
    }))
})
const folded = ref({})
const toggleYear = (y) => { folded.value = { ...folded.value, [y]: !folded.value[y] } }

// ── Progress, who and when ──────────────────────────────────
const stepName = (k) => { const st = STEPS.find((x) => x.key === k); return st ? L(st.en, st.ar) : k }
const segState = (g) => ({ done: L('entered', 'مُدخلة'), auto: L('worked out', 'محسوبة'), empty: L('not yet', 'لم تبدأ') }[g.state])
const COMPLETE = {
    complete: { cls: 'b-green', en: 'Complete', ar: 'مكتملة' },
    partial:  { cls: 'b-amber', en: 'In progress', ar: 'قيد الإعداد' },
    none:     { cls: '',        en: 'Not started', ar: 'لم تبدأ' },
}
const completeBadge = (s) => COMPLETE[s.complete] || COMPLETE.none
const completeText = (s) => {
    const c = completeBadge(s)
    return L(c.en, c.ar)
}
const progressNote = (s) => {
    if (s.complete === 'complete') return L('All steps done', 'كل الخطوات مكتملة')
    if (s.complete === 'none') return L('No step entered yet', 'لم تُدخل أي خطوة بعد')
    return L(`${s.done ?? 0} of ${s.total ?? 9} steps`, `${s.done ?? 0} من ${s.total ?? 9} خطوة`)
}
const who = (o) => (o ? (isRtl.value ? (o.ar || o.en) : (o.en || o.ar)) : '') || '—'
const ago = (iso) => {
    if (!iso) return '—'
    const t = new Date(iso).getTime()
    const mins = Math.round((Date.now() - t) / 60000)
    const rtf = new Intl.RelativeTimeFormat(lang.value, { numeric: 'auto' })
    if (mins < 60) return rtf.format(-Math.max(mins, 0), 'minute')
    if (mins < 60 * 24) return rtf.format(-Math.round(mins / 60), 'hour')
    if (mins < 60 * 24 * 7) return rtf.format(-Math.round(mins / 60 / 24), 'day')
    return dateLabel(iso)
}

// ── The "more" menu: placed on the screen itself, so the table can never clip it ──
function placeMenu(e) {
    const d = e.target
    if (!d.open) return
    document.querySelectorAll('details.more[open]').forEach((o) => { if (o !== d) o.removeAttribute('open') })
    const menu = d.querySelector('.menu')
    const r = d.querySelector('summary').getBoundingClientRect()
    const h = menu.offsetHeight
    menu.style.top = (r.bottom + 4 + h > window.innerHeight ? Math.max(8, r.top - h - 4) : r.bottom + 4) + 'px'
    if (isRtl.value) { menu.style.left = r.left + 'px'; menu.style.right = 'auto' } else { menu.style.right = (window.innerWidth - r.right) + 'px'; menu.style.left = 'auto' }
}
const closeMenus = () => document.querySelectorAll('details.more[open]').forEach((o) => o.removeAttribute('open'))
const outside = (e) => { if (!e.target.closest?.('details.more')) closeMenus() }
onMounted(() => { document.addEventListener('click', outside); window.addEventListener('scroll', closeMenus, true); window.addEventListener('resize', closeMenus) })
onBeforeUnmount(() => { document.removeEventListener('click', outside); window.removeEventListener('scroll', closeMenus, true); window.removeEventListener('resize', closeMenus) })

// ── Opening a study at a given page ───────────────────────────────
const goTo = (s, query = {}) => router.get(route('ap.studies.show', s.id), query)
const results = (s) => goTo(s, { step: 'sum' })
const actuals = (s) => goTo(s, { step: 'var', sub: 'act' })
const variance = (s) => goTo(s, { step: 'var' })

const filled = (s) => [
    { k: 'plan', l: L('Forecast', 'التوقعات') },
    { k: 'fin',  l: L('Financial plan', 'الخطة المالية') },
    { k: 'var',  l: L('Variance', 'الانحرافات') },
].map((x) => ({ ...x, on: !!s.docs?.[x.k] }))
</script>

<template>
    <Head :title="L('Financial Studies', 'الدراسات المالية')" />

    <AnalysisLayout active="studies" :company="company" :multiple="multiple" :launcher-url="launcherUrl">
        <div class="pagehead">
            <div>
                <h2>{{ L('Financial Studies', 'الدراسات المالية') }}</h2>
                <p class="lead mb0">
                    {{ L('Plan the herd, the costs and the cash for the coming months. Each study has its own assumptions, scenarios and variance, so you can keep several side by side.',
                         'خطط للقطيع والتكاليف والنقدية للأشهر القادمة. لكل دراسة افتراضاتها وسيناريوهاتها وانحرافاتها، لذا يمكنك الاحتفاظ بعدة دراسات معاً.') }}
                </p>
            </div>
            <div class="actions">
                <button v-if="can.create" class="btn btn-amber" type="button" data-act="new" @click="openCreate">
                    {{ L('New study', 'دراسة جديدة') }}
                </button>
            </div>
        </div>

        <div class="row mb2" style="align-items:center">
            <div class="seg" role="group" :aria-label="L('Show', 'عرض')">
                <button class="btn" :class="{ 'btn-line': view !== 'current' }" type="button" data-view="current" @click="view = 'current'">{{ L('Current', 'الحالية') }}</button>
                <button class="btn" :class="{ 'btn-line': view !== 'archived' }" type="button" data-view="archived" @click="view = 'archived'">
                    {{ L('Archived', 'المؤرشفة') }}<template v-if="archivedCount"> ({{ archivedCount }})</template>
                </button>
                <button class="btn" :class="{ 'btn-line': view !== 'all' }" type="button" data-view="all" @click="view = 'all'">{{ L('All', 'الكل') }}</button>
            </div>
            <input v-model="search" class="inp" style="max-width:260px" type="search" data-field="search"
                   :placeholder="L('Search by name', 'بحث بالاسم')" :aria-label="L('Search by name', 'بحث بالاسم')" />
            <span class="mute small">{{ visible.length }} / {{ studies.length }}</span>
        </div>

        <!-- Nothing yet -->
        <div v-if="!studies.length" class="empty" data-part="empty">
            <b>{{ L('No study yet.', 'لا توجد دراسة بعد.') }}</b>
            <p class="mute">
                {{ L('A study holds the assumptions, purchase plan, feeding, costs and funding of one plan. Create the first one to begin.',
                     'تحتوي الدراسة على الافتراضات وخطة الشراء والتغذية والتكاليف والتمويل لخطة واحدة. أنشئ الأولى للبدء.') }}
            </p>
            <button v-if="can.create" class="btn btn-amber" type="button" data-act="new-empty" @click="openCreate">{{ L('New study', 'دراسة جديدة') }}</button>
        </div>

        <div v-else-if="!visible.length" class="empty" data-part="no-match">
            <b>{{ L('No study matches.', 'لا توجد دراسة مطابقة.') }}</b>
        </div>

        <div v-else class="ygroups" data-part="groups">
            <section v-for="g in groups" :key="g.year" class="ygroup" :data-year="g.year">
                <header class="yhead">
                    <button type="button" class="ytoggle" :aria-expanded="!folded[g.year]" data-act="fold" @click="toggleYear(g.year)">
                        <span class="chev" :class="{ shut: folded[g.year] }" aria-hidden="true">▾</span>
                        <span class="ypill" data-part="year">{{ g.year }}</span>
                        <span class="mute small" data-part="year-count">{{ g.rows.length }} {{ g.rows.length === 1 ? L('study', 'دراسة') : L('studies', 'دراسات') }}</span>
                    </button>
                    <span class="grow"></span>
                    <span v-if="g.complete" class="badge b-green" data-part="year-complete">{{ g.complete }} {{ L('Complete', 'مكتملة') }}</span>
                    <span v-if="g.partial" class="badge b-amber" data-part="year-partial">{{ g.partial }} {{ L('In progress', 'قيد الإعداد') }}</span>
                </header>

                <div v-show="!folded[g.year]" class="tw nomax ytable">
                    <table data-part="table">
                        <thead>
                            <tr>
                                <th class="text-start">{{ L('Study Name', 'اسم الدراسة') }}</th>
                                <th class="text-start">{{ L('Period', 'الفترة') }}</th>
                                <th class="text-start">{{ L('Progress', 'التقدم') }}</th>
                                <th class="text-start">{{ L('Created / Modified', 'أُنشئت / عُدّلت') }}</th>
                                <th class="text-end">{{ L('Actions', 'إجراءات') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in g.rows" :key="s.id" :data-study="s.id">
                                <td class="text-start">
                                    <a :href="route('ap.studies.show', s.id)" data-act="open-link" @click.prevent="open(s)"><b>{{ s.name }}</b></a>
                                    <div v-if="s.notes" class="mute small">{{ s.notes }}</div>
                                    <div class="mute small" data-part="meta">
                                        <span data-part="scenario">{{ scenText(s.scenario) }}</span> ·
                                        <span class="badge" :class="STATUS[s.status]?.cls" data-part="status">{{ statusText(s.status) }}</span>
                                    </div>
                                </td>
                                <td class="text-start nowrap" data-part="period">
                                    <b>{{ ymLabel(s.start_ym) }}</b>
                                    <div class="mute small">→ {{ ymLabel(s.end_ym) }}<span class="mute"> ({{ s.months }} {{ L('months', 'شهراً') }})</span></div>
                                </td>
                                <td class="text-start" data-part="progress">
                                    <div class="segbar" role="img" :aria-label="progressNote(s)">
                                        <i v-for="p in (s.progress || [])" :key="p.key" :class="'s-' + p.state" :title="stepName(p.key) + ' — ' + segState(p)" :data-seg="p.key + ':' + p.state"></i>
                                    </div>
                                    <div class="prog-note">
                                        <span class="badge" :class="completeBadge(s).cls" data-part="complete">{{ completeText(s) }}</span>
                                        <span class="mute small" data-part="progress-note">{{ progressNote(s) }}</span>
                                    </div>
                                </td>
                                <td class="text-start small" data-part="who">
                                    <div data-part="created"><span class="mute">+</span> {{ dateLabel(s.created_at) }} · <b>{{ who(s.created_by_name) }}</b></div>
                                    <div data-part="modified"><span class="mute">✎</span> {{ ago(s.modified_at || s.updated_at) }} · <b>{{ who(s.modified_by_name) }}</b></div>
                                </td>
                                <td class="text-end">
                                    <div class="acts-cell">
                                        <button v-if="can.edit" class="btn btn-line sm pen" type="button" data-act="edit" :title="L('Edit', 'تعديل')" :aria-label="L('Edit', 'تعديل')" @click="openEdit(s)">✎</button>
                                        <button class="btn btn-line sm" type="button" data-act="results" @click="results(s)">{{ L('Results', 'النتائج') }}</button>
                                        <button class="btn btn-line sm" type="button" data-act="actuals" @click="actuals(s)">{{ L('Actuals', 'الفعلي') }}</button>
                                        <button class="btn btn-line sm" type="button" data-act="variance" @click="variance(s)">{{ L('Variance', 'الانحرافات') }}</button>
                                        <button class="btn btn-line sm" type="button" data-act="open" @click="open(s)">{{ L('Open', 'فتح') }}</button>
                                        <button v-if="can.create" class="btn btn-line sm pen" type="button" data-act="duplicate" :title="L('Make a copy', 'نسخ الدراسة')" :aria-label="L('Make a copy', 'نسخ الدراسة')" @click="duplicate(s)">⧉</button>
                                        <button v-if="can.delete" class="btn btn-line sm pen x" type="button" data-act="delete" :title="L('Delete', 'حذف')" :aria-label="L('Delete', 'حذف')" @click="deleting = s">✕</button>
                                        <details class="more" data-part="more" @toggle="placeMenu">
                                            <summary class="btn btn-line sm pen" :aria-label="L('More', 'المزيد')" :title="L('More', 'المزيد')">⋯</summary>
                                            <div class="menu" @click="closeMenus">
                                                <button v-if="can.edit" class="btn btn-line sm" type="button" data-act="share" @click="sharing = s">{{ L('Share', 'مشاركة') }}</button>
                                                <button v-if="can.edit && s.status !== 'archived'" class="btn btn-line sm" type="button" data-act="archive" @click="setStatus(s, 'archived')">{{ L('Archive', 'أرشفة') }}</button>
                                                <button v-if="can.edit && s.status === 'archived'" class="btn btn-line sm" type="button" data-act="restore" @click="setStatus(s, 'draft')">{{ L('Restore', 'استعادة') }}</button>
                                            </div>
                                        </details>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- New study -->
        <div v-if="creating" class="modal-bg" role="dialog" aria-modal="true" data-dialog="create">
            <form class="modal" @submit.prevent="submitCreate">
                <h3>{{ L('New study', 'دراسة جديدة') }}</h3>
                <div class="fld">
                    <label for="st-name">{{ L('Name', 'الاسم') }}</label>
                    <input id="st-name" v-model="createForm.name" class="inp" type="text" maxlength="150" autofocus data-field="name" />
                    <div v-if="createForm.errors.name" class="err-txt" data-err="name">{{ createForm.errors.name }}</div>
                </div>
                <div class="fld">
                    <label for="st-notes">{{ L('Notes (optional)', 'ملاحظات (اختياري)') }}</label>
                    <textarea dir="auto" id="st-notes" v-model="createForm.notes" class="inp" rows="2" maxlength="2000" data-field="notes"></textarea>
                </div>
                <div class="row" style="align-items:flex-end">
                    <div class="fld">
                        <label for="st-start">{{ L('Plan starts', 'بداية الخطة') }}</label>
                        <input id="st-start" v-model="createForm.start_ym" class="inp" type="month" data-field="start_ym" />
                        <div v-if="createForm.errors.start_ym" class="err-txt">{{ createForm.errors.start_ym }}</div>
                    </div>
                    <div class="fld">
                        <label for="st-n">{{ L('Plan length', 'مدة الخطة') }}</label>
                        <select id="st-n" v-model.number="createForm.months" class="sel" data-field="months">
                            <option v-for="n in lengths" :key="n" :value="n">{{ n }} {{ L('months', 'شهراً') }}</option>
                        </select>
                        <div v-if="createForm.errors.months" class="err-txt">{{ createForm.errors.months }}</div>
                    </div>
                    <div class="fld">
                        <label for="st-scen">{{ L('Scenario', 'السيناريو') }}</label>
                        <select id="st-scen" v-model="createForm.scenario" class="sel" data-field="scenario">
                            <option v-for="k in ['low', 'base', 'high']" :key="k" :value="k">{{ scenText(k) }}</option>
                        </select>
                    </div>
                </div>
                <div class="acts">
                    <button class="btn btn-line" type="button" data-act="cancel" @click="creating = false">{{ L('Cancel', 'إلغاء') }}</button>
                    <button class="btn btn-amber" type="submit" data-act="create" :disabled="createForm.processing">{{ L('Create study', 'إنشاء الدراسة') }}</button>
                </div>
            </form>
        </div>

        <!-- Edit -->
        <div v-if="editing" class="modal-bg" role="dialog" aria-modal="true" data-dialog="edit">
            <form class="modal" @submit.prevent="submitEdit">
                <h3>{{ L('Edit study', 'تعديل الدراسة') }}</h3>
                <div class="fld">
                    <label for="ed-name">{{ L('Name', 'الاسم') }}</label>
                    <input id="ed-name" v-model="editForm.name" class="inp" type="text" maxlength="150" data-field="name" />
                    <div v-if="editForm.errors.name" class="err-txt" data-err="name">{{ editForm.errors.name }}</div>
                </div>
                <div class="fld">
                    <label for="ed-notes">{{ L('Notes', 'ملاحظات') }}</label>
                    <textarea dir="auto" id="ed-notes" v-model="editForm.notes" class="inp" rows="2" maxlength="2000" data-field="notes"></textarea>
                </div>
                <div class="fld">
                    <label for="ed-status">{{ L('Status', 'الحالة') }}</label>
                    <select id="ed-status" v-model="editForm.status" class="sel" data-field="status">
                        <option v-for="k in ['draft', 'active', 'archived']" :key="k" :value="k">{{ statusText(k) }}</option>
                    </select>
                </div>
                <div class="acts">
                    <button class="btn btn-line" type="button" data-act="cancel" @click="editing = null">{{ L('Cancel', 'إلغاء') }}</button>
                    <button class="btn btn-amber" type="submit" data-act="save" :disabled="editForm.processing">{{ L('Save', 'حفظ') }}</button>
                </div>
            </form>
        </div>

        <!-- Share links of one study -->
        <div v-if="sharing" class="modal-bg" role="dialog" aria-modal="true" data-dialog="share">
            <div class="modal">
                <h3>{{ L('Share', 'مشاركة') }} — {{ sharing.name }}</h3>
                <SharePanel :study-id="sharing.id" :study-name="sharing.name" :can-edit="!!can.edit" />
                <div class="acts">
                    <button class="btn btn-line" type="button" data-act="close-share" @click="sharing = null">{{ L('Close', 'إغلاق') }}</button>
                </div>
            </div>
        </div>

        <!-- Delete -->
        <div v-if="deleting" class="modal-bg" role="dialog" aria-modal="true" data-dialog="delete">
            <div class="modal">
                <h3>{{ L('Delete this study?', 'حذف هذه الدراسة؟') }}</h3>
                <p>
                    <b>{{ deleting.name }}</b> —
                    {{ L('everything entered in it is deleted for good, and so are its share links. To keep it but hide it, archive it instead.',
                         'سيتم حذف كل ما أُدخل فيها نهائياً، وكذلك روابط مشاركتها. للاحتفاظ بها مع إخفائها، قم بأرشفتها بدلاً من ذلك.') }}
                </p>
                <div class="acts">
                    <button class="btn btn-line" type="button" data-act="cancel" @click="deleting = null">{{ L('Cancel', 'إلغاء') }}</button>
                    <button class="btn btn-red" type="button" data-act="delete-ok" @click="doDelete">{{ L('Delete', 'حذف') }}</button>
                </div>
            </div>
        </div>
    </AnalysisLayout>
</template>
