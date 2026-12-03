<?php

// Custom VERO validation messages (nested keys). Laravel's built-in rules
// (required, exists, ...) keep coming from the framework defaults.
return [
    'required' => 'حقل :attribute مطلوب.',
    'exists'   => 'قيمة :attribute المحددة غير صحيحة.',
    'feed' => [
        'insufficient_stock' => 'لا يوجد :item كافٍ في :location: المطلوب :required كجم والمتاح :available كجم فقط.',
        'no_stock_row_at_location' => 'لا يوجد سجل مخزون لهذا الصنف في الموقع المحدد.',
        'posted_je_blocks_delete' => 'لا يمكن حذف سجل العلف هذا لوجود قيد مرحّل له.',
    ],
    'health' => [
        'dose_positive' => 'يجب أن تكون الجرعة أكبر من صفر.',
        'insufficient_stock' => 'لا يوجد :medicine كافٍ في هذا الموقع. المتاح: :available :unit.',
        'medicine_not_found' => 'الدواء غير موجود.',
        'no_stock_row_at_location' => 'لا يوجد سجل مخزون لهذا الدواء في الموقع المحدد.',
    ],
    'inventory' => [
        'insufficient_stock' => 'لا يوجد مخزون كافٍ في هذا الموقع. المتاح: :available.',
        'insufficient_transfer_stock' => 'لا يوجد مخزون كافٍ في :location لهذا التحويل. المتاح: :available.',
        'name_ar_taken' => 'يوجد صنف بنفس الاسم العربي.',
        'name_en_taken' => 'يوجد صنف بنفس الاسم الإنجليزي.',
        'sku_taken' => 'رمز الصنف (SKU) مستخدم بالفعل.',
        'supplier_company_mismatch' => 'المورد يتبع شركة أخرى.',
        'supplier_patch_already_matched' => 'هذا الاستلام مطابق لفاتورة بالفعل.',
        'supplier_patch_receipt_only' => 'يمكن ربط حركات الاستلام فقط بمورد.',
        'transfer_qty_positive' => 'يجب أن تكون كمية التحويل أكبر من صفر.',
    ],
    'vaccination' => [
        'animals_not_in_lot' => 'بعض الحيوانات المختارة لا تنتمي لهذا العنبر.',
        'insufficient_stock' => 'لا يوجد :item كافٍ في المخزون: المطلوب :required والمتاح :available فقط.',
        'no_stock_row_at_location' => 'لا يوجد سجل مخزون لهذا اللقاح في الموقع المحدد.',
        'posted_je_blocks_delete' => 'لا يمكن حذف هذا التحصين لوجود قيد مرحّل له.',
    ],
];
