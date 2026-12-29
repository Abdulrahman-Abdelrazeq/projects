<?php

return [
    // Shared with the shops API (INTERNAL_API_KEY in its .env). Nothing works without it.
    'key' => env('INTERNAL_API_KEY'),

    // The shop whose WhatsApp/SMS settings send the verification codes. Empty = the first shop.
    'otp_shop_code' => env('OTP_SHOP_CODE'),

    // Testing only: writes the verification code to the log.
    'log_otp' => env('OTP_LOG', false),

    // Seconds to wait for one shop.
    'timeout' => 10,
];
