<?php

return [
    // Opt-in only after the transaction and device acceptance gates pass.
    'enabled' => env('WEPOS_MOBILE_CHECKOUT_ENABLED', false),
];
