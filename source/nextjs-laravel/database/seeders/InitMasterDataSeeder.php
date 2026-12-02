<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\GradingPolicy;
use App\Models\ProductModel;
use App\Models\Role;
use App\Models\Specification;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InitMasterDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Roles
        $rolesData = [
            ['role_code' => 'BUYER', 'role_name' => 'Khách hàng'],
            ['role_code' => 'INSPECTOR', 'role_name' => 'Kỹ thuật viên'],
            ['role_code' => 'ADMIN', 'role_name' => 'Quản trị viên'],
            ['role_code' => 'CSKH', 'role_name' => 'Chăm sóc khách hàng'],
        ];

        $roles = [];
        foreach ($rolesData as $item) {
            $roles[$item['role_code']] = Role::updateOrCreate(
                ['role_code' => $item['role_code']],
                ['role_name' => $item['role_name']]
            );
        }

        // 2. Test Accounts (Password: 12345678)
        $passwordHash = Hash::make('12345678');

        $usersData = [
            [
                'full_name' => 'System Administrator',
                'email' => 'admin@reloop.vn',
                'password_hash' => $passwordHash,
                'phone' => '0901000001',
                'status' => 'ACTIVE',
                'role_code' => 'ADMIN',
            ],
            [
                'full_name' => 'Senior Inspector',
                'email' => 'inspector@reloop.vn',
                'password_hash' => $passwordHash,
                'phone' => '0901000002',
                'status' => 'ACTIVE',
                'role_code' => 'INSPECTOR',
            ],
            [
                'full_name' => 'Regular Buyer',
                'email' => 'buyer@reloop.vn',
                'password_hash' => $passwordHash,
                'phone' => '0901000003',
                'status' => 'ACTIVE',
                'role_code' => 'BUYER',
            ],
        ];

        foreach ($usersData as $data) {
            $roleCode = $data['role_code'];
            unset($data['role_code']);

            $user = User::updateOrCreate(
                ['email' => $data['email']],
                $data
            );

            if (isset($roles[$roleCode])) {
                UserRole::firstOrCreate([
                    'user_id' => $user->user_id,
                    'role_id' => $roles[$roleCode]->role_id,
                ]);
            }
        }

        // 3. Catalog Master Data: Categories
        $phoneCat = Category::updateOrCreate(
            ['name' => 'Điện thoại'],
            ['parent_category_id' => null]
        );

        $tabletCat = Category::updateOrCreate(
            ['name' => 'Máy tính bảng'],
            ['parent_category_id' => null]
        );

        // 4. Catalog Master Data: Brands
        $appleBrand = Brand::updateOrCreate(['name' => 'Apple']);
        $samsungBrand = Brand::updateOrCreate(['name' => 'Samsung']);

        // 5. Catalog Master Data: Product Models
        $iphone13 = ProductModel::updateOrCreate(
            [
                'category_id' => $phoneCat->category_id,
                'brand_id' => $appleBrand->brand_id,
                'model_name' => 'iPhone 13',
            ]
        );

        $galaxyS23 = ProductModel::updateOrCreate(
            [
                'category_id' => $phoneCat->category_id,
                'brand_id' => $samsungBrand->brand_id,
                'model_name' => 'Galaxy S23',
            ]
        );

        // 6. Sample Specifications
        Specification::updateOrCreate(
            [
                'model_id' => $iphone13->model_id,
                'ram_gb' => 4,
                'storage_gb' => 128,
                'color' => 'Midnight Blue',
            ]
        );

        Specification::updateOrCreate(
            [
                'model_id' => $galaxyS23->model_id,
                'ram_gb' => 8,
                'storage_gb' => 256,
                'color' => 'Phantom Black',
            ]
        );

        // 7. Sample Grading Policies
        foreach (['GRADE_A', 'GRADE_B', 'GRADE_A_PLUS', 'GRADE_C'] as $gradeCode) {
            $definition = GradingPolicy::definitions()[$gradeCode];
            unset($definition['appearance_criteria']);
            GradingPolicy::updateOrCreate(
                ['grade_code' => $gradeCode],
                $definition
            );
        }
        GradingPolicy::updateOrCreate(
            ['grade_code' => 'GRADE_A'],
            ['criteria' => 'Máy đẹp 99%, thân máy và màn hình không vết trầy, linh kiện zin 100%, pin > 85%']
        );

        GradingPolicy::updateOrCreate(
            ['grade_code' => 'GRADE_B'],
            ['criteria' => 'Máy đẹp 95%, có vết trầy xước nhẹ ở viền hoặc lưng, màn hình hiển thị tốt, pin > 80%']
        );
    }
}
