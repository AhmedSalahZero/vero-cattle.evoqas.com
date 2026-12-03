// ══════════════════════════════════════════════════════════════════
//  steps.js — the 13 steps of a Financial Study, plus Variance and Share
//
//  key    stays the same as the V8 prototype's sub-tab key, so a V8 screen maps 1:1
//  phase  the building phase that delivers the step (docs/FINANCIAL_STUDIES_SCOPE_AND_PHASES.md)
//  doc    which stored input document the step writes to: plan | fin | var
//  holds  the inputs the step will hold, taken line by line from the V8 screen
//         (the full list is docs/FINANCIAL_STUDIES_INPUT_INVENTORY.md). Nothing here is calculated.
// ══════════════════════════════════════════════════════════════════

export const STEPS = [
    {
        key: 'assump', n: 1, phase: 'F1', doc: 'plan', built: true,
        en: 'Assumptions', ar: 'الافتراضات',
        holds: {
            en: ['Pen capacity, customer payment days, supplier payment days', 'Cattle types: in the plan or not, purchase weight per head, cycle in months', 'Yearly price growth from the second year: sale, purchase, feed', 'Low / Base / High scenario drivers: sale price, purchase price, feed price, daily gain, mortality', 'How each starting figure was worked out from your history'],
            ar: ['سعة الحظائر وأيام سداد العملاء وأيام سداد الموردين', 'أنواع المواشي: ضمن الخطة أم لا، وزن الشراء للرأس، دورة التسمين بالأشهر', 'النمو السنوي للأسعار من السنة الثانية: البيع والشراء والعلف', 'عوامل السيناريوهات منخفض / أساسي / مرتفع: سعر البيع والشراء والعلف والزيادة اليومية والنفوق', 'كيف حُسبت كل قيمة ابتدائية من بياناتك'],
        },
    },
    {
        key: 'buy', n: 2, phase: 'F1', doc: 'plan', built: true,
        en: 'Purchase Plan', ar: 'خطة الشراء',
        holds: {
            en: ['Head bought by cattle type and month', 'Purchase price per kg by month (first year typed, then yearly growth)', 'Opening herd: head, average weight, months already fed, cost to date'],
            ar: ['عدد الرؤوس المشتراة حسب النوع والشهر', 'سعر الشراء للكيلو بالشهر (السنة الأولى تُدخل ثم النمو السنوي)', 'القطيع الافتتاحي: العدد ومتوسط الوزن والأشهر المغذّاة والتكلفة حتى الآن'],
        },
    },
    {
        key: 'stock', n: 3, phase: 'F2', doc: 'plan', built: true,
        en: 'Feed Stock', ar: 'مخزون العلف',
        holds: {
            en: ['Feed items: unit of measure, ration unit, ration units in one stock unit', 'Opening stock quantity and value', 'Coverage days and minimum purchase quantity', 'Forecast purchase price per unit, by month'],
            ar: ['أصناف العلف: وحدة القياس ووحدة الحصة وعدد وحدات الحصة في وحدة المخزون', 'كمية وقيمة المخزون الافتتاحي', 'أيام التغطية وأقل كمية شراء', 'سعر الشراء المتوقع للوحدة بالشهر'],
        },
    },
    {
        key: 'feed', n: 4, phase: 'F2', doc: 'plan', built: true,
        en: 'Feeding & Health', ar: 'التغذية والصحة',
        holds: {
            en: ['Up to 4 feeding phases per type: months, daily gain, kg of each feed item per head per day', 'Vaccination and arrival treatment per head', 'Medicine per head per month on feed', 'Mortality over the whole cycle (%) and when the deaths happen'],
            ar: ['حتى 4 مراحل تغذية لكل نوع: الأشهر والزيادة اليومية وكجم كل صنف علف للرأس يومياً', 'التطعيم وعلاج الوصول للرأس', 'الدواء للرأس شهرياً أثناء التغذية', 'النفوق خلال دورة التسمين كاملة (٪) ومتى يحدث'],
        },
    },
    {
        key: 'flow', n: 5, phase: 'F3', doc: 'plan', built: true,
        en: 'Herd Flow', ar: 'حركة القطيع',
        holds: {
            en: ['Nothing is typed here: bought, grown, died, sold and closing head by month, with a pen-capacity warning'],
            ar: ['لا يُدخل شيء هنا: الرؤوس المشتراة والنامية والنافقة والمباعة والختامية بالشهر مع تنبيه سعة الحظائر'],
        },
    },
    {
        key: 'price', n: 6, phase: 'F3', doc: 'plan', built: true,
        en: 'Selling Prices', ar: 'أسعار البيع',
        holds: {
            en: ['Sale price per kg by cattle type and month (first year typed, then yearly growth)'],
            ar: ['سعر البيع للكيلو حسب النوع والشهر (السنة الأولى تُدخل ثم النمو السنوي)'],
        },
    },
    {
        key: 'sales', n: 7, phase: 'F3', doc: 'plan', built: true,
        en: 'Sales & Cost of Sales', ar: 'المبيعات وتكلفة المبيعات',
        holds: {
            en: ['Nothing is typed here: head sold, revenue, cost of sales and gross margin by month'],
            ar: ['لا يُدخل شيء هنا: الرؤوس المباعة والإيرادات وتكلفة المبيعات وهامش الربح بالشهر'],
        },
    },
    {
        key: 'man', n: 8, phase: 'F4', doc: 'fin', built: 'fin',
        en: 'Manpower', ar: 'القوى العاملة',
        holds: {
            en: ['Positions by cost centre (Operations, Sales & Marketing, General): title, people today, monthly salary, new hires by month', 'On-cost %, yearly salary increase %, month the increase takes effect'],
            ar: ['الوظائف حسب مركز التكلفة (التشغيل، المبيعات والتسويق، عام): المسمى وعدد العاملين والراتب الشهري والتعيينات الجديدة بالشهر', 'نسبة التكاليف الإضافية وزيادة الرواتب السنوية وشهر سريانها'],
        },
    },
    {
        key: 'exp', n: 9, phase: 'F4', doc: 'fin', built: 'fin',
        en: 'Expenses', ar: 'المصروفات',
        holds: {
            en: ['Expenses by type and category, planned four ways: fixed per month, % of sales, per head sold, one-time', 'Payment terms: monthly, quarterly / semi-annually / annually in advance, customized', 'Yearly cost increase %'],
            ar: ['المصروفات حسب النوع والفئة بأربع طرق: ثابت شهرياً، نسبة من المبيعات، للرأس المباع، مرة واحدة', 'شروط الدفع: شهري أو مقدماً ربع/نصف/سنوي أو مخصص', 'نسبة زيادة التكلفة السنوية'],
        },
    },
    {
        key: 'cap', n: 10, phase: 'F4', doc: 'fin', built: 'fin',
        en: 'CAPEX & Fixed Assets', ar: 'النفقات الرأسمالية والأصول الثابتة',
        holds: {
            en: ['Assets bought during the plan: class, month, cost, life, depreciation method, salvage %, sale month and proceeds', 'Payment terms: cash, customized, installments, against a loan (with equity funding rate)'],
            ar: ['الأصول المشتراة خلال الخطة: الفئة والشهر والتكلفة والعمر وطريقة الإهلاك ونسبة الخردة وشهر البيع والمتحصلات', 'شروط الدفع: نقداً أو مخصص أو أقساط أو بقرض (مع نسبة التمويل الذاتي)'],
        },
    },
    {
        key: 'open', n: 11, phase: 'F5', doc: 'fin', built: 'fin',
        en: 'Opening Balance & Fundings', ar: 'الرصيد الافتتاحي والتمويل',
        holds: {
            en: ['Opening balance sheet: cash, stock, receivables, prepaid, payables, fixed assets, loans, equity, other lines', 'Settlement schedules: when receivables are collected, payables paid, prepaid released', 'New loans, funding facility (limit, rate, minimum cash), owners’ funding, corporate tax rate and payment month'],
            ar: ['الميزانية الافتتاحية: النقدية والمخزون والمدينون والمدفوع مقدماً والدائنون والأصول الثابتة والقروض وحقوق الملكية وبنود أخرى', 'جداول التسوية: متى يُحصَّل المدينون ويُسدَّد الدائنون ويُحمَّل المدفوع مقدماً', 'القروض الجديدة وتسهيل التمويل (الحد والفائدة وأدنى نقدية) وتمويل الملاك ونسبة ضريبة الأرباح وشهر سدادها'],
        },
    },
    {
        key: 'stm', n: 12, phase: 'F5', doc: 'fin', built: 'fin',
        en: 'Financial Statements', ar: 'القوائم المالية',
        holds: {
            en: ['Nothing is typed here: monthly income statement, balance sheet, cash flow and loan statements, by year'],
            ar: ['لا يُدخل شيء هنا: قائمة الدخل والميزانية والتدفقات النقدية وكشوف القروض بالشهر والسنة'],
        },
    },
    {
        key: 'sum', n: 13, phase: 'F6', doc: 'fin', built: 'fin',
        en: 'Scenarios & Summary', ar: 'السيناريوهات والملخص',
        holds: {
            en: ['Nothing is typed here: Low / Base / High side by side, sensitivity of net income, break-even sale price per kg, peak funding need, lowest cash'],
            ar: ['لا يُدخل شيء هنا: السيناريوهات الثلاثة جنباً إلى جنب وحساسية صافي الدخل وسعر التعادل للكيلو وذروة الحاجة للتمويل وأدنى نقدية'],
        },
    },
]

