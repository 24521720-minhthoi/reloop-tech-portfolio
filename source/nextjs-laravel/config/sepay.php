<?php
return [
    'enabled'=>(bool)env('SEPAY_WEBHOOK_ENABLED',false),
    'mode'=>env('SEPAY_WEBHOOK_MODE','test'),
    'api_key'=>env('SEPAY_WEBHOOK_API_KEY'),
    'live_checkout'=>(bool)env('SEPAY_LIVE_CHECKOUT_ENABLED',false),
    'test_account'=>env('SEPAY_TEST_ACCOUNT_NUMBER'),
];
