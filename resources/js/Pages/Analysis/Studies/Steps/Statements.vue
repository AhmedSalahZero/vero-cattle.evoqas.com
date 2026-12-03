<script setup>
/**
 * Steps/Statements.vue — step 12: Financial Statements (port of V8 finStm)
 * Component Plan
 *  1. Props   — doc (the useFinDoc object: stm figures from the server, meta.months), canEdit (not used: nothing is typed here)
 *  2. Actions — switch between Income Statement / Balance Sheet / Cash Flow; switch between months and years;
 *               download the three statements as Excel (owner pages only: needs the study id)
 *  3. Content — KPI strip · statement table (heading rows, line rows, subtotals, totals, % row) · total column on the flow statements ·
 *               balance badge ("Balances" / "Out of balance by …")
 *  4. Filters — statement and period only
 *  5. Permissions — read-only for everyone
 *  6. Mobile/RTL — the table scrolls sideways with the line name column kept first; numbers stay left-to-right; month names follow the page language
 * Nothing is calculated in the browser: every line, subtotal and total comes from the server.
 */
import { computed, ref } from 'vue'
import { useLocale } from '@/Composables/useLocale'
import KpiStrip from '../Fields/KpiStrip.vue'
import { downloadFile } from '../studyApi.js'
import { pfmt } from '../planFormat.js'

const props = defineProps({ doc: Object, canEdit: Boolean, studyId: { type: Number, default: null } })
const { isRtl, locale } = useLocale()
const L = (en, ar) => (isRtl.value ? ar : en)
const lang = computed(() => (locale.value === 'ar' ? 'ar-EG' : 'en-GB'))
const f = (n, d = 0) => (n === null || n === undefined ? '' : pfmt(n, d, lang.value))
const ymLabel = (ym) => { if (!ym) return ''; const [y, m] = ym.split('-').map(Number); return new Intl.DateTimeFormat(lang.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, 1))) }

const S = computed(() => props.doc.stm.value)
const which = ref('IS')
const per = ref('month')

