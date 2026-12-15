<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Seller GST state code
    |--------------------------------------------------------------------------
    | Invoices to a customer in the same state split GST into CGST + SGST, otherwise IGST applies. 24 = Gujarat.
    */
    'company_state_code' => env('ERP_COMPANY_STATE_CODE', '24'),

    /*
    |--------------------------------------------------------------------------
    | Sales credit control
    |--------------------------------------------------------------------------
    | A sales order is held for approval when the customer's overdue invoices are older than this many days.
    */
    'max_overdue_days' => (int) env('ERP_MAX_OVERDUE_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Default GST rate for finished bags
    |--------------------------------------------------------------------------
    | Used when the finished-goods item has no GST rate set. HSN 630533 (polyethylene / polypropylene strip sacks and bags) attracts 5%.
    */
    'default_gst_rate' => (float) env('ERP_DEFAULT_GST_RATE', 5),

    /*
    |--------------------------------------------------------------------------
    | Loading tolerance
    |--------------------------------------------------------------------------
    | Share by which loaded bags may exceed the ordered quantity of a sales order line (bales cannot be split).
    */
    'loading_tolerance' => (float) env('ERP_LOADING_TOLERANCE', 0.10),
];
