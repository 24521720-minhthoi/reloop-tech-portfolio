# Giao diện ReLoop: trắng, xanh mực và điểm nhấn cam

## Hướng thiết kế

Tham khảo [KEH](https://www.keh.com/), [Adorama](https://www.adorama.com/) và [Shopee Blog chính thức](https://shopee.vn/blog/) ngày 28/10/2026. Trang chủ Shopee không tải được qua công cụ đọc web trong lần kiểm tra này; phần quy trình tài khoản/đơn hàng còn dựa trên các tài liệu trợ giúp Shopee đã ghi trong `order-cancellations.md`.

ReLoop giữ bố cục bán lẻ rõ danh mục/tìm kiếm, thông tin giá và tình trạng từng sản phẩm, hành động mua/bán nổi bật. Việc chọn màu dưới đây là thiết kế riêng cho ReLoop theo yêu cầu bỏ các mảng xám, không sao chép nhận diện hay tuyên bố đây là mã màu chính xác của các hãng tham khảo.

| Vai trò | Màu |
| --- | --- |
| Nền chính | `#ffffff` trắng |
| Nền làm việc | `#ffffff` trắng |
| Nền nhấn/ghi chú | `#eef6fa` xanh nhạt |
| Tiêu đề, nội dung chính | `#10293a` xanh mực |
| Nội dung phụ | `#37596d` xanh đậm, không dùng chữ xám nhạt |
| Nút hành động, liên kết | `#c43c0b` cam đậm, chữ trắng |
| Dấu nhận diện | `#ef5b24` cam sáng |
| Đường viền | `#cddfea`, trường nhập `#507d96` |

Màu dùng chung tại `app/design-tokens.css`; các thang màu tiện ích slate/stone/gray/neutral/zinc trong Tailwind được đổi sang thang trắng/nâu để trang cũ cũng theo hệ thống mới. Biến màu thương hiệu là `--brand-primary`, tách khỏi biến HSL `--accent` của các utility cũ để không làm nút mất nền khi build.

## Chữ và ảnh

Font [Be Vietnam Pro](https://fonts.google.com/specimen/Be+Vietnam+Pro), bốn độ đậm 400/500/600/700, được tự lưu tại `public/fonts/be-vietnam-pro`. Bộ WOFF2 khoảng 185 KiB tổng tất cả weight/subset, trình duyệt chỉ tải subset sử dụng. Có giấy phép OFL đi kèm; frontend không gọi Google Fonts khi mở trang. `app/typography.css` khai báo font và `font-display: swap`.

Nội dung chính 15–16px, nhãn/thông tin phụ phần lớn 13–15px, tiêu đề rõ cấp độ. Bỏ `antialiased` cưỡng ép ở body và tăng chữ rất nhỏ ở các trang tài khoản, thu mua và vận hành. Màu nội dung, chú thích và nút chính được kiểm tra tương phản tối thiểu 4,5:1 trong Chrome.

Ảnh sản phẩm dùng khung có tỷ lệ ổn định và `object-fit: contain`, không kéo méo ảnh. Ảnh giới thiệu/danh mục dùng `cover` trong khung riêng; lỗi tải ảnh vẫn có thông báo thay thế. Ảnh minh họa sản phẩm mẫu vẫn là ảnh theo danh mục được ghi rõ trong mô tả, không được đổi thành ảnh xác minh của một thiết bị thật.

## Điều hướng và responsive

- Header tạo stacking context riêng: hàng tìm kiếm/tài khoản cao hơn hàng điều hướng, nên nút thu mua không che menu tài khoản.
- Mỗi lần mở chỉ có một menu header; thao tác chọn link, bấm ra ngoài hoặc Escape đóng menu. Escape trả focus về nút mở.
- Menu tài khoản nằm trong chiều rộng header trên điện thoại, có giới hạn chiều cao và cuộn nội dung; không văng khỏi mép màn hình.
- Logo tránh xuống dòng ở tablet; banner chuyển một cột ở màn hình hẹp, ảnh có chiều cao riêng.
- Bộ lọc, thẻ sản phẩm, trang sản phẩm, giỏ/checkout, tài khoản, hủy đơn, thu mua, chat/đánh giá/khiếu nại/ví và quản trị dùng cùng font/màu. Sidebar quản trị dùng xanh mực, nội dung dùng trắng và các bảng trắng.

## Kiểm tra

```powershell
npm run typecheck
npm run next:build
npm run build
npm run test:frontend
npm run test:admin
npm run test:community
npm run test:cancellation
npm run test:realtime
```

Các bài Chrome dùng cùng cổng debug phải chạy lần lượt; `test:cancellation`/`test:realtime` có cổng riêng và fixture local tự dọn. Frontend smoke kiểm tra 320/390/768/1024/1440px, font, tương phản màu, hit-test menu không bị thanh điều hướng che và thao tác đóng menu. Những kiểm tra sự kiện Escape/nhấp ngoài chạy qua DOM trong Chrome headless.

Ảnh xem lại trong `storage/logs`: `reloop-account-menu.png`, `reloop-desktop.png`, `reloop-mobile.png`, `reloop-catalog.png`, `reloop-product.png`, `reloop-admin-fixture.png`, `reloop-dispute-mobile.png`, `reloop-cancel-customer.png` và các ảnh realtime. Không commit tài khoản/tệp JSON fixture chứa thông tin đăng nhập.

Các tính năng chọn hạng/so sánh, tư vấn người thật, bài viết, nguồn định giá và trò chơi thưởng: [discovery-advice-and-learning.md](discovery-advice-and-learning.md).
