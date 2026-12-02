<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        protected AuthService $authService
    ) {}

    /**
     * User login.
     * POST /api/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $request->merge(['email' => \Illuminate\Support\Str::lower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        $result = $this->authService->login($credentials);

        return $this->successResponse($result, 'Đăng nhập thành công.');
    }

    /**
     * User registration (defaults to BUYER role).
     * POST /api/auth/register
     */
    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => \Illuminate\Support\Str::lower(trim((string) $request->input('email'))), 'full_name' => trim((string) $request->input('full_name'))]);
        $data = $request->validate([
            'full_name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:255',
            'password_confirmation' => 'sometimes|required|same:password',
            'phone' => 'nullable|string|max:30',
        ]);

        $result = $this->authService->register($data);

        return $this->successResponse($result, 'Đăng ký tài khoản thành công.', 201);
    }

    /**
     * User logout.
     * POST /api/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return $this->successResponse(null, 'Đăng xuất thành công.');
    }

    /**
     * Get authenticated user profile.
     * GET /api/auth/profile
     */
    public function profile(Request $request): JsonResponse
    {
        $profile = $this->authService->getProfile($request->user());

        return $this->successResponse($profile, 'Lấy thông tin tài khoản thành công.');
    }
}
