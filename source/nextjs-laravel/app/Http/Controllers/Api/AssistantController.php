<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PassportAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    public function __construct(
        protected PassportAssistantService $assistantService
    ) {}

    public function chatPassport(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_passport_id' => 'required|uuid|exists:device_passports,passport_id',
            'question' => 'required|string|min:3|max:1000',
        ]);

        $passport = \App\Models\DevicePassport::with('versions')->findOrFail($data['device_passport_id']);
        $version = $passport->versions->where('status', 'ACTIVE')->sortByDesc('version_number')->first();
        $public = $version && \App\Models\Listing::where('passport_version_id', $version->version_id)->whereIn('status',['ACTIVE','RESERVED'])->exists();
        $requestId = $version?->snapshot_data['trade_in_request_id'] ?? null;
        $owner = $requestId && \App\Models\TradeInRequest::whereKey($requestId)->where('user_id',$request->user()->user_id)->exists();
        abort_unless($public || $owner || $request->user()->hasRole(['ADMIN','INSPECTOR']),403);

        return $this->successResponse(
            $this->assistantService->answer($data['device_passport_id'], $data['question']),
            'Đã đọc hồ sơ Device Passport và tạo câu trả lời.'
        );
    }
}
