<?php

return [
    // Opt-in only after the transaction and device acceptance gates pass.
    'enabled' => env('WEPOS_MOBILE_CHECKOUT_ENABLED', false),
    'expanded_enabled' => env('WEPOS_MOBILE_EXPANDED_CHECKOUT_ENABLED', false),
    'operations_enabled' => env('WEPOS_MOBILE_OPERATIONS_ENABLED', false),
    'catalog_admin_enabled' => env('WEPOS_MOBILE_CATALOG_ADMIN_ENABLED', false),
    'variant_modifier_enabled'=>env('WEPOS_VARIANT_MODIFIER_ENABLED',false),
    'variant_stock_enabled' => env('WEPOS_VARIANT_STOCK_ENABLED', false),
    'variant_opening_enabled' => env('WEPOS_VARIANT_OPENING_ENABLED', false),
    'warehouse_opening_enabled'=>env('WEPOS_WAREHOUSE_OPENING_ENABLED',false),
    'warehouse_stock_enabled' => env('WEPOS_WAREHOUSE_STOCK_ENABLED', false),
    'warehouse_sale_routing_enabled' => env('WEPOS_WAREHOUSE_SALE_ROUTING_ENABLED', false),
    'warehouse_receipt_routing_enabled' => env('WEPOS_WAREHOUSE_RECEIPT_ROUTING_ENABLED', false),
    'accounting_journal_enabled' => env('WEPOS_ACCOUNTING_JOURNAL_ENABLED', false),
    'entity_gl_enabled'=>env('WEPOS_ENTITY_GL_ENABLED',false),
    'bank_document_matching_enabled'=>env('WEPOS_BANK_DOCUMENT_MATCHING_ENABLED',false),
    'receivable_gl_enabled'=>env('WEPOS_RECEIVABLE_GL_ENABLED',false),
    'inventory_gl_enabled'=>env('WEPOS_INVENTORY_GL_ENABLED',false),
    'actual_cost_enabled'=>env('WEPOS_ACTUAL_COST_ENABLED',false),
    'actual_cost_method'=>env('WEPOS_ACTUAL_COST_METHOD','disabled'),
    'standard_cost_enabled' => env('WEPOS_STANDARD_COST_ENABLED', false),
    'partial_invoice_enabled'=>env('WEPOS_PARTIAL_INVOICE_ENABLED',false),
    'invoice_line_matching_enabled'=>env('WEPOS_INVOICE_LINE_MATCHING_ENABLED',false),
    'supplier_payment_enabled'=>env('WEPOS_SUPPLIER_PAYMENT_ENABLED',false),
    'supplier_payable_enabled'=>env('WEPOS_SUPPLIER_PAYABLE_ENABLED',false),
    'supplier_credit_enabled' => env('WEPOS_SUPPLIER_CREDIT_ENABLED', false),
    'supplier_return_enabled' => env('WEPOS_SUPPLIER_RETURN_ENABLED', false),
    'partial_receipt_enabled' => env('WEPOS_PARTIAL_RECEIPT_ENABLED', false),
    'warehouse_registry_enabled' => env('WEPOS_WAREHOUSE_REGISTRY_ENABLED', false),
    // External generation, never restored from the sales database.
    'epoch' => env('WEPOS_MOBILE_CHECKOUT_EPOCH'),
];
