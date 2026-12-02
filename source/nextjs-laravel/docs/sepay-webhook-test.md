# SePay Webhooks — Live và Test

Ngày cấu hình: 29/10/2026. Đây là **SePay Webhooks** (nhận thông báo ngân hàng), không phải SePay Payment Gateway. Luồng này không có quyền tự chuyển/rút tiền hoặc tự hoàn tiền ngân hàng.

## Luồng Live đã triển khai

1. Khách nhập đủ thông tin và chọn **Chuyển khoản ngân hàng / VietQR**.
2. ReLoop tạo giao dịch BANKING, VietQR chuẩn NAPAS với tài khoản nhận, tổng tiền và nội dung `RL` + 20 ký tự hex riêng của giao dịch. QR được tạo nội bộ; không gửi dữ liệu khách đến dịch vụ tạo ảnh QR.
3. Khách kiểm tra tên người nhận trong ứng dụng ngân hàng rồi tự xác nhận chuyển khoản. Đây là tiền thật kể cả website đang chạy local.
4. SePay gửi JSON qua webhook có header `Authorization: Apikey ...`. Backend kiểm tra key, ngân hàng, tài khoản, tiền vào, mã RL duy nhất và số tiền bằng tổng đơn.
5. Đơn hợp lệ chuyển PAID đúng một lần, máy chuyển SOLD, gửi biên nhận qua dịch vụ mail đang cấu hình. Trang đơn tự kiểm tra mỗi 5 giây khi đang hiển thị.
6. Thiếu/thừa tiền, sai ngân hàng/tài khoản, không tìm được đơn, mã ngân hàng đã dùng hoặc chuyển thêm tiền được lưu để admin kiểm tra. Tiền đến sau khi hủy/hết hạn vào REFUND_PENDING, không khôi phục đơn hoặc lấy lại máy đã giải phóng.

Bật Live sẽ tắt phương thức và API mô phỏng SANDBOX, kể cả với đơn thử nghiệm cũ. COD vẫn là phương thức riêng.

## Cấu hình riêng trong .env

```dotenv
SEPAY_WEBHOOK_ENABLED=true
SEPAY_WEBHOOK_MODE=live
SEPAY_LIVE_CHECKOUT_ENABLED=false
SEPAY_WEBHOOK_API_KEY=<key-trung-khop-tren-SePay>
PAYMENT_SANDBOX=false
PAYMENT_BANK_BIN=<BIN-6-so>
PAYMENT_BANK_NAME=<ten-gateway-SePay-vi-du-TPBank>
PAYMENT_BANK_ACCOUNT=<tai-khoan-nhan>
PAYMENT_BANK_ACCOUNT_NAME="<ten-chu-tai-khoan>"
```

Giữ key và thông tin tài khoản thực trong `.env`, không đưa vào `.env.example` hoặc Git. Chạy `docker compose exec -T app php artisan config:clear` sau khi sửa. Chỉ khai báo tài khoản nhận đã được chủ tài khoản cho phép quản lý. Tên chủ tài khoản là dữ liệu do người quản trị cung cấp; phải kiểm tra lại tên ngân hàng xác nhận trên app trước khi chuyển.

## Cấu hình trên SePay

Dùng **Live**, tài khoản ngân hàng đã liên kết thực tế. Webhook: **Tiền vào**, **JSON**, bật gửi lại khi lỗi, **API Key** trùng cấu hình backend. Tạm tắt bộ lọc mã thanh toán trong SePay để tránh bỏ sót giao dịch; ReLoop tự phân tích mã RL từ `code` và `content`. Không tạo thêm webhook Test trỏ cùng endpoint/key Live.

Đường nhận: `POST /api/payments/sepay/webhook`. GET cùng đường chỉ kiểm tra dịch vụ, không xác nhận thanh toán. HTTP 200/201 với `success:true` chỉ xác nhận đã tiếp nhận thông báo; phải đọc `status` hoặc xem admin để biết đã áp dụng vào đơn chưa.

URL ngrok đã cấu hình trước đó:

```text
https://YOUR-TUNNEL.example/api/payments/sepay/webhook
```

Người dùng đã cho phép dùng ngrok để nhận dữ liệu giao dịch ngày **29/10/2026**. Tunnel đã được mở lại, URL HTTPS trên trả health `mode=live`, POST không có key trả 401 và đường `/admin` trả 404. API key đúng được kiểm tra trong mạng Docker local (payload rỗng trả 422), không gửi key qua phép thử public. Chưa dùng giao dịch ngân hàng thật để xác minh đầu cuối.

`SEPAY_LIVE_CHECKOUT_ENABLED=true` đã mở lại phương thức BANKING sau khi kiểm tra kết nối. Nếu phải tạm ngưng tunnel, đặt cờ này false và clear config để chặn tạo QR mới; vẫn tiếp nhận đối soát các đơn cũ khi webhook hoạt động trở lại. Không coi URL trên là luôn online: máy tính, Docker, bridge và ngrok cần đang chạy. Tên miền có thể đổi khi khởi động; phải đối chiếu với URL webhook đã lưu. Khi triển khai lâu dài dùng HTTPS cố định trên server của cửa hàng.

