<?php

// Custom VERO validation messages (nested keys). Laravel's built-in rules
// (required, exists, ...) keep coming from the framework defaults.
return [
    'feed' => [
        'insufficient_stock' => 'Not enough :item at :location: you need :required kg, only :available kg available.',
        'no_stock_row_at_location' => 'This feed item has no stock record at the selected location.',
        'posted_je_blocks_delete' => 'This feed record has a posted journal entry and cannot be deleted.',
    ],
    'health' => [
        'dose_positive' => 'The dose must be greater than zero.',
        'insufficient_stock' => 'Not enough :medicine in stock at this location. Available: :available :unit.',
        'medicine_not_found' => 'Medicine not found.',
        'no_stock_row_at_location' => 'This medicine has no stock record at the selected location.',
    ],
    'inventory' => [
        'insufficient_stock' => 'Not enough stock at this location. Available: :available.',
        'insufficient_transfer_stock' => 'Not enough stock at :location for this transfer. Available: :available.',
        'name_ar_taken' => 'An item with this Arabic name already exists.',
        'name_en_taken' => 'An item with this English name already exists.',
        'sku_taken' => 'This SKU is already used.',
        'supplier_company_mismatch' => 'The supplier belongs to a different company.',
        'supplier_patch_already_matched' => 'This receipt is already matched to an invoice.',
        'supplier_patch_receipt_only' => 'Only receipt transactions can be linked to a supplier.',
        'transfer_qty_positive' => 'The transfer quantity must be greater than zero.',
    ],
    'vaccination' => [
        'animals_not_in_lot' => 'Some selected animals do not belong to this lot.',
        'insufficient_stock' => 'Not enough :item in stock: you need :required, only :available available.',
        'no_stock_row_at_location' => 'This vaccine has no stock record at the selected location.',
        'posted_je_blocks_delete' => 'This vaccination has a posted journal entry and cannot be deleted.',
    ],
];