const NAMES = {
    rev: ['Revenue', 'الإيرادات'], cPur: ['Livestock purchase cost', 'تكلفة شراء الماشية'], cFeed: ['Feed cost', 'تكلفة العلف'], cMed: ['Medicine and vaccines', 'الأدوية واللقاحات'], lab: ['Direct labour', 'العمالة المباشرة'],
    mloss: ['Mortality loss', 'خسائر النفوق'], cOth: ['Other cost of sales', 'تكاليف مبيعات أخرى'], cos: ['Cost of sales', 'تكلفة المبيعات'], gp: ['Gross profit', 'مجمل الربح'], gm: ['Gross margin %', 'هامش مجمل الربح ٪'],
    smSal: ['Sales and marketing salaries', 'مرتبات المبيعات والتسويق'], mkt: ['Marketing', 'التسويق'], sal: ['Sales expenses', 'مصروفات المبيعات'], sm: ['Sales and marketing', 'المبيعات والتسويق'],
    gaSal: ['General salaries', 'المرتبات العمومية'], gen: ['General and administrative', 'عمومية وإدارية'], ga: ['General and administrative expenses', 'المصروفات العمومية والإدارية'], ebitda: ['EBITDA', 'الأرباح قبل الفوائد والضريبة والإهلاك'],
    dep: ['Depreciation', 'الإهلاك'], ebit: ['EBIT (operating profit)', 'الربح التشغيلي'], other: ['Other income (expense)', 'إيرادات (مصروفات) أخرى'], fin: ['Finance cost (interest)', 'تكلفة التمويل (الفوائد)'], pbt: ['Profit before tax', 'الربح قبل الضريبة'],
    tax: ['Income tax', 'ضريبة الدخل'], ni: ['Net income', 'صافي الدخل'],
    cash: ['Cash and banks', 'النقد والبنوك'], ar: ['Trade receivables', 'ذمم العملاء'], inv: ['Livestock inventory', 'مخزون الماشية'], feedInv: ['Feed and medicine stock', 'مخزون العلف والأدوية'], prepay: ['Prepaid expenses', 'مصروفات مقدمة'],
    othCA: ['Other current assets', 'أصول متداولة أخرى'], tca: ['Total current assets', 'إجمالي الأصول المتداولة'], land: ['Land', 'أراضٍ'], build: ['Buildings and pens', 'مبانٍ وحظائر'], mach: ['Machinery and vehicles', 'آلات ومركبات'],
    accDep: ['Accumulated depreciation', 'مجمع الإهلاك'], onc: ['Other non-current assets', 'أصول غير متداولة أخرى'], nca: ['Total non-current assets', 'إجمالي الأصول غير المتداولة'], assets: ['Total assets', 'إجمالي الأصول'],
    ap: ['Trade payables', 'الموردون'], accrued: ['Accrued expenses', 'مصروفات مستحقة'], taxPay: ['Taxes payable', 'ضرائب مستحقة'], othCL: ['Other current liabilities', 'التزامات متداولة أخرى'], intPay: ['Interest owed', 'فوائد مستحقة'],
    stLoans: ['Loans due within 12 months and facility', 'قروض مستحقة خلال 12 شهراً والتسهيل'], tcl: ['Total current liabilities', 'إجمالي الالتزامات المتداولة'], ltLoans: ['Loans due after 12 months', 'قروض مستحقة بعد 12 شهراً'], liab: ['Total liabilities', 'إجمالي الالتزامات'],
    paidIn: ['Paid-up capital', 'رأس المال المدفوع'], legal: ['Legal reserve', 'الاحتياطي القانوني'], re: ['Retained earnings', 'الأرباح المحتجزة'], othEq: ['Other equity', 'حقوق ملكية أخرى'], equity: ['Total equity', 'إجمالي حقوق الملكية'],
    check: ['Check: assets − liabilities − equity', 'فحص: الأصول − الالتزامات − حقوق الملكية'],
    coll: ['Collected from customers', 'محصّل من العملاء'], othRecv: ['Other receipts', 'مقبوضات أخرى'], supp: ['Paid to suppliers', 'مدفوع للموردين'], emp: ['Paid to employees', 'مدفوع للعاملين'], othPay: ['Other payments', 'مدفوعات أخرى'],
    intp: ['Interest paid', 'فوائد مدفوعة'], taxp: ['Taxes paid', 'ضرائب مدفوعة'], cfo: ['Cash from operations', 'النقد من التشغيل'], capex: ['Fixed assets purchased', 'أصول ثابتة مشتراة'], disp: ['Fixed assets sold', 'أصول ثابتة مباعة'],
    cfi: ['Cash from investing', 'النقد من الاستثمار'], draw: ['Loans drawn', 'قروض مسحوبة'], rep: ['Loan repayments', 'سداد القروض'], fac: ['Funding facility (drawn) repaid', 'تسهيل التمويل (سحب) سداد'], eq: ['Capital in (dividends out)', 'رأس مال داخل (توزيعات خارجة)'],
    cff: ['Cash from financing', 'النقد من التمويل'], net: ['Net change in cash', 'صافي التغير في النقد'], open: ['Opening cash', 'النقد في بداية الفترة'], close: ['Closing cash', 'النقد في نهاية الفترة'],
}
const nameOf = (id) => (String(id).startsWith('rev|') ? String(id).slice(4) : NAMES[id] ? L(NAMES[id][0], NAMES[id][1]) : id)
// section headings printed above the first row of each group
const HEADS = {
    IS: { rev: ['Revenue', 'الإيرادات'], cPur: ['Cost of sales', 'تكلفة المبيعات'], smSal: ['Sales and marketing', 'المبيعات والتسويق'], gaSal: ['General and administrative', 'العمومية والإدارية'], dep: ['Below EBITDA', 'ما دون EBITDA'] },
    BS: { cash: ['Current assets', 'الأصول المتداولة'], land: ['Non-current assets', 'الأصول غير المتداولة'], ap: ['Current liabilities', 'الالتزامات المتداولة'], ltLoans: ['Non-current liabilities', 'الالتزامات غير المتداولة'], paidIn: ['Equity', 'حقوق الملكية'] },
    CF: { coll: ['Operating activities', 'الأنشطة التشغيلية'], capex: ['Investing activities', 'الأنشطة الاستثمارية'], draw: ['Financing activities', 'الأنشطة التمويلية'], net: ['Cash', 'النقد'] },
}
const TITLES = { IS: ['Income Statement', 'قائمة الدخل'], BS: ['Balance Sheet', 'الميزانية'], CF: ['Cash Flow', 'التدفقات النقدية'] }

