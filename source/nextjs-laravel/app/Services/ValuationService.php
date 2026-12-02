<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ProductModel;
use Carbon\Carbon;

class ValuationService
{
    // Bước 1: Ngoại hình (Cosmetic Condition) - KEH Benchmark
    public const COSMETIC_LIKE_NEW_99 = 'LIKE_NEW_99';
    public const COSMETIC_MINOR_SCRATCH_98 = 'MINOR_SCRATCH_98';
    public const COSMETIC_HEAVY_SCRATCH_95 = 'HEAVY_SCRATCH_95';
    public const COSMETIC_DENTED_88 = 'DENTED_88';

    // Bước 2: Màn hình & Linh kiện (Screen & Battery)
    public const SCREEN_ORIGINAL_INTACT = 'ORIGINAL_INTACT';
    public const SCREEN_SCRATCHED = 'SCRATCHED';
    public const SCREEN_REPLACED = 'REPLACED';

    public const BATTERY_HEALTH_ABOVE_85 = 'HEALTH_ABOVE_85';
    public const BATTERY_HEALTH_BELOW_85 = 'HEALTH_BELOW_85';
    public const BATTERY_REPLACED = 'REPLACED';

    // Bước 3: Phụ kiện đi kèm (Accessories)
    public const ACCESSORY_FULL_BOX = 'FULL_BOX';
    public const ACCESSORY_CABLE_ONLY = 'CABLE_ONLY';
    public const ACCESSORY_NO_ACCESSORY = 'NO_ACCESSORY';

    public const COSMETIC_LABELS = [
        self::COSMETIC_LIKE_NEW_99 => '99% / Like New (Vỏ đẹp không trầy xước, zin nguyên bản)',
        self::COSMETIC_MINOR_SCRATCH_98 => '98% / Trầy dăm nhẹ (Xước góc rất nhỏ, tổng thể đẹp)',
        self::COSMETIC_HEAVY_SCRATCH_95 => '95% / Trầy xước nhiều (Có vết xước rõ hoặc cấn viền nhẹ)',
        self::COSMETIC_DENTED_88 => '88% / Cấn móp sâu (Vỏ xước nhiều hoặc móp cạnh)',
    ];

    public const SCREEN_LABELS = [
        self::SCREEN_ORIGINAL_INTACT => 'Màn hình zin nguyên bản (Không ám ố, không trầy)',
        self::SCREEN_SCRATCHED => 'Màn hình trầy xước nhẹ (Hiển thị và cảm ứng bình thường)',
        self::SCREEN_REPLACED => 'Màn hình đã từng thay thế / sửa chữa',
    ];

    public const BATTERY_LABELS = [
        self::BATTERY_HEALTH_ABOVE_85 => 'Pin Zin tốt trên 85% (Hiệu năng đỉnh)',
        self::BATTERY_HEALTH_BELOW_85 => 'Pin chai dưới 85% (Cần thay mới)',
        self::BATTERY_REPLACED => 'Pin đã thay thế linh kiện mới',
    ];

    public const ACCESSORY_LABELS = [
        self::ACCESSORY_FULL_BOX => 'Full Box (Đầy đủ hộp trùng IMEI & cáp sạc zin)',
        self::ACCESSORY_CABLE_ONLY => 'Chỉ có cáp sạc (Không kèm hộp)',
        self::ACCESSORY_NO_ACCESSORY => 'Máy trần (Không có phụ kiện)',
    ];

    /**
     * Calculate instant preliminary valuation based on the 3-step KEH questionnaire.
     *
     * @param int $modelId
     * @param array $attributes
     * @return array{preliminary_price: float, summary_selections: array, quote_expires_at: Carbon}
     */
    public function calculateInstantValuation(int $modelId, array $attributes = []): array
    {
        $explanation = $this->explainPreliminaryPrice($modelId, $attributes);
        $preliminaryPrice = $explanation['price'];
        $summarySelections = $this->buildSummarySelections($attributes);
        $quoteExpiresAt = Carbon::now()->addHours(48);

        return [
            'preliminary_price' => $preliminaryPrice,
            'summary_selections' => $summarySelections,
            'quote_expires_at' => $quoteExpiresAt,
            'explanation' => $explanation,
        ];
    }

    /**
     * Compute preliminary price based on base price, storage, and 3-step questionnaire multipliers.
     */
    public function calculatePreliminaryPrice(int $modelId, array $attributes = []): float
    {
        return (float) $this->explainPreliminaryPrice($modelId, $attributes)['price'];
    }

