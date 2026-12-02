<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function checkoutDetails(): array
    {
        return ['checkout_key' => (string) \Illuminate\Support\Str::uuid(), 'shipping_address' => ['name' => 'Khách kiểm thử', 'phone' => '0901234567', 'province' => 'Hà Nội', 'ward' => 'Ba Đình', 'address' => '12 Đường kiểm thử'], 'contact_email' => 'checkout@example.invalid', 'shipping_method' => 'STANDARD', 'payment_method' => 'SANDBOX'];
    }
}