const rows = computed(() => (S.value ? S.value[which.value] : []))
const cols = computed(() => (per.value === 'month' ? (S.value?.ms || []).map(ymLabel) : S.value?.years || []))
const vals = (r) => (per.value === 'month' ? r.m : r.y)
const isFlow = computed(() => which.value !== 'BS')
const fmtCell = (r, v) => (r.kind === 'pct' ? (v === null || v === undefined ? '' : f(v, 1) + '%') : f(v))
const headOf = (r) => { const h = HEADS[which.value][r.id]; return h ? L(h[0], h[1]) : null }
const outOfBalance = computed(() => (S.value?.check || []).reduce((m, v) => Math.max(m, Math.abs(v)), 0))
const balanced = computed(() => outOfBalance.value < 1)
// the three statements (income statement, balance sheet, cash flow), by year and by month, as one Excel sheet
const xlsx = () => downloadFile(route('ap.studies.book', { study: props.studyId, lang: locale.value === 'ar' ? 'ar' : 'en', sections: ['stm'] }))
const colspan = computed(() => cols.value.length + 2)
</script>

<template>
    <div v-if="S" data-part="statements">
        <KpiStrip :kpi="S.kpi" :months="S.ms" />
        <div class="row" style="gap:10px;flex-wrap:wrap;margin:8px 0;align-items:center">
            <div class="seg" role="group" data-part="stm-which">
                <button v-for="k in ['IS', 'BS', 'CF']" :key="k" class="btn sm" :class="{ 'btn-line': which !== k }" type="button" :data-which="k" @click="which = k">{{ L(TITLES[k][0], TITLES[k][1]) }}</button>
            </div>
            <div class="seg" role="group" data-part="stm-period">
                <button class="btn sm" :class="{ 'btn-line': per !== 'month' }" type="button" data-per="month" @click="per = 'month'">{{ L('By month', 'بالشهر') }}</button>
                <button class="btn sm" :class="{ 'btn-line': per !== 'year' }" type="button" data-per="year" @click="per = 'year'">{{ L('By year', 'بالسنة') }}</button>
            </div>
            <button v-if="studyId" class="btn btn-line sm" type="button" data-act="stm-xlsx" @click="xlsx">{{ L('Download the three statements as Excel', 'تحميل القوائم الثلاث في Excel') }}</button>
            <span class="badge" :class="balanced ? 'b-green' : 'b-red'" data-part="balance-badge">{{ balanced ? L('✓ Balance sheet balances every month', '✓ الميزانية متوازنة في كل الأشهر') : L('✗ Out of balance by up to ', '✗ غير متوازنة بفارق يصل إلى ') + f(outOfBalance) }}</span>
        </div>
        <div class="card">
            <h3>{{ L(TITLES[which][0], TITLES[which][1]) }} <span class="small mute">(EGP)</span></h3>
            <div class="tw nomax" style="overflow-x:auto"><table data-part="stm-table" :data-stm="which">
                <thead><tr><th>{{ L('Line', 'البند') }}</th><th v-for="c in cols" :key="c" class="num">{{ c }}</th><th v-if="isFlow" class="num">{{ L('Total', 'الإجمالي') }}</th></tr></thead>
                <tbody>
                    <template v-for="r in rows" :key="r.id">
                        <tr v-if="headOf(r)" class="head" data-part="stm-head"><td :colspan="colspan">{{ headOf(r) }}</td></tr>
                        <tr :class="{ tot: r.kind === 'total', sub: r.kind === 'sub' || r.kind === 'typerev', typerev: r.kind === 'typerev', pct: r.kind === 'pct' }" :data-line="r.id">
                            <td :style="r.kind === 'typerev' ? 'padding-inline-start:28px' : null">{{ nameOf(r.id) }}</td>
                            <td v-for="(v, j) in vals(r)" :key="j" class="num" :class="{ neg: r.kind !== 'pct' && v < 0 }">{{ fmtCell(r, v) }}</td>
                            <td v-if="isFlow" class="num" data-v="total">{{ r.t === null || r.t === undefined ? '' : f(r.t) }}</td>
                        </tr>
                    </template>
                </tbody>
            </table></div>
        </div>
    </div>
    <div v-else class="mute" data-part="stm-loading">{{ L('Working out the statements…', 'جارٍ حساب القوائم…') }}</div>
</template>
