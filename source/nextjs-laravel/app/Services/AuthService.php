<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        protected UserRepositoryInterface $userRepository
    ) {}

    /**
     * Authenticate user and issue Sanctum token.
     */
    public function login(array $credentials): array
    {
        $user = $this->userRepository->findByEmail($credentials['email']);

        if (! $user || ! Hash::check($credentials['password'], $user->password_hash)) {
            throw ValidationException::withMessages([
                'email' => ['Thông tin đăng nhập email hoặc mật khẩu không chính xác.'],
            ]);
        }

        if ($user->status !== 'ACTIVE') {
            throw ValidationException::withMessages([
                'email' => ['Tài khoản của bạn đã bị khóa hoặc chưa kích hoạt.'],
            ]);
        }

        $roles = $user->roles->pluck('role_code')->toArray();
        $token = $user->createToken('auth_token', $roles)->plainTextToken;

        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'user_id' => $user->user_id,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => $user->status,
                'roles' => $roles,
            ],
        ];
    }

    /**
     * Register a new user with default BUYER role.
     */
    public function register(array $data): array
    {
        $user = $this->userRepository->create([
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'password_hash' => Hash::make($data['password']),
            'phone' => $data['phone'] ?? null,
            'status' => 'ACTIVE',
        ]);

        $this->userRepository->assignRole($user, 'BUYER');

        $user->load('roles');
        $roles = $user->roles->pluck('role_code')->toArray();
        $token = $user->createToken('auth_token', $roles)->plainTextToken;

        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'user_id' => $user->user_id,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => $user->status,
                'roles' => $roles,
            ],
        ];
    }

    /**
     * Invalidate current Sanctum token.
     */
    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }

    /**
     * Get user profile.
     */
    public function getProfile(User $user): array
    {
        $user->load('roles');

        return [
            'user_id' => $user->user_id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'roles' => $user->roles->pluck('role_code')->toArray(),
        ];
    }
}
