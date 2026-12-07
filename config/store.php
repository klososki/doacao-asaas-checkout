<?php

return [
    'mode' => env('STORE_MODE', 'doacoes'),

    'donation_platform_fee_percent' => (float) env('DONATION_PLATFORM_FEE_PERCENT', 0),

    'donation_min_cents' => 500,
    'donation_max_cents' => 500000,
];
