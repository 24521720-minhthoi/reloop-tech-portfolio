<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetAccountPassword;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    private function buyer(): User
    {
        return User::where('email', 'buyer@reloop.vn')->firstOrFail();
    }

    private function address(array $changes = []): array
    {
        return [...['label' => 'Nhà riêng', 'name' => 'Khách thử nghiệm', 'phone' => '0900000000', 'province' => 'TP. Hồ Chí Minh', 'ward' => 'Phường thử nghiệm', 'address' => '123 Đường thử nghiệm', 'is_default' => false], ...$changes];
    }

    public function test_profile_update_cannot_change_email_status_or_roles(): void
    {
        $user = $this->buyer();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->putJson('/api/auth/profile', ['full_name' => 'Tên được cập nhật', 'phone' => '0900000000', 'email' => 'replacement@example.test', 'status' => 'ADMIN', 'roles' => ['ADMIN']])
            ->assertOk()->assertJsonPath('data.full_name', 'Tên được cập nhật')->assertJsonPath('data.email', $user->email)->assertJsonPath('data.roles.0', 'BUYER');
        $this->assertDatabaseHas('users', ['user_id' => $user->user_id, 'email' => 'buyer@reloop.vn', 'status' => 'ACTIVE']);
    }

    public function test_address_defaults_are_reassigned_and_private(): void
    {
        $this->withToken($this->buyer()->createToken('test')->plainTextToken);
        $first = $this->postJson('/api/buyer/addresses', $this->address())->assertCreated()->assertJsonPath('data.is_default', true)->json('data.address_id');
        $second = $this->postJson('/api/buyer/addresses', $this->address(['label' => 'Văn phòng', 'is_default' => true]))->assertCreated()->json('data.address_id');
        $this->assertDatabaseHas('customer_addresses', ['address_id' => $first, 'is_default' => false]);
        $this->assertDatabaseHas('customer_addresses', ['address_id' => $second, 'is_default' => true]);
        $other = User::create(['full_name' => 'Other buyer', 'email' => 'other-account@example.test', 'password_hash' => Hash::make('test-password'), 'status' => 'ACTIVE']);
        \App\Models\UserRole::create(['user_id' => $other->user_id, 'role_id' => $this->buyer()->roles()->firstOrFail()->role_id]);
        $this->app['auth']->forgetGuards();
        $this->withToken($other->createToken('test')->plainTextToken)->putJson('/api/buyer/addresses/'.$first, $this->address())->assertNotFound();
        $this->deleteJson('/api/buyer/addresses/'.$first)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->buyer()->createToken('test')->plainTextToken)->deleteJson('/api/buyer/addresses/'.$second)->assertOk();
        $this->assertDatabaseHas('customer_addresses', ['address_id' => $first, 'is_default' => true]);
    }

    public function test_change_password_checks_current_password_and_revokes_other_sessions(): void
    {
        $user = $this->buyer();
        $current = $user->createToken('current');
        $other = $user->createToken('other');
        $resetToken = Password::createToken($user);
        $this->withToken($current->plainTextToken)->putJson('/api/auth/password', ['current_password' => 'incorrect', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertUnprocessable();
        $this->putJson('/api/auth/password', ['current_password' => '12345678', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertOk();
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password_hash));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $current->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other->accessToken->id]);
        $this->assertFalse(Password::tokenExists($user, $resetToken));
    }

    public function test_password_recovery_does_not_reveal_account_existence(): void
    {
        Notification::fake();
        $known = $this->postJson('/api/auth/forgot-password', ['email' => 'BUYER@RELOOP.VN'])->assertOk()->json();
        $unknown = $this->postJson('/api/auth/forgot-password', ['email' => 'unknown-account@example.test'])->assertOk()->json();
        $this->assertSame($known, $unknown);
        Notification::assertSentTo($this->buyer(), ResetAccountPassword::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'buyer@reloop.vn']);
    }

    public function test_password_reset_is_single_use_and_revokes_sessions(): void
    {
        $user = $this->buyer();
        $user->createToken('old-session');
        $token = Password::createToken($user);
        $input = ['email' => $user->email, 'token' => $token, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];
        $this->postJson('/api/auth/reset-password', [...$input, 'token' => 'invalid'])->assertUnprocessable();
        $this->postJson('/api/auth/reset-password', $input)->assertOk();
        $this->assertTrue(Hash::check($input['password'], $user->fresh()->password_hash));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/auth/reset-password', $input)->assertUnprocessable();
    }
}
