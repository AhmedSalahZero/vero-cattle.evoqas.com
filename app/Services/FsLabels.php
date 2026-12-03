<?php

namespace App\Services;

// FsLabels — English and Arabic names used by the Excel workbook and the Board pack.
// Copied from the screens (Statements.vue, ScenariosSummary.vue) so a file reads exactly like the page; a test compares the two.

final class FsLabels
{
    public const STM = [
        'rev' => ['Revenue', 'الإيرادات'],
        'cPur' => ['Livestock purchase cost', 'تكلفة شراء الماشية'],
        'cFeed' => ['Feed cost', 'تكلفة العلف'],
        'cMed' => ['Medicine and vaccines', 'الأدوية واللقاحات'],
        'lab' => ['Direct labour', 'العمالة المباشرة'],
        'mloss' => ['Mortality loss', 'خسائر النفوق'],
        'cOth' => ['Other cost of sales', 'تكاليف مبيعات أخرى'],
        'cos' => ['Cost of sales', 'تكلفة المبيعات'],
        'gp' => ['Gross profit', 'مجمل الربح'],
        'gm' => ['Gross margin %', 'هامش مجمل الربح ٪'],
        'smSal' => ['Sales and marketing salaries', 'مرتبات المبيعات والتسويق'],
        'mkt' => ['Marketing', 'التسويق'],
        'sal' => ['Sales expenses', 'مصروفات المبيعات'],
        'sm' => ['Sales and marketing', 'المبيعات والتسويق'],
        'gaSal' => ['General salaries', 'المرتبات العمومية'],
        'gen' => ['General and administrative', 'عمومية وإدارية'],
        'ga' => ['General and administrative expenses', 'المصروفات العمومية والإدارية'],
        'ebitda' => ['EBITDA', 'الأرباح قبل الفوائد والضريبة والإهلاك'],
        'dep' => ['Depreciation', 'الإهلاك'],
        'ebit' => ['EBIT (operating profit)', 'الربح التشغيلي'],
        'other' => ['Other income (expense)', 'إيرادات (مصروفات) أخرى'],
        'fin' => ['Finance cost (interest)', 'تكلفة التمويل (الفوائد)'],
        'pbt' => ['Profit before tax', 'الربح قبل الضريبة'],
        'tax' => ['Income tax', 'ضريبة الدخل'],
        'ni' => ['Net income', 'صافي الدخل'],
        'cash' => ['Cash and banks', 'النقد والبنوك'],
        'ar' => ['Trade receivables', 'ذمم العملاء'],
        'inv' => ['Livestock inventory', 'مخزون الماشية'],
        'feedInv' => ['Feed and medicine stock', 'مخزون العلف والأدوية'],
        'prepay' => ['Prepaid expenses', 'مصروفات مقدمة'],
        'othCA' => ['Other current assets', 'أصول متداولة أخرى'],
        'tca' => ['Total current assets', 'إجمالي الأصول المتداولة'],
        'land' => ['Land', 'أراضٍ'],
        'build' => ['Buildings and pens', 'مبانٍ وحظائر'],
        'mach' => ['Machinery and vehicles', 'آلات ومركبات'],
        'accDep' => ['Accumulated depreciation', 'مجمع الإهلاك'],
        'onc' => ['Other non-current assets', 'أصول غير متداولة أخرى'],
        'nca' => ['Total non-current assets', 'إجمالي الأصول غير المتداولة'],
        'assets' => ['Total assets', 'إجمالي الأصول'],
        'ap' => ['Trade payables', 'الموردون'],
        'accrued' => ['Accrued expenses', 'مصروفات مستحقة'],
        'taxPay' => ['Taxes payable', 'ضرائب مستحقة'],
        'othCL' => ['Other current liabilities', 'التزامات متداولة أخرى'],
        'intPay' => ['Interest owed', 'فوائد مستحقة'],
        'stLoans' => ['Loans due within 12 months and facility', 'قروض مستحقة خلال 12 شهراً والتسهيل'],
        'tcl' => ['Total current liabilities', 'إجمالي الالتزامات المتداولة'],
        'ltLoans' => ['Loans due after 12 months', 'قروض مستحقة بعد 12 شهراً'],
        'liab' => ['Total liabilities', 'إجمالي الالتزامات'],
        'paidIn' => ['Paid-up capital', 'رأس المال المدفوع'],
        'legal' => ['Legal reserve', 'الاحتياطي القانوني'],
        're' => ['Retained earnings', 'الأرباح المحتجزة'],
        'othEq' => ['Other equity', 'حقوق ملكية أخرى'],
        'equity' => ['Total equity', 'إجمالي حقوق الملكية'],
        'check' => ['Check: assets − liabilities − equity', 'فحص: الأصول − الالتزامات − حقوق الملكية'],
        'coll' => ['Collected from customers', 'محصّل من العملاء'],
        'othRecv' => ['Other receipts', 'مقبوضات أخرى'],
        'supp' => ['Paid to suppliers', 'مدفوع للموردين'],
        'emp' => ['Paid to employees', 'مدفوع للعاملين'],
        'othPay' => ['Other payments', 'مدفوعات أخرى'],
        'intp' => ['Interest paid', 'فوائد مدفوعة'],
        'taxp' => ['Taxes paid', 'ضرائب مدفوعة'],
        'cfo' => ['Cash from operations', 'النقد من التشغيل'],
        'capex' => ['Fixed assets purchased', 'أصول ثابتة مشتراة'],
        'disp' => ['Fixed assets sold', 'أصول ثابتة مباعة'],
        'cfi' => ['Cash from investing', 'النقد من الاستثمار'],
        'draw' => ['Loans drawn', 'قروض مسحوبة'],
        'rep' => ['Loan repayments', 'سداد القروض'],
        'fac' => ['Funding facility (drawn) repaid', 'تسهيل التمويل (سحب) سداد'],
        'eq' => ['Capital in (dividends out)', 'رأس مال داخل (توزيعات خارجة)'],
        'cff' => ['Cash from financing', 'النقد من التمويل'],
        'net' => ['Net change in cash', 'صافي التغير في النقد'],
        'open' => ['Opening cash', 'النقد في بداية الفترة'],
        'close' => ['Closing cash', 'النقد في نهاية الفترة'],
    ];

