<?php

return [
    // Opt-in only after the transaction and device acceptance gates pass.
    'enabled' => env('WEPOS_MOBILE_CHECKOUT_ENABLED', false),
    'expanded_enabled' => env('WEPOS_MOBILE_EXPANDED_CHECKOUT_ENABLED', false),
    'operations_enabled' => env('WEPOS_MOBILE_OPERATIONS_ENABLED', false),
    // External generation, never restored from the sales database.
    'epoch' => env('WEPOS_MOBILE_CHECKOUT_EPOCH'),
];
