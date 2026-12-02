# Sản phẩm mẫu local

Chạy `docker compose exec -T app php artisan db:seed --class=DemoProductSeeder` khi database và migrations đã sẵn sàng. Seeder chỉ cho phép môi trường `local`/`testing`, cần có một admin đang hoạt động để ghi nhận kho. Không chạy lại `InitMasterDataSeeder` trên dữ liệu đang dùng chỉ để thêm hàng mẫu vì seeder đó có cập nhật tài khoản demo.

| Serial | Sản phẩm | Giá mẫu | Tình trạng |
| --- | --- | ---: | --- |
| RLT-DEMO-001 | iPhone 13 128GB Midnight | 8.900.000đ | GRADE_A, pin mẫu 90% |
| RLT-DEMO-002 | iPhone 13 256GB Starlight | 10.900.000đ | GRADE_A_PLUS, pin mẫu 97% |
| RLT-DEMO-003 | Samsung Galaxy S23 256GB | 9.400.000đ | GRADE_B, pin mẫu 82%, cấn nhẹ |
| RLT-DEMO-004 | iPhone 12 128GB | 5.200.000đ | GRADE_C, mất Face ID được công bố |
| RLT-DEMO-005 | iPad Air 4 Wi-Fi 64GB | 7.400.000đ | GRADE_A, trầy dăm |
| RLT-DEMO-006 | Samsung Galaxy Tab S7 128GB | 6.500.000đ | GRADE_B, cấn nhẹ |
| RLT-DEMO-007 | MacBook Air M1 8GB/256GB | 14.900.000đ | GRADE_A, checklist laptop |
| RLT-DEMO-008 | Canon EOS M50 + lens kit | 12.900.000đ | GRADE_A, checklist máy ảnh |

Mỗi mục là một thiết bị có tồn kho riêng, mã serial, vòng đời, bản ghi lưu kho, hộ chiếu ACTIVE và niêm yết ACTIVE. Không có đơn hàng, thanh toán, đánh giá hay báo cáo kiểm định của khách thật được tạo thêm. Giá, cấu hình và kết quả kiểm định chỉ phục vụ kịch bản thử; không phải dữ liệu xác minh của thiết bị thật. Ảnh dùng lại ảnh minh họa theo danh mục trong `public/images/editorial`, không phải ảnh đúng từng model.

Mở **http://127.0.0.1:3000**, tìm `Mẫu test`. Dùng tài khoản khách để thử tìm kiếm, lọc thương hiệu/danh mục/giá, xem sản phẩm, hộ chiếu, thêm giỏ và đặt hàng. Hai iPhone 13 cùng model giúp kiểm tra việc tổng hợp đánh giá theo dòng máy sau khi hoàn thành mua/giao hàng. iPhone 12 có hạng mục FAILED để kiểm tra thông tin lỗi được hiển thị trước mua.

Đánh giá yêu cầu đơn đã giao, còn trả hàng/khiếu nại B2C yêu cầu đơn đủ điều kiện như luồng hiện có; thêm sản phẩm không bỏ qua các điều kiện này. Kiểm thử chat và điều chỉnh báo giá C2B bắt đầu từ việc gửi yêu cầu tại `/trade-in`, không phải từ sản phẩm đang bán.

Admin xem/sửa niêm yết ở `/admin/products` hoặc tìm serial trong `/admin/inventory`. Chạy lại seeder chỉ bỏ qua serial đã tồn tại, kể cả hàng đã bán, đang giữ chỗ hay đã chỉnh sửa; không tự bổ sung lại tồn kho đã tiêu thụ, không reset database hoặc tài khoản.
