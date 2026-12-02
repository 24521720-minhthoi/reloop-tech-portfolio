<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingPolicy extends Model
{
    use HasFactory;

    protected $table = 'grading_policies';
    protected $primaryKey = 'policy_id';

    protected $fillable = [
        'grade_code',
        'grade_label_international',
        'grade_label_vn',
        'criteria',
    ];

    public static function definitions(): array
    {
        return [
            'GRADE_A_PLUS' => [
                'grade_label_international' => 'A+ / Like New',
                'grade_label_vn' => 'Như mới',
                'appearance_criteria' => 'Ngoại hình như mới, rất ít dấu vết sử dụng. Pin, chức năng và phụ kiện được ghi riêng trong hồ sơ.',
                'criteria' => 'Zin all, pin >= 95%, vỏ đẹp không trầy.',
            ],
            'GRADE_A' => [
                'grade_label_international' => 'A / Excellent',
                'grade_label_vn' => 'Cũ đẹp',
                'appearance_criteria' => 'Ngoại hình đẹp, có thể có dấu sử dụng nhẹ. Xem ảnh và ghi chú của đúng chiếc máy.',
                'criteria' => 'Trầy dăm nhẹ góc nhỏ, pin 85%-95%, nguyên bản.',
            ],
            'GRADE_B' => [
                'grade_label_international' => 'B / Visible Wear',
                'grade_label_vn' => 'Trầy xước',
                'appearance_criteria' => 'Có vết trầy xước nhìn thấy được trên vỏ hoặc viền. Tình trạng chức năng được ghi riêng.',
                'criteria' => 'Cấn nhẹ/xước nhẹ, pin < 85% hoặc đã thay pin mới ReLoop.',
            ],
            'GRADE_C' => [
                'grade_label_international' => 'C / Heavy Wear',
                'grade_label_vn' => 'Xước cấn',
                'appearance_criteria' => 'Có dấu sử dụng rõ, vết xước hoặc cấn trên thân máy. Đọc kỹ ảnh, ghi chú ngoại hình và các lỗi được công bố.',
                'criteria' => 'Vỏ xước nhiều, lỗi nhẹ như mất FaceID/TrueTone.',
            ],
        ];
    }

    public static function detailsFor(?string $gradeCode): array
    {
        $definition = self::definitions()[$gradeCode] ?? null;

        return [
            'grade_code' => $gradeCode,
            'grade_label_international' => $definition['grade_label_international'] ?? null,
            'grade_label_vn' => $definition['grade_label_vn'] ?? null,
            'criteria' => $definition['appearance_criteria'] ?? null,
        ];
    }

    public static function fromSourceCondition(?string $condition): ?string
    {
        $condition = mb_strtolower(trim($condition ?? ''));
        return match (true) {
            (bool) preg_match('/like\s*new|như\s*mới/u', $condition) => 'GRADE_A_PLUS',
            (bool) preg_match('/xước\s*cấn|cấn|móp/u', $condition) => 'GRADE_C',
            (bool) preg_match('/trầy|xước/u', $condition) => 'GRADE_B',
            (bool) preg_match('/đẹp/u', $condition) => 'GRADE_A',
            default => null,
        };
    }

    public function getGradeLabelVnAttribute(?string $value): ?string
    {
        return self::definitions()[$this->grade_code]['grade_label_vn'] ?? $value;
    }

    public function getGradeLabelInternationalAttribute(?string $value): ?string
    {
        return self::definitions()[$this->grade_code]['grade_label_international'] ?? $value;
    }

    public function getCriteriaAttribute(?string $value): ?string
    {
        return self::definitions()[$this->grade_code]['criteria'] ?? $value;
    }

    public function gradeAssessments(): HasMany
    {
        return $this->hasMany(GradeAssessment::class, 'policy_id', 'policy_id');
    }
}
