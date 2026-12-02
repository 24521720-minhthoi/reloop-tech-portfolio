# Nhập CSV catalog vào ReLoop

## Sử dụng trong Admin

Mở `http://localhost:3000/admin/imports` bằng tài khoản quản trị. Menu **Nhập sản phẩm CSV** nằm trong khu cửa hàng.

1. Chọn CSV UTF-8 theo template 28 cột, tối đa 8 MB và 2.000 bản ghi. Bấm **Xem trước CSV**. Trang không lấy thông tin từ một URL do người dùng nhập và không gọi website nguồn.
2. Xem tổng số dòng đủ điều kiện, cần kiểm tra và có lỗi. Lọc theo trạng thái hoặc tìm tên/số dòng. Bấm tên sản phẩm để xem cảnh báo, mô tả sau làm sạch, dữ liệu chuẩn hóa và dữ liệu gốc.
3. Đánh dấu xác nhận kết quả rồi bấm **Nhập catalog**. Dòng hợp lệ được tiếp nhận; dòng cần kiểm tra được giữ riêng, không tạo model để xuất bản; dòng lỗi bị bỏ qua. Bản gốc và toàn bộ dòng staging vẫn được giữ.
4. Ở local/testing, chọn từng dòng hoặc đánh dấu tất cả đủ điều kiện rồi bấm **Tạo máy demo**. Chỉ tạo từ nguồn `IN_STOCK`, không có cảnh báo cần duyệt, đã liên kết model và chưa có mẫu.
5. Mở tab **Catalog nguồn** để tìm toàn bộ dữ liệu tham khảo hoặc bấm liên kết máy demo để thử cửa hàng.

Người mua và kỹ thuật viên không có quyền gọi các API import hoặc đọc bản CSV gốc. Chức năng tạo demo bị khóa ngoài local/testing.

## Lô v2 đã tiếp nhận

- File: `v2/products-reloop-500-v2.csv`, SHA-256 `fb245f73d24a2df3afa8c8ca75275f5adf652917fa5f452324ac53eb7c072e05`.
- 500 dòng staging và 500 bản ghi nguồn; không có dòng lỗi bắt buộc.
- 498 dòng đủ điều kiện, 2 dòng chờ kiểm tra: Huawei có thông số màn hình không nhất quán và ASUS có tên dòng máy/SSD chưa rõ.
- Đã tạo 282 máy demo. 216 dòng nguồn hết hàng được giữ ở catalog và không tạo mẫu; 2 dòng chờ kiểm tra cũng không tạo mẫu.
- Cả 9 giá trị bộ nhớ Nokia 0.125 GB được giữ chính xác.
- 484 bản ghi có 2 ảnh, 16 bản ghi có 1 ảnh trong CSV v2. API trả `gallery_urls` từ snapshot đã nhập; trang chi tiết có thumbnail, chuyển ảnh và xem phóng to hỗ trợ bàn phím. Trang danh sách vẫn dùng ảnh chính. Không cần import lại để hiện ảnh phụ.
- Mô tả gốc được giữ nguyên; bản dùng hiển thị đã lọc các đoạn gợi ý biến thể khác, nhãn “cũ đẹp” không khớp ngoại hình, lời quảng cáo và phần giới thiệu bảng giá rời rạc.
- Các máy demo cũ, đơn hàng, voucher và dữ liệu thật có sẵn được giữ nguyên. Không gọi API thanh toán hoặc tạo vận đơn khi import/tạo demo.

Nguồn gốc catalog và chế độ tạo dữ liệu được giữ trong metadata quản trị. Giao diện mua sắm dùng tên sản phẩm chuẩn, không có hậu tố Demo; nhãn ngoại hình được quy về A+/A/B/C dùng chung với trang phân hạng và màn hình kỹ thuật viên. Trạng thái hộ chiếu vẫn `DRAFT` cho đến khi có kiểm định; không tạo IMEI, serial hoặc kết quả kiểm định đạt giả. Giá/ảnh có nguồn và thời điểm; hạng ngoại hình không tự trở thành cam kết pin, phụ kiện hay bảo hành. Xem [quy tắc hiển thị phân hạng](storefront-grading.md).

## Dữ liệu và cập nhật

- `catalog_imports`: hash file duy nhất, người thực hiện, trạng thái xem trước/đã nhập và thống kê.
- `catalog_import_rows`: mỗi dòng có bản gốc, bản chuẩn hóa, cảnh báo và khóa nguồn. CSV nguyên byte được giữ riêng ở disk local, thư mục `catalog-imports`, không đưa lên public.
- `catalog_source_offers`: catalog theo nguồn/biến thể, thời điểm báo giá, khả dụng, cấu hình JSON, liên kết model và mẫu demo.
- RAM/bộ nhớ ở catalog mới dùng `DECIMAL(12,4)` nullable. Importer không ép dữ liệu chưa biết/thập phân vào bảng `specifications` integer cũ; cấu hình mẫu đi vào snapshot JSON đúng giá trị.
- File trùng SHA-256 mở lại cùng lô. Khóa nguồn gồm site/product/variant; nếu không có native variant ID, dùng fingerprint RAM/bộ nhớ/màu/tình trạng trong cùng sản phẩm nguồn.
- Lô mới cập nhật báo giá catalog theo khóa nguồn; quan sát cũ hơn không ghi đè dữ liệu mới hơn. Khóa và dữ liệu thô luôn giữ truy vết.
- Nhập lại không tự sửa giá/nội dung của listing hoặc passport snapshot đã tạo. Máy demo đã bán/ẩn/giữ chỗ không bị tạo lại hoặc đưa lại về đang bán.

## Lệnh vận hành

```powershell
docker compose exec -T app php artisan migrate --path=database/migrations/2026_11_02_120000_create_catalog_imports.php --force

# Chỉ xem trước, chưa nhập catalog hoặc tạo mẫu
docker compose exec -T app php artisan catalog:import v2/products-reloop-500-v2.csv

# Nhập catalog sau bước xem trước
docker compose exec -T app php artisan catalog:import v2/products-reloop-500-v2.csv --commit

# Tạo mẫu đủ điều kiện trong local/testing; chạy lại không tạo trùng
docker compose exec -T app php artisan catalog:import v2/products-reloop-500-v2.csv --commit --demos
```

CLI mặc định ghi nhận admin `admin@reloop.vn`; có thể chọn người thực hiện bằng `--admin=email`. Tài khoản phải đang hoạt động và có quyền ADMIN. Lệnh không bật/tắt cấu hình SePay, GHN hoặc mail.

## Kiểm chứng

```powershell
docker compose exec -T app php artisan test --filter="CatalogImportTest|AdminWorkspaceTest|CheckoutWorkflowTest|AssistantCatalogGroundingTest|StorefrontIntegrationTest"
npm run typecheck
npm run next:build
npm run test:catalog-import
```

Các kiểm tra backend dùng SQLite kiểm thử. Có kiểm tra lô v2 thực, bản gốc không bị sửa, giữ thập phân/null, quyền truy cập, lỗi CSV, trùng khóa, xác nhận hash, nhập lại, quan sát cũ hơn, không sửa máy đã bán, lọc mô tả, tạo demo và checkout với snapshot cấu hình bất biến. Kiểm tra trình duyệt dùng upload lại cùng file đã nhập để tránh tạo dữ liệu phụ hoặc phát sinh thanh toán.
