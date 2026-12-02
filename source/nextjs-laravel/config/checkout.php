<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://127.0.0.1:3000'),
    // Sandbox can never be enabled on a production application.
    'sandbox' => env('PAYMENT_SANDBOX', true),
    'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),
    'bank_bin' => env('PAYMENT_BANK_BIN'),
    'bank_account' => env('PAYMENT_BANK_ACCOUNT'),
    'bank_name' => env('PAYMENT_BANK_NAME'),
    'bank_account_name' => env('PAYMENT_BANK_ACCOUNT_NAME'),
    'mail_preview_url' => env('MAIL_PREVIEW_URL'),
    'shipping' => [
        'STANDARD' => ['name' => 'Giao hàng tiêu chuẩn', 'fee' => 30000, 'estimate' => '2–5 ngày làm việc'],
        'EXPRESS' => ['name' => 'Giao hàng ưu tiên', 'fee' => 60000, 'estimate' => '1–3 ngày làm việc'],
    ],
];