    /** headings printed above the first row of a group, by statement */
    public const HEADS = [
        'IS' => [
            'rev' => ['Revenue', 'الإيرادات'],
            'cPur' => ['Cost of sales', 'تكلفة المبيعات'],
            'smSal' => ['Sales and marketing', 'المبيعات والتسويق'],
            'gaSal' => ['General and administrative', 'العمومية والإدارية'],
            'dep' => ['Below EBITDA', 'ما دون EBITDA'],
        ],
        'BS' => [
            'cash' => ['Current assets', 'الأصول المتداولة'],
            'land' => ['Non-current assets', 'الأصول غير المتداولة'],
            'ap' => ['Current liabilities', 'الالتزامات المتداولة'],
            'ltLoans' => ['Non-current liabilities', 'الالتزامات غير المتداولة'],
            'paidIn' => ['Equity', 'حقوق الملكية'],
        ],
        'CF' => [
            'coll' => ['Operating activities', 'الأنشطة التشغيلية'],
            'capex' => ['Investing activities', 'الأنشطة الاستثمارية'],
            'draw' => ['Financing activities', 'الأنشطة التمويلية'],
            'net' => ['Cash', 'النقد'],
        ],
    ];

    public const TITLES = ['IS' => ['Income Statement', 'قائمة الدخل'], 'BS' => ['Balance Sheet', 'الميزانية'], 'CF' => ['Cash Flow', 'التدفقات النقدية']];

    public const SCEN_ROWS = [
        'rev' => ['Revenue', 'الإيرادات'],
        'gp' => ['Gross profit', 'مجمل الربح'],
        'ebitda' => ['EBITDA', 'الأرباح قبل الفوائد والضريبة والإهلاك'],
        'ni' => ['Net income', 'صافي الدخل'],
        'closeCash' => ['Closing cash', 'النقد الختامي'],
        'minCash' => ['Lowest cash', 'أدنى نقد'],
        'peakNeed' => ['Peak funding need', 'ذروة الحاجة للتمويل'],
        'sold' => ['Head sold', 'الرؤوس المباعة'],
    ];

