<?php

namespace Tests\Feature;

use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_buyer_and_usable_session(): void
    {
        $this->seed(InitMasterDataSeeder::class);
        $response = $this->postJson('/api/auth/register', ['full_name' => 'New buyer', 'email' => 'newbuyer@example.test', 'phone' => '0901234567', 'password' => 'secure-pass-123', 'password_confirmation' => 'secure-pass-123'])
            ->assertCreated()->assertJsonPath('data.user.roles.0', 'BUYER')->assertJsonMissingPath('data.user.password_hash');
        $this->withToken($response->json('data.access_token'))->getJson('/api/auth/profile')->assertOk()->assertJsonPath('data.email', 'newbuyer@example.test');
        $this->postJson('/api/auth/register', ['full_name' => 'Another buyer', 'email' => 'newbuyer@example.test', 'password' => 'secure-pass-123'])->assertUnprocessable();
    }
}