Khi cần khởi động lại, chạy ở hai terminal trong thư mục dự án:

```powershell
node scripts/sepay-webhook-bridge.mjs
ngrok http http://127.0.0.1:8787
```

Bridge chỉ mở đúng endpoint, giới hạn JSON 64 KB, timeout 20 giây, không chuyển tiếp debug trace Laravel. Không mở admin/MySQL qua tunnel. Docker và máy tính phải đang chạy để nhận thông báo; ngrok ngắt thì SePay sẽ gửi lại theo chính sách của hãng.

## Quản trị và đối soát

Trang `/admin/payments`: xem Live/Test riêng, tìm theo mã SePay/mã ngân hàng/mã RL/mã đơn, lọc trạng thái/các khoản cần kiểm tra, mở đơn và lưu người kiểm tra + thời gian + ghi chú. Chỉ ADMIN truy cập. Không trả key, raw payload, số dư hoặc số tài khoản đầy đủ trong inbox.

- `APPLIED`: đã áp dụng thanh toán.
- `PENDING_CONFIGURATION`: thiếu cấu hình; có thể gửi lại cùng sự kiện sau khi điền đủ.
- `UNMATCHED` / `AMBIGUOUS_REFERENCE`: chưa xác định được một giao dịch duy nhất.
- `ACCOUNT_MISMATCH` / `BANK_MISMATCH` / `AMOUNT_MISMATCH`: không xác nhận đơn.
- `IGNORED_OUTGOING`: chỉ ghi nhận đã bỏ qua, không phát lệnh chi tiền.
- `EXTRA_PAYMENT_REVIEW`: đã thanh toán nhưng khách chuyển thêm.
- `DUPLICATE_REFERENCE_REVIEW`: mã ngân hàng đã dùng cho khoản khác.
- `REVIEW`: tiền đến khi đơn hủy/hết hạn hoặc không còn được giữ thiết bị; cần đối soát hoàn tiền.

Lưu ghi chú đã kiểm tra không tự xác nhận đơn, cộng ví hoặc hoàn tiền. Hoàn tiền thật thực hiện trên ngân hàng, sau đó ghi mã hoàn ở quy trình hoàn tiền hiện có. Không diễn giải `REFUND_PENDING` là tiền đã được trả.

Chống trùng theo `(mode, sepay_id)` và fingerprint; ID cùng nội dung được ACK, ID thay nội dung trả 409. Khóa theo mã ngân hàng và theo thứ tự khóa đơn/giao dịch ngăn xác nhận hai lần khi thông báo đến đồng thời.

## Kiểm tra

`Gửi thử` trên SePay chỉ kiểm tra kết nối, không chuyển tiền và không chứng minh ngân hàng đã đồng bộ. Xem **Lịch sử gửi** và `/admin/payments`. Kiểm thử giao dịch thật đầu cuối cần người dùng tự chuyển khoản vào một đơn còn hạn với đúng số tiền/mã; agent không tự xác nhận OTP hay phát lệnh chuyển tiền.

Email hiện dùng Mailpit local, không tự gửi ra Gmail thật. Để gửi thật cần cấu hình SMTP riêng; không ảnh hưởng việc webhook đối soát thanh toán.

Kiểm thử tự động sử dụng SQLite tách biệt và thông báo giả có key kiểm thử, không gọi ngân hàng:

```powershell
docker compose exec -T app php artisan test --filter="SepayWebhookTest|CheckoutWorkflowTest|OrderCancellationTest|B2COrderAndPaymentEdgeCasesTest"
npm run typecheck
npm run next:build
node tests/browser/sepay-live-smoke.mjs
```

Browser smoke chỉ tạo QR và mở admin với dữ liệu gắn nhãn tách biệt; không gửi thông báo giả để đánh dấu một giao dịch Live đã thu tiền, không chuyển tiền ngân hàng. Dọn đúng dữ liệu kiểm thử sau khi chạy.

## Test mode riêng

Đặt `SEPAY_WEBHOOK_MODE=test`, `PAYMENT_SANDBOX=true`, khai báo `SEPAY_TEST_ACCOUNT_NUMBER`. Chỉ bật local/testing; chỉ đối chiếu provider SANDBOX, không thanh toán đơn BANKING. Dùng tài khoản/webhook trong SePay Test mode riêng. Mọi mô phỏng bên SePay Test mode không thay đổi số dư thật.

Nguồn: [SePay Webhooks](https://developer.sepay.vn/vi/sepay-webhooks/tich-hop-webhook), [xác thực API Key](https://developer.sepay.vn/vi/sepay-webhooks/xac-thuc), [Test mode](https://developer.sepay.vn/vi/sepay-webhooks/test-mode/bat-dau-nhanh), [BIN ngân hàng VietQR](https://www.vietqr.io/api-bank/demo).
