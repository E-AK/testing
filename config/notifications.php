<?php

declare(strict_types=1);

return [
    'sms_rate_limit' => (int) env('SMS_GATEWAY_RATE_LIMIT', 60),
    'email_rate_limit' => (int) env('EMAIL_GATEWAY_RATE_LIMIT', 120),
    'delivery_confirmation_delay_seconds' => (int) env('DELIVERY_CONFIRMATION_DELAY', 2),
    'api_token' => env('API_TOKEN'),
];
