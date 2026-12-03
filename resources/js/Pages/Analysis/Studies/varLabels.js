// varLabels.js — English and Arabic names of the variance lines (the server sends English names; names of cattle types,
// feed items and expenses are the user's own and are shown as they are)

const ROW = {
    rev: ['Revenue: cattle sales', 'الإيرادات: مبيعات المواشي'],
    'rev|x': ['Not split by type (from the statements)', 'غير موزعة حسب النوع (من القوائم)'],
    cos: ['Cost of sales', 'تكلفة المبيعات'],
    'cos|cPur': ['Cattle purchase cost of the head sold', 'تكلفة شراء الرؤوس المباعة'],
    'cos|feed': ['Feed eaten by the herd', 'العلف الذي أكله القطيع'],
    'cos|med': ['Medicine and vaccination', 'الأدوية والتطعيم'],
    'cos|mloss': ['Mortality loss', 'خسائر النفوق'],
    'cos|lab': ['Direct labor (Operations salaries)', 'العمالة المباشرة (مرتبات التشغيل)'],
    'cos|r': ['Not itemised (from the statements)', 'غير مفصّلة (من القوائم)'],
    gp: ['Gross profit', 'مجمل الربح'],
    sm: ['Selling and marketing expenses', 'مصروفات البيع والتسويق'],
    'sm|sal': ['Salaries', 'المرتبات'],
    'sm|r': ['Not itemised (from the statements)', 'غير مفصّلة (من القوائم)'],
    ga: ['General and administrative expenses', 'المصروفات العمومية والإدارية'],
    'ga|sal': ['Salaries', 'المرتبات'],
    'ga|r': ['Not itemised (from the statements)', 'غير مفصّلة (من القوائم)'],
    ebitda: ['EBITDA', 'الأرباح قبل الفوائد والضريبة والإهلاك'],
    't|dep': ['Depreciation', 'الإهلاك'],
    't|oth': ['Other income / (expense)', 'إيرادات / (مصروفات) أخرى'],
    't|fin': ['Finance cost (interest)', 'تكلفة التمويل (الفوائد)'],
    't|tax': ['Income tax', 'ضريبة الدخل'],
    ni: ['Net income', 'صافي الدخل'],
    hb: ['Head bought', 'الرؤوس المشتراة'],
    he: ['Purchase cost of the head bought (EGP)', 'تكلفة شراء الرؤوس المشتراة (جنيه)'],
    hs: ['Head sold', 'الرؤوس المباعة'],
    hw: ['Average sale weight (kg per head)', 'متوسط وزن البيع (كجم للرأس)'],
    hp: ['Selling price (EGP per kg)', 'سعر البيع (جنيه للكيلو)'],
    hq: ['Purchase price (EGP per kg bought)', 'سعر الشراء (جنيه للكيلو المشترى)'],
    hd: ['Head died', 'الرؤوس النافقة'],
    fe: ['Feed purchased (EGP)', 'العلف المشترى (جنيه)'],
    fq: ['Feed purchased (quantity)', 'العلف المشترى (الكمية)'],
}

/** The name of a grid row in the page language. */
export function rowName(row, ar) {
    const k = ROW[row.id]
    if (k) return ar ? k[1] : k[0]
    if (ar && row.label.startsWith('Other direct: ')) return 'مباشرة أخرى: ' + row.label.slice('Other direct: '.length)
    return row.label
}

