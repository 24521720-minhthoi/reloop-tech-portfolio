# Bộ nhận xét cho bản trình bày local

Theo yêu cầu trình bày đồ án, trang chủ local có 8 nhận xét hư cấu viết theo giọng người dùng, gồm 6 lượt 5 sao và 2 lượt 4 sao. Điểm của riêng bộ nội dung này là 4.75, giao diện làm tròn thành 4,8/5. Đây không phải phản hồi được thu thập từ khách hàng thật.

## Hiển thị

- Thẻ có avatar chữ cái, tên nhân vật, ngày, số sao, tiêu đề, nội dung và sản phẩm liên quan.
- Có nhận xét tích cực và góp ý về ảnh cận, phụ kiện hoặc thông tin pin, không chỉ các câu khen chung.
- Desktop hiển thị bốn thẻ một lượt, có nút trước/sau và cuộn; điện thoại cuộn ngang có điểm dừng.
- Không hiển thị chữ Demo. Không gắn huy hiệu Đã mua hàng hoặc Đã xác minh cho nhận xét hư cấu.

## Tách dữ liệu

Nội dung nằm tại `config/review_showcase.php`. API `/api/reviews/showcase` trả `origin=PROJECT_FIXTURE` và `verified_purchase=false`. Chỉ hoạt động khi `APP_ENV=local` và cấu hình `review_showcase.enabled` bật. Có thể tắt bằng `RELOOP_REVIEW_SHOWCASE_ENABLED=false`; ngoài local API luôn trả rỗng ngay cả khi cờ bật.

Không tạo user, đơn hàng, giao dịch thanh toán, vận đơn hoặc bản ghi `product_reviews`. `/api/reviews/highlights`, thống kê đánh giá sản phẩm và kiểm duyệt tiếp tục lấy dữ liệu thật từ database. Nếu có nhận xét người mua được duyệt, trang chủ ưu tiên bộ dữ liệu thật đó; không gộp điểm hoặc số lượng với bộ nội dung local.

Ở môi trường không có nội dung local và chưa có đánh giá thật, trang chủ hiển thị lời mời viết đánh giá sau khi nhận hàng. Tên, ngày và nội dung trong file cấu hình đều thuộc bộ dữ liệu trình bày, không xác nhận mua hàng ngoài đời.

## Kiểm tra

- `ReviewShowcaseTest`: đúng 8 nội dung, 4–5 sao, không có đơn/giao dịch/đánh giá được tạo, không gắn xác nhận mua, không thay đổi highlights thật, tắt được và bị khóa ngoài local.
- `CommunitySupportTest`: giữ các yêu cầu đơn đã nhận, quyền riêng tư, kiểm duyệt và thống kê thật.
- `npm run test:catalog-import`: kiểm tra hiển thị thẻ, điểm, nút cuộn, không có nhãn mua hàng xác minh trên dữ liệu hư cấu và không tràn bố cục điện thoại.