    public const DRIVERS = [
        'sell' => ['Sale price per kg', 'سعر البيع للكيلو'],
        'buy' => ['Purchase price per kg', 'سعر الشراء للكيلو'],
        'feed' => ['Feed cost', 'تكلفة العلف'],
        'adg' => ['Daily gain', 'الزيادة اليومية'],
        'mort' => ['Mortality (1 point)', 'النفوق (نقطة واحدة)'],
    ];

    /** names of the variance rows (copied from varLabels.js) */
    public const VAR = [
        'rev' => ['Revenue: cattle sales', 'الإيرادات: مبيعات المواشي'],
        'rev|x' => ['Not split by type (from the statements)', 'غير موزعة حسب النوع (من القوائم)'],
        'cos' => ['Cost of sales', 'تكلفة المبيعات'],
        'cos|cPur' => ['Cattle purchase cost of the head sold', 'تكلفة شراء الرؤوس المباعة'],
        'cos|feed' => ['Feed eaten by the herd', 'العلف الذي أكله القطيع'],
        'cos|med' => ['Medicine and vaccination', 'الأدوية والتطعيم'],
        'cos|mloss' => ['Mortality loss', 'خسائر النفوق'],
        'cos|lab' => ['Direct labor (Operations salaries)', 'العمالة المباشرة (مرتبات التشغيل)'],
        'cos|r' => ['Not itemised (from the statements)', 'غير مفصّلة (من القوائم)'],
        'gp' => ['Gross profit', 'مجمل الربح'],
        'sm' => ['Selling and marketing expenses', 'مصروفات البيع والتسويق'],
        'sm|sal' => ['Salaries', 'المرتبات'],
        'sm|r' => ['Not itemised (from the statements)', 'غير مفصّلة (من القوائم)'],
        'ga' => ['General and administrative expenses', 'المصروفات العمومية والإدارية'],
        'ga|sal' => ['Salaries', 'المرتبات'],
        'ga|r' => ['Not itemised (from the statements)', 'غير مفصّلة (من القوائم)'],
        'ebitda' => ['EBITDA', 'الأرباح قبل الفوائد والضريبة والإهلاك'],
        't|dep' => ['Depreciation', 'الإهلاك'],
        't|oth' => ['Other income / (expense)', 'إيرادات / (مصروفات) أخرى'],
        't|fin' => ['Finance cost (interest)', 'تكلفة التمويل (الفوائد)'],
        't|tax' => ['Income tax', 'ضريبة الدخل'],
        'ni' => ['Net income', 'صافي الدخل'],
        'hb' => ['Head bought', 'الرؤوس المشتراة'],
        'he' => ['Purchase cost of the head bought (EGP)', 'تكلفة شراء الرؤوس المشتراة (جنيه)'],
        'hs' => ['Head sold', 'الرؤوس المباعة'],
        'hw' => ['Average sale weight (kg per head)', 'متوسط وزن البيع (كجم للرأس)'],
        'hp' => ['Selling price (EGP per kg)', 'سعر البيع (جنيه للكيلو)'],
        'hq' => ['Purchase price (EGP per kg bought)', 'سعر الشراء (جنيه للكيلو المشترى)'],
        'hd' => ['Head died', 'الرؤوس النافقة'],
        'fe' => ['Feed purchased (EGP)', 'العلف المشترى (جنيه)'],
        'fq' => ['Feed purchased (quantity)', 'العلف المشترى (الكمية)'],
    ];

    public const SCEN = ['low' => ['Low', 'منخفض'], 'base' => ['Base', 'أساسي'], 'high' => ['High', 'مرتفع']];

    public static function pick(array $pair, string $lang): string
    {
        return $lang === 'ar' ? $pair[1] : $pair[0];
    }

    public static function stm(string $id, string $lang): string
    {
        return isset(self::STM[$id]) ? self::pick(self::STM[$id], $lang) : $id;
    }
}