const LINE = {
    bought: ['Head bought', 'الرؤوس المشتراة'],
    sold: ['Head sold', 'الرؤوس المباعة'],
    saleW: ['Average sale weight (kg per head)', 'متوسط وزن البيع (كجم للرأس)'],
    adg: ['Daily gain (kg per head per day)', 'الزيادة اليومية (كجم للرأس يومياً)'],
    died: ['Mortality (head died)', 'النفوق (الرؤوس النافقة)'],
    mortRate: ['Implied mortality rate (% of the average planned herd)', 'معدل النفوق الضمني (٪ من متوسط القطيع المخطط)'],
    sellPpk: ['Selling price per kg (EGP)', 'سعر البيع للكيلو (جنيه)'],
    buyPpk: ['Purchase price per kg (EGP)', 'سعر الشراء للكيلو (جنيه)'],
    feed: ['Feed cost (EGP): plan = eaten, actual = feed expenses', 'تكلفة العلف (جنيه): الخطة = المأكول، الفعلي = مصروفات العلف'],
    rev: ['Revenue', 'الإيرادات'],
    cos: ['Cost of sales', 'تكلفة المبيعات'],
    gp: ['Gross profit', 'مجمل الربح'],
    sm: ['Selling and marketing expenses', 'مصروفات البيع والتسويق'],
    ga: ['General and administrative expenses', 'المصروفات العمومية والإدارية'],
    ebitda: ['EBITDA', 'الأرباح قبل الفوائد والضريبة والإهلاك'],
    ni: ['Net income', 'صافي الدخل'],
    cash: ['Cash at month end', 'النقد في نهاية الشهر'],
}
export const lineName = (k, ar) => (LINE[k] ? LINE[k][ar ? 1 : 0] : k)
export const LINE_GROUP = {
    bought: 'Herd', sold: 'Herd', saleW: 'Herd', adg: 'Herd', died: 'Herd', mortRate: 'Herd', sellPpk: 'Herd', buyPpk: 'Herd', feed: 'Herd',
}
export const groupName = (k, ar) => (k === 'Herd' ? (ar ? 'القطيع' : 'Herd') : (ar ? 'قائمة الدخل والنقد' : 'Income statement and cash'))

/** The herd figures typed for each cattle type: field, English name, Arabic name, English unit, Arabic unit */
export const HERD_FIELDS = [
    ['bh', 'Head bought', 'الرؤوس المشتراة', 'head', 'رأس', 0],
    ['bkg', 'Total weight bought', 'إجمالي وزن المشتريات', 'kg, all head', 'كجم، كل الرؤوس', 0],
    ['be', 'Total purchase cost', 'إجمالي تكلفة الشراء', 'EGP, all head', 'جنيه، كل الرؤوس', 0],
    ['sh', 'Head sold', 'الرؤوس المباعة', 'head', 'رأس', 0],
    ['skg', 'Total weight sold', 'إجمالي وزن المبيعات', 'kg, all head', 'كجم، كل الرؤوس', 0],
    ['se', 'Total sales revenue', 'إجمالي إيراد المبيعات', 'EGP, all head', 'جنيه، كل الرؤوس', 0],
    ['d', 'Head died', 'الرؤوس النافقة', 'head', 'رأس', 0],
]
export const COS_LINES = [
    ['cPur', 'Cattle purchase cost of the head sold', 'تكلفة شراء الرؤوس المباعة', 'The purchase cost of the head sold in the month, not of the head bought.', 'تكلفة شراء الرؤوس المباعة في الشهر، وليس المشتراة.'],
    ['feed', 'Feed eaten by the herd', 'العلف الذي أكله القطيع', 'If left blank, the feed bought in step 2 is used.', 'إن تُرك فارغاً يُستخدم العلف المشترى المدخل في الخطوة 2.'],
    ['med', 'Medicine and vaccination', 'الأدوية والتطعيم', '', ''],
    ['mloss', 'Mortality loss', 'خسائر النفوق', '', ''],
]
export const TAIL_LINES = [
    ['dep', 'Depreciation', 'الإهلاك', '', ''],
    ['oth', 'Other income / (expense)', 'إيرادات / (مصروفات) أخرى', 'Positive for a gain, negative for a loss.', 'موجب للربح وسالب للخسارة.'],
    ['fin', 'Finance cost (interest)', 'تكلفة التمويل (الفوائد)', '', ''],
    ['tax', 'Income tax', 'ضريبة الدخل', '', ''],
]
export const ET_LABEL = {
    COGS: ['Other direct costs (cost of sales)', 'تكاليف مباشرة أخرى (تكلفة المبيعات)'],
    Marketing: ['Marketing', 'التسويق'],
    Sales: ['Commission and delivery', 'العمولة والتوصيل'],
    General: ['General and administrative', 'عمومية وإدارية'],
}

/** Decimals shown and whether the figure is a percentage, for each analysis line */
export const LINE_META = {
    bought: { d: 0 }, sold: { d: 0 }, saleW: { d: 0 }, adg: { d: 2 }, died: { d: 0 }, mortRate: { d: 2, pct: true }, sellPpk: { d: 2 }, buyPpk: { d: 2 }, feed: { d: 0 },
    rev: { d: 0 }, cos: { d: 0 }, gp: { d: 0 }, sm: { d: 0 }, ga: { d: 0 }, ebitda: { d: 0 }, ni: { d: 0 }, cash: { d: 0 },
}
