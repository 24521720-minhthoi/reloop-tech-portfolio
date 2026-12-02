<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerAddress;
use App\Models\CustomerWishlist;
use App\Models\Listing;
use App\Services\AuthService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function updateProfile(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:120', 'regex:/\S/u'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 () .-]{8,30}$/'],
        ]);
        $request->user()->update($data);

        return $this->successResponse($auth->getProfile($request->user()), 'Đã lưu thông tin tài khoản.');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed', 'different:current_password'],
        ]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => ['Mật khẩu hiện tại không chính xác.']]);
        }

        DB::transaction(function () use ($user, $request, $data) {
            $user->update(['password_hash' => Hash::make($data['password'])]);
            $user->setRememberToken(Str::random(60));
            $user->save();
            $user->tokens()->where('id', '!=', $request->user()->currentAccessToken()->getKey())->delete();
            Password::deleteToken($user);
        });

        return $this->successResponse(null, 'Đã đổi mật khẩu và đăng xuất các thiết bị khác.');
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $user = \App\Models\User::where('email', $data['email'])->where('status', 'ACTIVE')->first();
        if ($user) {
            Password::sendResetLink($data);
        }

        // The response is identical for unknown, blocked and recently requested accounts.
        return $this->successResponse(null, 'Nếu email thuộc tài khoản đang hoạt động, bạn sẽ nhận được liên kết đặt lại mật khẩu.');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);
        $data['password_confirmation'] = $request->input('password_confirmation');
        $status = Password::reset($data, function ($user, $password) {
            if ($user->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['email' => ['Không thể đặt lại mật khẩu cho tài khoản này.']]);
            }
            DB::transaction(function () use ($user, $password) {
                $user->update(['password_hash' => Hash::make($password)]);
                $user->setRememberToken(Str::random(60));
                $user->save();
                $user->tokens()->delete();
            });
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => ['Liên kết không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu liên kết mới.']]);
        }

        return $this->successResponse(null, 'Đã đặt lại mật khẩu. Bạn có thể đăng nhập bằng mật khẩu mới.');
    }

    public function addresses(Request $request): JsonResponse
    {
        return $this->successResponse(CustomerAddress::where('user_id', $request->user()->user_id)
            ->orderByDesc('is_default')->oldest()->get());
    }

    public function saveAddress(Request $request, ?string $id = null): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 () .-]{8,30}$/'],
            'province' => ['required', 'string', 'max:120'],
            'ward' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'min:5', 'max:500'],
            'province_id' => ['nullable', 'integer', 'min:1'],
            'ward_id' => ['nullable', 'integer', 'min:1'],
            'district_id' => ['nullable', 'integer', 'min:1'],
            'ward_code' => ['nullable', 'string', 'max:30'],
            'is_default' => ['required', 'boolean'],
        ]);
        $address = DB::transaction(function () use ($request, $id, $data) {
            $user = \App\Models\User::whereKey($request->user()->user_id)->lockForUpdate()->firstOrFail();
            $query = CustomerAddress::where('user_id', $user->user_id);
            $existing = $id ? (clone $query)->findOrFail($id) : null;
            if (! $existing && (clone $query)->count() >= 20) {
                throw ValidationException::withMessages(['address' => ['Bạn có thể lưu tối đa 20 địa chỉ.']]);
            }
            $default = $data['is_default'] || ! (clone $query)->where('is_default', true)->exists() || (bool) $existing?->is_default;
            if ($default) {
                (clone $query)->update(['is_default' => false]);
            }
            $values = [...$data, 'user_id' => $user->user_id, 'is_default' => $default];
            if ($existing) {
                $existing->update($values);
                return $existing->fresh();
            }

            return CustomerAddress::create($values);
        });

        return $this->successResponse($address, 'Đã lưu địa chỉ.', $id ? 200 : 201);
    }

    public function deleteAddress(Request $request, string $id): JsonResponse
    {
        DB::transaction(function () use ($request, $id) {
            \App\Models\User::whereKey($request->user()->user_id)->lockForUpdate()->firstOrFail();
            $query = CustomerAddress::where('user_id', $request->user()->user_id);
            $address = (clone $query)->findOrFail($id);
            $default = $address->is_default;
            $address->delete();
            if ($default) {
                (clone $query)->oldest()->first()?->update(['is_default' => true]);
            }
        });

        return $this->successResponse(null, 'Đã xóa địa chỉ.');
    }

    public function wishlist(Request $request, CatalogController $catalog): JsonResponse
    {
        $entries = CustomerWishlist::where('user_id', $request->user()->user_id)
            ->with(['listing.deviceUnit.productModel.brand', 'listing.deviceUnit.productModel.category', 'listing.passportVersion'])
            ->latest()->get();

        return $this->successResponse([
            'listing_ids' => $entries->pluck('listing_id')->values(),
            'items' => $entries->map(fn ($entry) => [
                'listing_id' => $entry->listing_id,
                'saved_at' => $entry->created_at,
                'listing' => $entry->listing && in_array($entry->listing->status, ['ACTIVE', 'RESERVED'], true)
                    ? $catalog->present($entry->listing) : null,
            ])->values(),
        ]);
    }

    public function saveWishlist(Request $request, string $id): JsonResponse
    {
        Listing::whereIn('status', ['ACTIVE', 'RESERVED'])->findOrFail($id);
        CustomerWishlist::firstOrCreate(['user_id' => $request->user()->user_id, 'listing_id' => $id]);

        return $this->successResponse(['listing_id' => $id], 'Đã lưu vào danh sách yêu thích.');
    }

    public function deleteWishlist(Request $request, string $id): JsonResponse
    {
        CustomerWishlist::where('user_id', $request->user()->user_id)->where('listing_id', $id)->delete();

        return $this->successResponse(null, 'Đã bỏ lưu thiết bị.');
    }
}