    public function explainPreliminaryPrice(int $modelId, array $attributes = []): array
    {
        // Explicit price provided without questionnaire override
        if (! empty($attributes['preliminary_price']) && is_numeric($attributes['preliminary_price']) && (float) $attributes['preliminary_price'] > 0 && empty($attributes['cosmetic_condition'])) {
            return ['price'=>(float) $attributes['preliminary_price'],'source'=>'LEGACY_INPUT','source_label'=>'Giá nhập qua luồng cũ, chưa đối chiếu thị trường','is_demo'=>true];
        }

        $model = ProductModel::with(['brand', 'category'])->find($modelId);
        $basePrice = 8000000.0;
        $source='DEMO_FALLBACK'; $count=0; $average=null; $demo=true;

        if ($model) {
            $brandName = strtolower($model->brand?->name ?? '');
            $modelName = strtolower($model->model_name ?? '');

            // Check active listings for market average
            $avgListingPrice = Listing::whereHas('deviceUnit', function ($q) use ($modelId) {
                $q->where('model_id', $modelId);
            })->where('status', 'ACTIVE')->avg('price');

            if ($avgListingPrice && $avgListingPrice > 0) {
                $basePrice = (float) $avgListingPrice * 0.70;
                $source='INTERNAL_LISTINGS'; $average=(float)$avgListingPrice;
                $samples=Listing::whereHas('deviceUnit',fn($q)=>$q->where('model_id',$modelId))->where('status','ACTIVE')->get(['title']);
                $count=$samples->count(); $demo=$samples->contains(fn($item)=>preg_match('/test|mẫu/iu',$item->title));
            } else {
                if (str_contains($brandName, 'apple') || str_contains($modelName, 'iphone')) {
                    $basePrice = 12000000.0;
                } elseif (str_contains($brandName, 'samsung') || str_contains($modelName, 'galaxy')) {
                    $basePrice = 10000000.0;
                } elseif (str_contains($modelName, 'ipad') || str_contains($modelName, 'tablet')) {
                    $basePrice = 9000000.0;
                } else {
                    $basePrice = 6500000.0;
                }
            }
        }

        // Storage adjustment
        $storage = (int) ($attributes['storage_gb'] ?? 128);
        $storageAdjustment = 0.0;
        if ($storage >= 512) {
            $storageAdjustment = 2000000.0;
        } elseif ($storage >= 256) {
            $storageAdjustment = 1000000.0;
        }

        // Bước 1: Ngoại hình (Cosmetic)
        $cosmetic = strtoupper((string) ($attributes['cosmetic_condition'] ?? ''));
        if (empty($cosmetic)) {
            // Legacy fallback to declared_condition / condition
            $legacyCondition = strtoupper((string) ($attributes['declared_condition'] ?? $attributes['condition'] ?? 'GOOD'));
            $cosmeticMultiplier = match ($legacyCondition) {
                'LIKE_NEW', 'GRADE_A', 'EXCELLENT', 'NEW' => 1.00,
                'GOOD', 'GRADE_B' => 0.85,
                'FAIR', 'GRADE_C' => 0.70,
                'POOR', 'GRADE_D' => 0.50,
                default => 0.85,
            };
        } else {
            $cosmeticMultiplier = match ($cosmetic) {
                self::COSMETIC_LIKE_NEW_99 => 1.00,
                self::COSMETIC_MINOR_SCRATCH_98 => 0.90,
                self::COSMETIC_HEAVY_SCRATCH_95 => 0.80,
                self::COSMETIC_DENTED_88 => 0.65,
                default => 0.85,
            };
        }

        // Bước 2: Màn hình (Screen)
        $screen = strtoupper((string) ($attributes['screen_status'] ?? ''));
        $screenMultiplier = match ($screen) {
            self::SCREEN_ORIGINAL_INTACT => 1.00,
            self::SCREEN_SCRATCHED => 0.93,
            self::SCREEN_REPLACED => 0.80,
            default => 1.00,
        };

        // Bước 2: Pin (Battery)
        $battery = strtoupper((string) ($attributes['battery_status'] ?? ''));
        $batteryMultiplier = match ($battery) {
            self::BATTERY_HEALTH_ABOVE_85 => 1.00,
            self::BATTERY_HEALTH_BELOW_85 => 0.92,
            self::BATTERY_REPLACED => 0.95,
            default => 1.00,
        };

        // Bước 3: Phụ kiện (Accessories)
        $accessories = strtoupper((string) ($attributes['accessories'] ?? ''));
        $accessoryAdjustment = match ($accessories) {
            self::ACCESSORY_FULL_BOX => 300000.0,
            self::ACCESSORY_CABLE_ONLY => 0.0,
            self::ACCESSORY_NO_ACCESSORY => -200000.0,
            default => 0.0,
        };

        $calculated = ($basePrice + $storageAdjustment) * $cosmeticMultiplier * $screenMultiplier * $batteryMultiplier + $accessoryAdjustment;

        return ['price'=>max(1000000.0, round($calculated / 50000.0) * 50000.0), 'source'=>$source,'source_label'=>$source==='INTERNAL_LISTINGS' ? 'Giá niêm yết nội bộ ReLoop × 70%' : 'Giá mẫu theo hãng / model (chưa có mốc thị trường)', 'is_demo'=>(bool)$demo, 'sample_count'=>$count, 'average_listing_price'=>$average, 'base_price'=>$basePrice, 'storage_adjustment'=>$storageAdjustment,'cosmetic_multiplier'=>$cosmeticMultiplier,'screen_multiplier'=>$screenMultiplier,'battery_multiplier'=>$batteryMultiplier,'accessory_adjustment'=>$accessoryAdjustment,'rounding'=>50000,'minimum'=>1000000,'formula'=>'(Giá cơ sở + điều chỉnh bộ nhớ) × ngoại hình × màn hình × pin + phụ kiện; làm tròn 50.000đ, sàn 1.000.000đ','calculated_at'=>now()->toIso8601String(), 'notice'=>'Ước tính từ quy tắc nội bộ, không phải AI dự báo hoặc giá giao dịch thị trường đã xác minh. Giá cuối cùng cần kiểm định và khách xác nhận.'];
    }

