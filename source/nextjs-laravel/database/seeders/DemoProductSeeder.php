<?php

namespace Database\Seeders;

use App\Models\{Brand, Category, CustodyRecord, DeviceIdentifier, DevicePassport, DeviceUnit, LifecycleCycle, Listing, PassportVersion, ProductModel, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoProductSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) throw new \RuntimeException('Demo products are restricted to local/testing environments.');
        $warehouse = User::where('status', 'ACTIVE')->whereHas('roles', fn ($q) => $q->where('role_code', 'ADMIN'))->firstOrFail();
        $created = 0;
        DB::transaction(function () use ($warehouse, &$created) {
            foreach ($this->products() as $index => $item) {
                $serial = 'RLT-DEMO-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
                // A sold/reserved/edited sample remains untouched when this seeder is run again.
                if (DeviceIdentifier::where('serial_number', $serial)->exists()) continue;
                $category = Category::firstOrCreate(['name' => $item['category']], ['parent_category_id' => null]);
                $brand = Brand::firstOrCreate(['name' => $item['brand']]);
                $model = ProductModel::firstOrCreate(['model_name' => $item['model'], 'category_id' => $category->category_id, 'brand_id' => $brand->brand_id]);
                $device = DeviceUnit::create(['model_id' => $model->model_id, 'ownership_status' => 'COMPANY', 'physical_status' => 'IN_STOCK']);
                DeviceIdentifier::create(['device_unit_id' => $device->device_unit_id, 'serial_number' => $serial, 'imei' => null]);
                $cycle = LifecycleCycle::create(['device_unit_id' => $device->device_unit_id, 'cycle_number' => 1, 'current_stage' => 'IN_STOCK']);
                CustodyRecord::create(['device_unit_id' => $device->device_unit_id, 'holder_type' => 'WAREHOUSE', 'holder_id' => $warehouse->user_id, 'status' => 'IN_CUSTODY']);
                $passport = DevicePassport::create(['device_unit_id' => $device->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
                $image = '/images/editorial/'.$item['image'].'.jpg';
                $version = PassportVersion::create(['passport_id' => $passport->passport_id, 'lifecycle_cycle_id' => $cycle->cycle_id, 'version_number' => 1, 'status' => 'ACTIVE', 'snapshot_data' => [
                    'origin' => 'DEMO', 'is_demo' => true, 'device_passport_code' => 'PASS-DEMO-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                    'serial_number' => $serial, 'model_name' => $item['model'], 'grade_code' => $item['grade'], 'grade' => $item['grade'],
                    'specs' => $item['specs'], 'image_url' => $image, 'checklist' => $item['checklist'],
                ]]);
                Listing::create(['device_unit_id' => $device->device_unit_id, 'passport_version_id' => $version->version_id,
                    'title' => $item['title'].' · Mẫu test', 'price' => $item['price'], 'status' => 'ACTIVE', 'image_url' => $image,
                    'description' => "SẢN PHẨM MẪU ĐỂ KIỂM THỬ — không phải hàng bán thực tế. Giá, số serial và kết quả kiểm định là dữ liệu giả lập. Ảnh minh họa theo danh mục, không phải ảnh của thiết bị thật.\n\n".$item['description']."\n\nCấu hình mẫu: ".$item['specs']."\nMã mẫu: ".$serial.'. Mỗi niêm yết đại diện một thiết bị để thử giữ chỗ, mua hàng và quản lý tồn kho.']);
                $created++;
            }
        }, 3);
        $this->command?->info("Created {$created} demo products; existing samples and real data were preserved.");
    }

    private function check(string $name, string $note, string $status = 'PASS'): array
    {
        return ['component_name' => $name, 'note' => $note.' (Kết quả giả lập để test.)', 'status' => $status, 'pass_status' => $status !== 'FAILED', 'is_original' => $status !== 'REPLACED'];
    }

    private function products(): array
    {
        $phone = fn ($battery, $body, $biometric = true) => [
            $this->check('Màn hình & cảm ứng', 'Hiển thị và cảm ứng hoạt động trong kịch bản kiểm thử'),
            $this->check('Pin & sạc', $battery), $this->check('Camera trước & sau', 'Chụp ảnh và quay video hoạt động'),
            $this->check('Bảo mật sinh trắc học', $biometric ? 'Mở khóa sinh trắc học hoạt động' : 'Mất nhận diện khuôn mặt; khách cần đọc lưu ý trước khi mua', $biometric ? 'PASS' : 'FAILED'),
            $this->check('Ngoại hình & phụ kiện', $body),
        ];
        $tablet = fn ($body) => [$this->check('Màn hình & cảm ứng', 'Cảm ứng toàn màn hình hoạt động'), $this->check('Pin & cổng sạc', 'Sạc và sử dụng ổn định trong dữ liệu mẫu'), $this->check('Wi-Fi, loa & camera', 'Các tính năng hoạt động'), $this->check('Ngoại hình & phụ kiện', $body)];
        return [
            ['brand' => 'Apple', 'category' => 'Điện thoại', 'model' => 'iPhone 13', 'title' => 'iPhone 13 128GB Midnight', 'price' => 8900000, 'grade' => 'GRADE_A', 'image' => 'phone', 'specs' => '128GB · Midnight', 'description' => 'Ngoại hình trầy dăm nhẹ. Pin mẫu 90%, kèm cáp sạc.', 'checklist' => $phone('Dung lượng pin mẫu 90%', 'Trầy dăm nhẹ ở viền; kèm cáp sạc')],
            ['brand' => 'Apple', 'category' => 'Điện thoại', 'model' => 'iPhone 13', 'title' => 'iPhone 13 256GB Starlight', 'price' => 10900000, 'grade' => 'GRADE_A_PLUS', 'image' => 'phone', 'specs' => '256GB · Starlight', 'description' => 'Ngoại hình mẫu như mới, pin 97%, kèm hộp và cáp. Cùng dòng iPhone 13 để kiểm tra tổng hợp đánh giá theo model.', 'checklist' => $phone('Dung lượng pin mẫu 97%', 'Vỏ đẹp không trầy; kèm hộp và cáp')],
            ['brand' => 'Samsung', 'category' => 'Điện thoại', 'model' => 'Galaxy S23', 'title' => 'Samsung Galaxy S23 256GB Đen', 'price' => 9400000, 'grade' => 'GRADE_B', 'image' => 'phone', 'specs' => '256GB · Đen', 'description' => 'Máy mẫu có xước nhẹ và cấn nhỏ ở viền, pin mẫu 82%. Kèm cáp sạc.', 'checklist' => $phone('Dung lượng pin mẫu 82%', 'Có vết xước và cấn nhẹ; kèm cáp sạc')],
            ['brand' => 'Apple', 'category' => 'Điện thoại', 'model' => 'iPhone 12', 'title' => 'iPhone 12 128GB Xanh — lỗi Face ID', 'price' => 5200000, 'grade' => 'GRADE_C', 'image' => 'phone', 'specs' => '128GB · Xanh · Face ID không hoạt động', 'description' => 'Tình huống mẫu có lỗi được công bố rõ: mất Face ID, ngoại hình xước nhiều, pin mẫu 80%. Dùng kiểm tra việc đọc hộ chiếu thiết bị và hỗ trợ sau mua.', 'checklist' => $phone('Dung lượng pin mẫu 80%', 'Vỏ xước nhiều; kèm cáp sạc', false)],
            ['brand' => 'Apple', 'category' => 'Máy tính bảng', 'model' => 'iPad Air 4', 'title' => 'iPad Air 4 Wi-Fi 64GB Xám', 'price' => 7400000, 'grade' => 'GRADE_A', 'image' => 'tablet', 'specs' => 'Wi-Fi · 64GB · Xám', 'description' => 'Máy tính bảng mẫu trầy dăm nhẹ, không kèm bút. Kèm bộ sạc.', 'checklist' => $tablet('Trầy nhẹ ở lưng; kèm sạc, không kèm bút')],
            ['brand' => 'Samsung', 'category' => 'Máy tính bảng', 'model' => 'Galaxy Tab S7', 'title' => 'Samsung Galaxy Tab S7 128GB', 'price' => 6500000, 'grade' => 'GRADE_B', 'image' => 'tablet', 'specs' => 'Wi-Fi · 128GB · Đen', 'description' => 'Máy tính bảng mẫu có xước và cấn nhẹ. Kèm cáp sạc và bút trong kịch bản kiểm thử.', 'checklist' => $tablet('Cấn nhẹ ở viền; kèm bút và cáp sạc')],
            ['brand' => 'Apple', 'category' => 'Laptop', 'model' => 'MacBook Air M1', 'title' => 'MacBook Air M1 8GB / 256GB Bạc', 'price' => 14900000, 'grade' => 'GRADE_A', 'image' => 'laptop', 'specs' => 'RAM 8GB · SSD 256GB · Bạc', 'description' => 'Laptop mẫu có trầy nhẹ. Pin mẫu 91%, kèm sạc. Các hạng mục kiểm định dành riêng cho laptop.', 'checklist' => [$this->check('Màn hình', 'Hiển thị ổn định'), $this->check('Bàn phím & trackpad', 'Phím và thao tác trackpad hoạt động'), $this->check('Pin & bộ sạc', 'Dung lượng pin mẫu 91%, kèm sạc'), $this->check('SSD & kết nối', 'SSD mẫu 256GB, Wi-Fi và cổng kết nối hoạt động'), $this->check('Ngoại hình', 'Trầy dăm nhẹ ở nắp máy')]],
            ['brand' => 'Canon', 'category' => 'Máy ảnh', 'model' => 'EOS M50', 'title' => 'Canon EOS M50 kèm lens kit 15–45mm', 'price' => 12900000, 'grade' => 'GRADE_A', 'image' => 'camera', 'specs' => 'Thân máy · Lens kit 15–45mm · Đen', 'description' => 'Bộ máy ảnh mẫu có vết sử dụng nhẹ. Kèm pin, sạc và lens kit. Không có số lần chụp thực tế; toàn bộ kết quả là giả lập.', 'checklist' => [$this->check('Cảm biến & màn trập', 'Ghi hình hoạt động trong kịch bản thử'), $this->check('Ống kính', 'Lấy nét và zoom hoạt động'), $this->check('Màn hình & kính ngắm', 'Hiển thị ổn định'), $this->check('Pin & phụ kiện', 'Kèm pin, sạc và lens kit'), $this->check('Ngoại hình', 'Trầy nhẹ ở thân máy')]],
        ];
    }
}
