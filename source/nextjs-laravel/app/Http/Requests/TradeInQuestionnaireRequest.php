<?php

namespace App\Http\Requests;

use App\Services\ValuationService;
use Illuminate\Foundation\Http\FormRequest;

class TradeInQuestionnaireRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'model_id' => 'required|integer|exists:product_models,model_id',

            // Bước 1: Ngoại hình (Cosmetic Condition)
            'cosmetic_condition' => [
                'nullable',
                'string',
                'in:' . implode(',', [
                    ValuationService::COSMETIC_LIKE_NEW_99,
                    ValuationService::COSMETIC_MINOR_SCRATCH_98,
                    ValuationService::COSMETIC_HEAVY_SCRATCH_95,
                    ValuationService::COSMETIC_DENTED_88,
                ]),
            ],

            // Bước 2: Màn hình & Linh kiện (Screen & Battery)
            'screen_status' => [
                'nullable',
                'string',
                'in:' . implode(',', [
                    ValuationService::SCREEN_ORIGINAL_INTACT,
                    ValuationService::SCREEN_SCRATCHED,
                    ValuationService::SCREEN_REPLACED,
                ]),
            ],
            'battery_status' => [
                'nullable',
                'string',
                'in:' . implode(',', [
                    ValuationService::BATTERY_HEALTH_ABOVE_85,
                    ValuationService::BATTERY_HEALTH_BELOW_85,
                    ValuationService::BATTERY_REPLACED,
                ]),
            ],

            // Bước 3: Phụ kiện đi kèm (Accessories)
            'accessories' => [
                'nullable',
                'string',
                'in:' . implode(',', [
                    ValuationService::ACCESSORY_FULL_BOX,
                    ValuationService::ACCESSORY_CABLE_ONLY,
                    ValuationService::ACCESSORY_NO_ACCESSORY,
                ]),
            ],

            // Logistics & Vận đơn
            'delivery_method' => 'nullable|string|in:DOOR_TO_DOOR_PICKUP,DROP_OFF',
            'pickup_address' => 'nullable|string|max:500',
            'pickup_contact_name' => 'nullable|string|max:100',
            'pickup_contact_phone' => 'nullable|string|max:30',

            // Tùy chọn bổ sung & Tương thích ngược
            'storage_gb' => 'nullable|integer',
            'declared_condition' => 'nullable|string|max:50',
            'condition' => 'nullable|string|max:50',
            'preliminary_price' => 'nullable|numeric|min:0',
            'evidences' => 'nullable|array',
            'evidences.*.media_url' => 'required|string',
            'evidences.*.evidence_type' => 'nullable|string|max:30',
        ];
    }

    /**
     * Custom validation messages in Vietnamese.
     */
    public function messages(): array
    {
        return [
            'model_id.required' => 'Vui lòng chọn model thiết bị cần thu mua.',
            'model_id.exists' => 'Model thiết bị được chọn không tồn tại trong hệ thống.',
            'cosmetic_condition.in' => 'Tình trạng ngoại hình không hợp lệ theo chuẩn KEH (LIKE_NEW_99, MINOR_SCRATCH_98, HEAVY_SCRATCH_95, DENTED_88).',
            'screen_status.in' => 'Trạng thái màn hình không hợp lệ (ORIGINAL_INTACT, SCRATCHED, REPLACED).',
            'battery_status.in' => 'Trạng thái pin không hợp lệ (HEALTH_ABOVE_85, HEALTH_BELOW_85, REPLACED).',
            'accessories.in' => 'Tùy chọn phụ kiện không hợp lệ (FULL_BOX, CABLE_ONLY, NO_ACCESSORY).',
            'evidences.*.media_url.required' => 'Đường dẫn ảnh/video minh chứng không được để trống.',
        ];
    }
}