    /**
     * Build human-readable summary of selections for UI display.
     */
    public function buildSummarySelections(array $attributes): array
    {
        $cosmeticCode = strtoupper((string) ($attributes['cosmetic_condition'] ?? ''));
        if (empty($cosmeticCode)) {
            $legacy = strtoupper((string) ($attributes['declared_condition'] ?? $attributes['condition'] ?? 'LIKE_NEW'));
            $cosmeticCode = match ($legacy) {
                'LIKE_NEW', 'NEW', 'GRADE_A' => self::COSMETIC_LIKE_NEW_99,
                'GOOD', 'GRADE_B' => self::COSMETIC_MINOR_SCRATCH_98,
                'FAIR', 'GRADE_C' => self::COSMETIC_HEAVY_SCRATCH_95,
                default => self::COSMETIC_DENTED_88,
            };
        }

        $screenCode = strtoupper((string) ($attributes['screen_status'] ?? self::SCREEN_ORIGINAL_INTACT));
        $batteryCode = strtoupper((string) ($attributes['battery_status'] ?? self::BATTERY_HEALTH_ABOVE_85));
        $accessoryCode = strtoupper((string) ($attributes['accessories'] ?? self::ACCESSORY_FULL_BOX));

        $summary = [
            'cosmetic_condition' => [
                'code' => $cosmeticCode,
                'label' => self::COSMETIC_LABELS[$cosmeticCode] ?? $cosmeticCode,
                'step' => 1,
                'step_name' => 'Ngoại hình',
            ],
            'screen_status' => [
                'code' => $screenCode,
                'label' => self::SCREEN_LABELS[$screenCode] ?? $screenCode,
                'step' => 2,
                'step_name' => 'Màn hình',
            ],
            'battery_status' => [
                'code' => $batteryCode,
                'label' => self::BATTERY_LABELS[$batteryCode] ?? $batteryCode,
                'step' => 2,
                'step_name' => 'Pin',
            ],
            'accessories' => [
                'code' => $accessoryCode,
                'label' => self::ACCESSORY_LABELS[$accessoryCode] ?? $accessoryCode,
                'step' => 3,
                'step_name' => 'Phụ kiện',
            ],
        ];

        if (! empty($attributes['storage_gb'])) {
            $storage = (int) $attributes['storage_gb'];
            $summary['storage'] = [
                'code' => "{$storage}GB",
                'label' => "Dung lượng bộ nhớ: {$storage}GB",
            ];
        }

        return $summary;
    }
}
