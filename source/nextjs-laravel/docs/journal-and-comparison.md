# ReLoop Journal và so sánh thiết bị

Tham khảo cấu trúc [KEH Expert Advice](https://www.keh.com/expert-advice/) ngày 28/10/2026: thanh chuyên mục, cây danh mục mở rộng, thẻ chủ đề, sắp xếp, tác giả/thời gian đọc và tải thêm bài. ReLoop dùng nội dung tiếng Việt tự biên tập cho điện thoại, laptop, máy tính bảng và mua bán thiết bị cũ; không sao chép bài viết hoặc ảnh thương hiệu KEH.

## Sử dụng

- `/advice`: bốn nhóm chuyên mục, tìm tiêu đề/tóm tắt/thẻ, lọc danh mục con + một thẻ, sắp xếp mới cập nhật / đọc nhiều / A–Z, tải thêm từng sáu bài. Trạng thái lọc được ghi vào URL để chia sẻ. Trên điện thoại, mở **Danh mục & bộ lọc bài viết** để lọc.
- Biểu mẫu email trên thanh chuyên mục đưa email xuống phần đăng ký đầy đủ để chọn chủ đề và đồng ý nhận thư. Chưa gửi đăng ký ở bước nhập email đầu tiên.
- `/advice/[slug]`: ảnh bìa theo bài, tác giả biên tập, ngày cập nhật, thời gian đọc ước tính, thẻ, nguồn tham khảo, bài liên quan và đăng ký email.
- `/admin/articles`: soạn/xuất bản, nhóm chuyên mục, danh mục con, thẻ, ảnh trong thư viện đã kiểm tra nguồn, mô tả ảnh và nhãn bài nên đọc. Liên kết **Quản lý đăng ký email** mở `/admin/newsletter`.
- `/admin/newsletter`: chỉ ADMIN, tìm email, lọc chờ xác nhận / đã xác nhận / đã hủy, phân trang 25. Không có thao tác tự kích hoạt lại người đã hủy. Xuất bản bài không tự gửi chiến dịch email hàng loạt.

“Đọc nhiều” dùng lượt mở ghi nhận sau 5 giây khi trang đang hiển thị. Một mã trình duyệt ngẫu nhiên được băm HMAC trước khi lưu; tối đa một lượt/bài/ngày Việt Nam. Đây là lượt trình duyệt, không tuyên bố số người đọc độc lập. Không tạo lượt mẫu để làm đẹp thống kê.

## Email có xác nhận

1. `POST /api/newsletter/subscribe`: email, danh sách chủ đề hợp lệ và đồng ý nhận thư. Chuẩn hóa email, giới hạn gửi lại một lần/phút và giới hạn số yêu cầu theo IP.
2. Gửi thư xác nhận, token ngẫu nhiên 256 bit, DB chỉ lưu SHA-256, hết hạn sau 24 giờ. Trạng thái ban đầu PENDING. Nếu SMTP lỗi, trả 503, không tự kích hoạt và có thể thử lại.
3. Liên kết mở `/newsletter/confirm?token=...`; người dùng **bấm xác nhận**, frontend mới POST. Email scanner mở GET không kích hoạt đăng ký. Gửi thư chào mừng kèm đường dẫn hủy khi đã ACTIVE. Thay đổi chủ đề của email ACTIVE cũng cần xác nhận.
4. `/newsletter/unsubscribe?token=...` yêu cầu bấm xác nhận rồi POST. Hủy có tính lặp an toàn, thu hồi token xác nhận cũ, không cho kích hoạt lại bằng thư cũ. Đăng ký lại cần thư mới.

Môi trường local gửi SMTP đến Mailpit, xem tại `http://127.0.0.1:8025`; không gửi tới Gmail thật. Khi triển khai, cấu hình SMTP của cửa hàng và `FRONTEND_URL` đúng miền. Không đưa mật khẩu vào frontend. Không cần thông tin ngân hàng khách hàng cho việc nhận bản tin.

## So sánh dùng để làm gì?

Ví dụ khách đang cân nhắc hai iPhone cùng ngân sách: máy dung lượng lớn hơn có thể khác pin, phụ kiện hoặc ghi chú kiểm định. `/compare` đặt **những chiếc máy cụ thể** cạnh nhau để khách đánh giá các đánh đổi đó.

- Thêm 2–3 máy bằng danh sách sản phẩm đang bán ngay trên trang; tìm theo tên/model. Thêm máy thứ hai sẽ đóng bộ chọn để đưa bảng so sánh lên dễ thấy hơn.
- So giá, model, ngoại hình, bộ nhớ, RAM, màu, phụ kiện và từng hạng mục kiểm định. Dấu cam chỉ hàng có giá trị khác nhau; có nút chỉ hiện khác biệt.
- Không suy đoán chất lượng từ thông tin thiếu, không tự chọn máy thắng hoặc đưa điểm hiệu năng chưa có nguồn. Máy không tải được có thể bỏ riêng. “Chưa công bố” không có nghĩa là đạt.
- Có nút bỏ từng máy, xóa danh sách và mở hồ sơ để chọn mua. Danh sách tối đa ba ID lưu trong trình duyệt, không tự thêm vào giỏ.

Ảnh mới lưu local và ghi tác giả, trang gốc, giấy phép ở [CREDITS.md](../public/images/journal/CREDITS.md). Đây là ảnh minh họa bài viết, không phải bằng chứng tình trạng của sản phẩm đang bán.

## Cài đặt và kiểm tra

```powershell
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan db:seed --class=JournalEditorialSeeder --force
npm run typecheck
npm run next:build
docker compose exec -T app php artisan test --compact
npm run test:journal
```

Seeder bổ sung tám bài và metadata thiếu, không ghi đè bài/ảnh đã biên tập. Không chạy `migrate:fresh` trên dữ liệu hiện có. Browser test tạo tài khoản, thiết bị, email và bài kiểm thử có định danh riêng rồi dọn đúng dữ liệu đó. `test:journal` và `test:discovery` dùng chung helper fixture nên chạy lần lượt.
