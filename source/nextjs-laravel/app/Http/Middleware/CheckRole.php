<?php

namespace App\Http\Middleware;

use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    use ApiResponseTrait;

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return $this->errorResponse(
                'Chưa xác thực người dùng. Vui lòng đăng nhập.',
                ['auth' => 'Unauthenticated'],
                Response::HTTP_UNAUTHORIZED
            );
        }

        // Retrieve role codes assigned to user via user_roles
        $userRoleCodes = $user->roles()->pluck('roles.role_code')->toArray();

        // If no roles specified in route parameter, just allow authenticated user
        if (empty($roles)) {
            return $next($request);
        }

        $upperUserRoles = array_map('strtoupper', $userRoleCodes);
        if ($user->status !== 'ACTIVE') {
            return $this->errorResponse('Tài khoản đã bị khóa.', null, Response::HTTP_FORBIDDEN);
        }
        if ($roles === ['BUYER'] && array_intersect(['ADMIN', 'INSPECTOR'], $upperUserRoles)) {
            return $this->errorResponse('Tài khoản nhân viên sử dụng khu quản trị. Vui lòng dùng tài khoản khách hàng để mua bán.', null, Response::HTTP_FORBIDDEN);
        }
        $hasAccess = false;

        foreach ($roles as $role) {
            if (in_array(strtoupper(trim($role)), $upperUserRoles, true)) {
                $hasAccess = true;
                break;
            }
        }

        if (! $hasAccess) {
            return $this->errorResponse(
                'Bạn không có quyền truy cập chức năng này.',
                [
                    'required_roles' => $roles,
                    'user_roles' => $userRoleCodes,
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        return $next($request);
    }
}
