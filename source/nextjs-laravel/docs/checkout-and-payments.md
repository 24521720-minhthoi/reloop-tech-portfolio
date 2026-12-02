# Đặt hàng, thanh toán, tìm kiếm và email

## Quy trình tham khảo và áp dụng

Tham khảo hướng dẫn chính thức của [Shopee về đặt hàng](https://help.shopee.vn/portal/4/article/79180), đọc ngày 28/10/2026: kiểm tra địa chỉ, chọn vận chuyển/thanh toán, đặt hàng rồi hoàn tất bước thanh toán. ReLoop áp dụng các bước đó cho hàng công nghệ đã qua sử dụng, mỗi listing tương ứng một máy. Các mức phí và nhà cung cấp của ReLoop là cấu hình riêng, không phải sao chép dịch vụ thanh toán/vận chuyển Shopee.

1. Chọn máy trong giỏ → checkout các máy đã chọn.
2. Nhập họ tên, điện thoại Việt Nam, email nhận thông báo, tỉnh/thành phố, phường/xã, số nhà/tên đường và ghi chú tùy chọn. Tên/email tài khoản được điền sẵn nhưng có thể sửa người nhận.
3. Chọn giao tiêu chuẩn (30.000₫) hoặc ưu tiên (60.000₫); thời gian chỉ là dự kiến sau khi bàn giao, không phải đặt dịch vụ hãng vận chuyển tự động. Phí khai báo tại `config/checkout.php`.
4. Chọn COD, QR thử nghiệm hoặc chuyển khoản/VietQR nếu cửa hàng đã cấu hình ngân hàng.
5. Kiểm tra lại thông tin → xác nhận đặt hàng → `/orders/{id}`. Danh sách `/orders` có liên kết xem chi tiết/tiếp tục thanh toán.

API bắt buộc thông tin nhận hàng/email, không cho tạo đơn thiếu thông tin. Tổng đơn và phí được tính lại ở server. `checkout_key` + hash thông tin + khóa người mua chống tạo trùng khi nhấp hai lần, retry hoặc timeout. Chỉ sản phẩm đã chọn bị xóa khỏi giỏ. Địa chỉ, email, phí, phương thức và ghi chú lưu thành snapshot trên đơn, hiển thị cả ở admin và điền sẵn vào form giao hàng.

## Thanh toán

- **COD:** trạng thái `CONFIRMED`, không phải đã trả tiền. Máy tiếp tục được giữ, không hết hạn sau 10 phút. Khách có thể hủy trước giao; sau giao cần duyệt dừng vận chuyển/nhận lại máy. Admin chỉ hoàn tất giao COD sau khi xác nhận thu đủ tiền kèm mã đối soát; lưu nhật ký và giao dịch COD, chuyển thanh toán thành `PAID`, gửi email biên nhận. Không sinh hoàn tiền cho COD hủy chưa thu tiền.
- **Sandbox:** chỉ bật khi `APP_ENV=local/testing` và `PAYMENT_SANDBOX=true`; nút mô phỏng dùng API có đăng nhập/quyền sở hữu đơn. QR chứa liên kết mở đơn thử nghiệm, không phải QR trả tiền thật. Không bật được trên production kể cả biến sandbox đặt true.
- **Ngân hàng/VietQR:** cần tài khoản nhận tiền của cửa hàng. Không dùng tài khoản ngân hàng hoặc mật khẩu của khách. Cấu hình `PAYMENT_BANK_BIN` (6 số), `PAYMENT_BANK_ACCOUNT` (6–19 số), `PAYMENT_BANK_NAME`, `PAYMENT_BANK_ACCOUNT_NAME`. Chưa cấu hình thì không hiển thị phương thức này. Dữ liệu QR NAPAS QRIBFTTA + CRC16 tạo tại server, ảnh QR tạo bằng `qrcode` tại trình duyệt; không gửi địa chỉ/email khách tới dịch vụ tạo QR. Định dạng được đối chiếu với [ví dụ chính thức VietQR](https://www.vietqr.io/danh-sach-api/link-tao-ma-nhanh/api-tao-ma-qr).
- QR thể hiện đúng tổng tiền và nội dung giao dịch riêng. Tải lại trang dùng lại giao dịch pending và hạn giữ chỗ ban đầu, không gia hạn thêm. Trang cập nhật trạng thái mỗi 5 giây khi đang hiển thị và cho kiểm tra thủ công; hết giờ ẩn QR và khóa mô phỏng.
- Chuyển khoản thật có adapter SePay Live: bật `SEPAY_WEBHOOK_ENABLED`, `SEPAY_WEBHOOK_MODE=live`, cấu hình API key webhook và ngân hàng. SePay gửi đến `/api/payments/sepay/webhook`; đúng ngân hàng, tài khoản, mã RL và số tiền thì xác nhận tự động. Xem [cấu hình và giới hạn SePay](sepay-webhook-test.md). Admin tra cứu tại `/admin/payments`; vẫn có thể đối soát thủ công bằng mã ngân hàng khi cần. Ảnh chuyển tiền hoặc thao tác từ khách không tự đánh dấu đã trả tiền.
- Callback ở production và callback ngân hàng ở local yêu cầu `X-ReLoop-Signature = HMAC-SHA256(raw JSON, PAYMENT_WEBHOOK_SECRET)`, đồng thời số tiền khớp giao dịch. Cần adapter xác minh chữ ký theo nhà cung cấp thực tế nếu tích hợp MoMo/VNPay; không có tích hợp thật nào được giả lập là đã hoạt động.
- Đơn hết hạn được ghi `EXPIRED`, giải phóng đúng giữ chỗ thuộc đơn. Tiền ngân hàng đến muộn được đối soát thành `REFUND_PENDING`, không khôi phục đơn hoặc chiếm máy của khách khác. Các trường hợp cần hoàn tiền vẫn cần admin đối soát hoàn, chưa tự chuyển tiền ngân hàng.

## Email

Email xác nhận gửi sau khi đơn được commit; email biên nhận gửi khi ghi nhận thanh toán hoặc thu đủ COD. Có sản phẩm, phí, tổng tiền, địa chỉ, hạn thanh toán và liên kết riêng tới đơn (cần đăng nhập). Nội dung khách nhập được escape trong Blade. Theo [Laravel Mail](https://laravel.com/docs/12.x/mail).

Môi trường local đã có [Mailpit](https://mailpit.axllent.org/docs/install/docker/) trong Docker, SMTP nội bộ `mailpit:1025`, hộp thư tại **http://127.0.0.1:8025**. Thư gửi tới địa chỉ khách nhập được Mailpit nhận để kiểm thử, không chuyển tới Gmail/Outlook thật. Giao diện đơn local ghi rõ điều này. Không bật SMTP relay ra ngoài.

Gửi ra hộp thư thật cần SMTP hoặc dịch vụ email của cửa hàng: đổi `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` và bỏ `MAIL_PREVIEW_URL`; dùng domain/người gửi đã xác minh. Không đưa mật khẩu vào Git hoặc chat. `FRONTEND_URL` phải là URL website để liên kết trong email dùng được. Gửi thư đồng bộ có timeout 8 giây; hỏng SMTP không rollback đơn đã đặt. Trạng thái `FAILED` hiển thị nút thử lại, có throttle. `SENT` nghĩa là dịch vụ gửi đã nhận, không phải cam kết người dùng đã đọc/nhận vào Inbox. Driver log/array ghi `PREVIEW`. Đã lưu thời điểm gửi để tránh gửi lặp khi retry thành công.

## Tìm kiếm và đơn cũ

Thanh tìm kiếm đưa thẳng tới `/search?q=...`, không bị banner trang chủ che kết quả. Enter và nút kính lúp đều hoạt động; có số kết quả/loading/trạng thái trống. Tìm tên máy/model/thương hiệu/danh mục, không phân biệt hoa thường và dấu tiếng Việt.

Đơn cũ thiếu snapshot địa chỉ/email được giữ nguyên lịch sử, không tự bịa thông tin nhận hàng. Đơn cũ chưa trả tiền cần hủy/đặt lại nếu còn hạn, hoặc đặt lại sau khi hết hạn. Không sửa đơn đã trả tiền để tự đoán địa chỉ.

## Kiểm thử

`npm run typecheck`, `npm run next:build`, `npm run test:frontend`, `npm run test:checkout`, `npm run test:admin`, `npm run test:cancellation`; `docker compose exec -T app php artisan test` sử dụng SQLite test riêng theo `phpunit.xml`.

`test:checkout` dùng Chrome cổng 19336 và dữ liệu MySQL gắn tag riêng: tìm kiếm có/không kết quả, bắt buộc địa chỉ, xem lại, phí server, bấm hai lần, QR tiếp tục sau reload, thanh toán thử, SMTP Mailpit nhận đúng email xác nhận/biên nhận, COD tới admin giao/thu tiền, không tràn ở 320/390px. Fixture và email chỉ thuộc test được dọn sau bài chạy. Ảnh tại `storage/logs/reloop-checkout-desktop.png` và `reloop-checkout-qr-mobile.png`. Bài kiểm thử không chuyển tiền thật hay gửi thư ra Internet.
