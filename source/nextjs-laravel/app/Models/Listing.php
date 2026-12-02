<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Listing extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'listings';
    protected $primaryKey = 'listing_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'device_unit_id',
        'passport_version_id',
        'title',
        'price',
        'status',
        'image_url',
        'description',
    ];

    protected $casts = [
        'price' => 'decimal:0',
    ];

    protected $appends = [
        'grade_code',
        'grade_label_vn',
        'device_passport_tab',
    ];

    public function getGradeCodeAttribute(): string
    {
        $snapshot = $this->passportVersion?->snapshot_data ?? [];
        $grade = $snapshot['grade_code'] ?? $snapshot['grade'] ?? 'UNKNOWN';
        return $grade === 'UNKNOWN' ? (GradingPolicy::fromSourceCondition($snapshot['condition_label_source'] ?? null) ?? $grade) : $grade;
    }

    public function getTitleAttribute(?string $value): string
    {
        return preg_replace('/\s*[·—–-]\s*(?:Demo|Mẫu test)\s*$/iu', '', $value ?? '');
    }

    public function getDescriptionAttribute(?string $value): ?string
    {
        $snapshot = $this->passportVersion?->snapshot_data ?? [];
        if (($snapshot['origin'] ?? '') === 'DEMO') return 'Xem cấu hình và tình trạng từng hạng mục trong hồ sơ sản phẩm. Liên hệ ReLoop để được tư vấn chi tiết.';
        if (($snapshot['origin'] ?? '') === 'CRAWL_DEMO') return preg_replace('/^MẪU DEMO[^\r\n]*(?:\r?\n){0,2}/u', '', $value ?? '');
        return $value;
    }

    public function getGradeLabelVnAttribute(): string
    {
        return GradingPolicy::detailsFor($this->grade_code)['grade_label_vn'] ?? 'Đã qua sử dụng';
    }

    public function getDevicePassportTabAttribute(): array
    {
        $gradeCode = $this->grade_code;
        $gradeDetails = GradingPolicy::detailsFor($gradeCode);
        $snapshot = $this->passportVersion?->snapshot_data ?? [];
        $passportCode = $snapshot['device_passport_code'] ?? $snapshot['passport_code'] ?? $this->passportVersion?->passport_id ?? 'Chưa công bố';

        $tradeInRequestId = $snapshot['trade_in_request_id'] ?? null;
        $inspection = null;
        if ($tradeInRequestId) {
            $inspection = Inspection::with('testResults')->where('request_id', $tradeInRequestId)->where('status', 'COMPLETED')->latest()->first();
        }

        $checklist = [];
        if (($snapshot['origin'] ?? '') === 'CRAWL_DEMO') {
            $checklist = [
                ['component_name'=>'Ngoại hình','status'=>'OBSERVED','pass_status'=>null,'is_original'=>null,'note'=>$snapshot['condition_label_source'] ?? 'Chưa công bố ghi chú ngoại hình.'],
                ['component_name'=>'Chức năng & linh kiện','status'=>'UNKNOWN','pass_status'=>null,'is_original'=>null,'note'=>'Chưa công bố kết quả kiểm tra chi tiết. Liên hệ nhân viên để được xác nhận.'],
                ['component_name'=>'Sức khỏe pin','status'=>'UNKNOWN','pass_status'=>null,'is_original'=>null,'note'=>'Chưa công bố số đo sức khỏe pin của chiếc máy này.'],
                ['component_name'=>'Phụ kiện đi kèm','status'=>empty($snapshot['accessories'])?'UNKNOWN':'OBSERVED','pass_status'=>null,'is_original'=>null,'note'=>$snapshot['accessories'] ?? 'Liên hệ nhân viên để xác nhận phụ kiện đi kèm.'],
            ];
        } elseif (($snapshot['origin'] ?? '') === 'DEMO') {
            $checklist = [['component_name'=>'Tình trạng thiết bị','status'=>'UNKNOWN','pass_status'=>null,'is_original'=>null,'note'=>'Liên hệ nhân viên để xác nhận thông tin kiểm tra và phụ kiện của chiếc máy.']];
        } elseif (!empty($snapshot['checklist']) && is_array($snapshot['checklist'])) {
            $checklist = array_values($snapshot['checklist']);
        } elseif ($inspection && $inspection->testResults->isNotEmpty()) {
            foreach ($inspection->testResults as $test) {
                $compName = $test->component_name;
                $isPass = (bool) $test->pass_status;
                $noteLower = strtolower($test->note ?? '');
                $isReplaced = str_contains($noteLower, 'thay') || str_contains($noteLower, 'replaced');

                $status = $isReplaced ? 'REPLACED' : ($isPass ? 'PASS' : 'FAILED');

                $checklist[] = [
                    'component_name' => $compName,
                    'status' => $status,
                    'is_original' => $isReplaced ? false : null,
                    'pass_status' => $isPass,
                    'note' => $test->note ?? ($isPass ? 'Đạt tiêu chuẩn xuất sắc' : 'Cần lưu ý'),
                ];
            }
        } else {
            $checklist = [['component_name'=>'Hồ sơ kiểm định', 'status'=>'UNKNOWN', 'is_original'=>null, 'pass_status'=>null, 'note'=>'Chưa có checklist kiểm định được công bố. Hãy hỏi nhân viên; không suy ra pin, linh kiện hoặc chức năng từ hạng ngoại hình.']];
        }

        return [
            'grade_badge' => [
                'grade_code' => $gradeCode,
                'grade_label_vn' => $gradeDetails['grade_label_vn'] ?? 'Đã qua sử dụng',
                'grade_label_international' => $gradeDetails['grade_label_international'] ?? 'Pre-owned',
                'badge_text' => $gradeDetails['grade_label_vn'] ?? 'Đã qua sử dụng',
                'criteria' => $gradeDetails['criteria'] ?? null,
            ],
            'checklist' => $checklist,
            'passport_code' => $passportCode,
            'verified_at' => $snapshot['verified_at'] ?? null,
        ];
    }

    public function deviceUnit(): BelongsTo
    {
        return $this->belongsTo(DeviceUnit::class, 'device_unit_id', 'device_unit_id');
    }

    public function passportVersion(): BelongsTo
    {
        return $this->belongsTo(PassportVersion::class, 'passport_version_id', 'version_id');
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class, 'listing_id', 'listing_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'listing_id', 'listing_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'listing_id', 'listing_id');
    }

    public function activeReservation(): HasOne
    {
        return $this->hasOne(Reservation::class, 'listing_id', 'listing_id')
            ->where('status', 'ACTIVE')
            ->where('expires_at', '>', now());
    }
}
