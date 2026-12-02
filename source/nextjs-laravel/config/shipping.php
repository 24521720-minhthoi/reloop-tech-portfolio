<?php

return [
    // Carrier hosts are fixed in the gateways. There is deliberately no live GHN driver.
    'mode' => env('RELOOP_SHIPPING_MODE', 'demo'),
    'ghn_token' => env('GHN_STAGING_TOKEN'),
    'ghn_shop_id' => env('GHN_STAGING_SHOP_ID'),
    'ghn_webhook_secret' => env('GHN_STAGING_WEBHOOK_SECRET'),
    'ghtk_token' => env('GHTK_STAGING_TOKEN'),
    'ghtk_partner' => env('GHTK_STAGING_PARTNER_CODE'),
    'webhook_secret' => env('GHTK_STAGING_WEBHOOK_SECRET'),
    'origin' => [
        'name'=>env('RELOOP_SHIPPING_ORIGIN_NAME'), 'phone'=>env('RELOOP_SHIPPING_ORIGIN_PHONE'),
        'province'=>env('RELOOP_SHIPPING_ORIGIN_PROVINCE'), 'ward'=>env('RELOOP_SHIPPING_ORIGIN_WARD'),
        'address'=>env('RELOOP_SHIPPING_ORIGIN_ADDRESS'),
    ],
];
