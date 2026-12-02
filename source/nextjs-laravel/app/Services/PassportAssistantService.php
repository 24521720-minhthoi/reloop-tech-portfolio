<?php

namespace App\Services;

use App\Models\DevicePassport;
use App\Models\Inspection;
use App\Models\GradingPolicy;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PassportAssistantService
{
    public function answer(string $passportId, string $question): array
    {
        $passport = DevicePassport::with([
            'deviceUnit.productModel.brand',
            'deviceUnit.identifiers',
            'versions' => fn ($query) => $query->orderBy('version_number'),
        ])->find($passportId);

        if (! $passport) {
            throw ValidationException::withMessages([
                'device_passport_id' => ['Không tìm thấy Device Passport.'],
            ]);
        }

        $activeVersion = $passport->versions
            ->where('status', 'ACTIVE')
            ->sortByDesc('version_number')
            ->first();
        $versions = $activeVersion ? collect([$activeVersion]) : collect();
        $requestIds = $versions->pluck('snapshot_data')
            ->map(fn (array $snapshot) => $snapshot['trade_in_request_id'] ?? null)
            ->filter()
            ->unique()
            ->values();
        $inspections = Inspection::with(['testResults', 'gradeAssessments.policy', 'tradeInRequest'])
            ->whereIn('request_id', $requestIds)
            ->where('status', 'COMPLETED')
            ->latest()
            ->get();
        $latest = $activeVersion;
        $snapshot = $latest?->snapshot_data ?? [];
        $tests = $inspections->flatMap->testResults;
        $battery = $tests->first(fn ($test) => str_contains(strtolower($test->component_name), 'pin')
            || str_contains(strtolower($test->component_name), 'battery'));
        $parts = $tests->filter(fn ($test) => str_contains(strtolower($test->component_name), 'linh')
            || str_contains(strtolower($test->component_name), 'part')
            || str_contains(strtolower($test->note ?? ''), 'thay'));
        $grades = $inspections->flatMap->gradeAssessments;
        $gradeCode = $grades->pluck('grade_code')->filter()->unique()->last()
            ?? ($snapshot['grade_code'] ?? $snapshot['grade'] ?? null);
        $gradeDetails = GradingPolicy::detailsFor($gradeCode);

        return [
            'answer' => $this->composeAnswer($question, $battery, $parts, $grades, $snapshot),
            'grounded' => true,
            'grade_code' => $gradeDetails['grade_code'],
            'grade_label_vn' => $gradeDetails['grade_label_vn'],
            'grade_label_international' => $gradeDetails['grade_label_international'],
            'data_available' => [
                'battery_test' => (bool) $battery,
                'component_history' => $parts->isNotEmpty(),
                'grade_assessment' => $grades->isNotEmpty(),
            ],
            'sources' => [
                'passport_id' => $passport->passport_id,
                'passport_version' => $latest?->version_number,
                'inspection_ids' => $inspections->pluck('inspection_id')->values(),
            ],
        ];
    }

    private function composeAnswer(
        string $question,
        mixed $battery,
        Collection $parts,
        Collection $grades,
        array $snapshot
    ): string {
        $answers = [];
        $question = strtolower($question);

        if (str_contains($question, 'pin') || str_contains($question, 'battery')) {
            $answers[] = $battery
                ? 'Thông tin pin: '.($battery->note ?: ($battery->pass_status ? 'Đạt kiểm định.' : 'Không đạt kiểm định.'))
                : 'Hồ sơ chưa có kết quả kiểm định pin, nên tôi không thể xác định dung lượng hoặc tình trạng pin.';
        }

        if (str_contains($question, 'linh') || str_contains($question, 'thay') || str_contains($question, 'part')) {
            $answers[] = $parts->isNotEmpty()
                ? 'Lịch sử linh kiện: '.$parts->map(fn ($test) => $test->component_name.': '.($test->note ?: 'đã được ghi nhận trong kiểm định.'))->implode('; ')
                : 'Hồ sơ chưa ghi nhận việc thay linh kiện; tôi không suy đoán ngoài dữ liệu kiểm định.';
        }

        if (str_contains($question, 'grade') || str_contains($question, 'hạng') || str_contains($question, 'phân loại')) {
            $answers[] = $grades->isNotEmpty()
                ? 'Phân hạng: '.$grades->map(function ($grade) {
                    $details = GradingPolicy::detailsFor($grade->grade_code);

                    return $details['grade_code'].' ('.$details['grade_label_vn'].')';
                })->unique()->implode(', ')
                : 'Hồ sơ chưa có kết quả phân hạng được duyệt.';
        }

        if ($answers === []) {
            $answers[] = 'Tôi chỉ giải thích thông tin có trong hồ sơ kiểm định đã được duyệt. Dữ liệu phù hợp cho câu hỏi này chưa có trong Passport.';
        }

        return implode(' ', $answers);
    }
}