/** The two pages of a study that are not numbered steps. */
export const EXTRA = [
    {
        key: 'var', phase: 'F7', doc: 'var', built: 'var',
        en: 'Variance', ar: 'الانحرافات',
        pages: {
            en: ['1. Income statement variance: actual minus plan by month and year to date', '2. Actual figures: type the actuals of a closed month, or take them from the Data tab', '3. Price and volume analysis: revenue variance split into head, weight and price effects'],
            ar: ['١. انحراف قائمة الدخل: الفعلي ناقص الخطة بالشهر ومنذ بداية السنة', '٢. الأرقام الفعلية: أدخل فعلي شهر مغلق أو خذه من تبويب البيانات', '٣. تحليل السعر والكمية: تقسيم انحراف الإيراد إلى أثر العدد والوزن والسعر'],
        },
    },
    {
        key: 'share', phase: 'F8', doc: null, built: 'share',
        en: 'Share', ar: 'المشاركة',
        pages: {
            en: ['Create a read-only link for investors, banks or other stakeholders', 'Set an expiry date; delete the link at any time', 'An expired or deleted link shows a clear message'],
            ar: ['أنشئ رابط عرض فقط للمستثمرين أو البنوك أو أي جهة', 'حدد تاريخ انتهاء ويمكنك حذف الرابط في أي وقت', 'الرابط المنتهي أو المحذوف يعرض رسالة واضحة'],
        },
    },
]

export const STEP_KEYS = STEPS.map((s) => s.key)
export const ALL_KEYS = [...STEP_KEYS, ...EXTRA.map((e) => e.key)]
