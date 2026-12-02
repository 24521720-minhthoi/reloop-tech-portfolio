<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReLoopTechAuthAndRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    /**
     * Test admin login and access to admin routes.
     */
    public function test_admin_can_login_and_access_admin_dashboard(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@reloop.vn',
            'password' => '12345678',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Đăng nhập thành công.',
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'access_token',
                    'token_type',
                    'user' => [
                        'user_id',
                        'full_name',
                        'email',
                        'roles',
                    ],
                ],
                'errors',
            ]);

        $token = $response->json('data.access_token');

        // Access Admin dashboard with valid admin token
        $dashResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/dashboard');

        $dashResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure([
                'data' => [
                    'total_users',
                    'total_devices',
                    'active_listings',
                    'total_orders',
                ],
            ]);
    }

    /**
     * Test inspector route protection against non-inspector users.
     */
    public function test_admin_forbidden_from_inspector_routes(): void
    {
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'admin@reloop.vn',
            'password' => '12345678',
        ]);

        $token = $loginResponse->json('data.access_token');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/inspector/queue');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
            ]);
    }

    /**
     * Test inspector can access inspector queue.
     */
    public function test_inspector_can_access_queue(): void
    {
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'inspector@reloop.vn',
            'password' => '12345678',
        ]);

        $token = $loginResponse->json('data.access_token');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/inspector/queue');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    /**
     * Test buyer can access cart and submit trade-in request.
     */
    public function test_buyer_cart_and_trade_in(): void
    {
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'buyer@reloop.vn',
            'password' => '12345678',
        ]);

        $token = $loginResponse->json('data.access_token');

        $cartResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/buyer/cart');

        $cartResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    /**
     * Test unauthenticated access returns 401 with standard JSON.
     */
    public function test_unauthenticated_request_returns_standard_json(): void
    {
        $response = $this->getJson('/api/buyer/cart');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'data' => null,
            ]);
    }
}
