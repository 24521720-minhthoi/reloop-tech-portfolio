# Chat, đánh giá và khiếu nại ReLoop

## Màn hình và cách dùng

| Vai trò | Địa chỉ | Thao tác |
| --- | --- | --- |
| Khách | `/orders/tracking/[code]`, `/trade-in/requests/[id]` | Mở chat với kỹ thuật viên được phân công; gửi tin, ảnh/video, xem lịch sử và tạo khiếu nại |
| Nhân viên | `/operations/trade-in` | Khi kho đã nhận máy, chọn **Bắt đầu kiểm định**, phân công kỹ thuật viên; trao đổi và tải tư liệu kiểm định |
| Khách | `/reviews` | Chọn thiết bị đã nhận, chấm 1–5 sao, viết đánh giá và đính kèm ảnh/video |
| Khách | Trang chi tiết sản phẩm | Xem đánh giá đã duyệt của cùng dòng máy, phân bố sao và phản hồi chính thức |
| Admin | `/admin/reviews` | Tìm/lọc, duyệt, ẩn, chặn, xóa mềm và phản hồi; xem thống kê từ dữ liệu thật |
| Khách | `/support/cases`, `/support/cases/new` | Tạo hồ sơ B2C/C2B từ đơn thuộc tài khoản, bổ sung bằng chứng và trao đổi |
| Admin | `/admin/disputes` | Lọc ưu tiên/trạng thái, đối chiếu tư liệu gốc, mời nhân viên và quyết định phương án xử lý |
| Kỹ thuật viên | `/operations/disputes` | Xem và trao đổi trong hồ sơ được phân công hoặc được mời |
| Khách | `/wallet` | Xem số dư bồi thường, lịch sử cộng tiền, voucher và đổi voucher của mình vào số dư |

Chat kiểm định mở khi có kỹ thuật viên phụ trách và máy đang kiểm định/chờ chốt giá hoặc đang xử lý trả lại. `PAID_OUT`, `COMPLETED`, `CANCELLED` hoặc `RETURNED` khóa gửi tin; lịch sử vẫn đọc được. Tên và trạng thái online dựa trên tài khoản, phân công và heartbeat thực tế.

Xem [quy trình điều chỉnh báo giá có lịch sử và xác nhận phiên bản](trade-in-quote-revisions.md). Chat hỗ trợ giải thích/trao đổi; quyết định bán được ghi nhận qua báo giá chính thức.

Nếu màn hình báo **Chờ phân công kỹ thuật viên**, khách chưa thể nhắn. Nhãn **Realtime: đã kết nối** chỉ xác nhận nhận được cập nhật. Nhân viên mở hồ sơ tại `/operations/trade-in`, xác nhận các bước giao nhận thực tế tới **ReLoop đã nhận máy**, chọn kỹ thuật viên và bấm **Bắt đầu kiểm định & mở chat**. Giao diện khách tự hiện ô nhập khi phân công hoàn tất, không cần tải lại trang.

## Khiếu nại khác với trả hàng

Hồ sơ khiếu nại có luồng `OPEN → IN_REVIEW → RESOLVED/REJECTED`. Khách, admin và kỹ thuật viên liên quan trao đổi trong cùng hồ sơ. Một thiết bị không có hai khiếu nại đang mở cùng lúc. Hồ sơ đã kết thúc chỉ đọc.

- **Giải thích:** lưu kết luận và đóng hồ sơ.
- **Bồi thường vào ví:** ghi sổ cộng tiền trong giao dịch có khóa, không cộng trùng khi gửi lại thao tác.
- **Voucher:** cấp mã riêng cho khách, hạn 90 ngày; đổi đúng một lần để cộng số dư.
- **Trả hàng/hoàn tiền B2C:** liên kết hồ sơ trả hàng đang có hoặc tạo mới bằng quy trình trả hàng hiện hữu; cấp mã theo dõi nội bộ cho yêu cầu thu hồi. Khiếu nại tiếp tục `IN_REVIEW`, chỉ đóng khi hồ sơ trả hàng được đối soát `REFUNDED`.
- **Bác bỏ:** phải có kết luận và bằng chứng đính kèm hoặc tư liệu kiểm định gốc được chọn chia sẻ với khách.

Số tiền bồi thường không vượt giá trị thiết bị trong đơn/báo giá. Tài liệu gốc hiển thị trong bàn xử lý admin; admin chủ động chọn bằng chứng chia sẻ vào kết luận. Tệp tin riêng tư đi qua API kiểm tra quyền, không xuất đường dẫn lưu trữ.

Ví hiện là sổ số dư bồi thường nội bộ; chưa hỗ trợ thanh toán giỏ hàng hoặc rút tiền về ngân hàng. Hoàn tiền ngân hàng và bàn giao cho hãng vận chuyển vẫn theo quy trình đối soát thủ công hiện hữu. Mã `RLT-RTN` là mã ReLoop, không phải đơn đã được hãng vận chuyển đặt lấy tự động.

## Đánh giá có xác minh

Chỉ chủ đơn đã giao thành công được đánh giá, mỗi dòng mua hàng một lần. Mọi đánh giá vào hàng chờ duyệt; đánh giá ít sao cũng có thể được duyệt. Chỉ `APPROVED` được hiển thị công khai và tính vào điểm của dòng máy. Nhãn đã mua hàng được xác định ở backend. Ẩn/chặn/xóa mềm yêu cầu ghi lý do; media chưa công khai chỉ chủ đánh giá và admin đọc được.

## Chạy realtime tại máy local

Frontend sử dụng Laravel Echo + Pusher JS; backend sử dụng [Laravel Reverb](https://laravel.com/docs/12.x/reverb) và private channel có xác thực Sanctum. Không cần tài khoản Pusher bên ngoài.

Máy hiện tại đã cấu hình và đang chạy. Với bản cài mới:

1. Cài Composer dependencies trên host, đồng bộ volume theo [hướng dẫn Docker](local-performance.md), cài npm dependencies.
2. Trong `.env`, tạo hai chuỗi ngẫu nhiên độc lập, ít nhất 32 ký tự, cho `REVERB_APP_KEY` và `REVERB_APP_SECRET`. Không commit chúng. `.env.example` mặc định broadcast `null` để backend vẫn chạy trước khi có khóa.
3. Bật cấu hình sau khi đã điền khóa:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=reloop-local
REVERB_HOST=reverb
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_PUBLIC_PORT=8085
REVERB_ALLOWED_ORIGINS=localhost,127.0.0.1
```

```powershell
docker compose up -d --build app web db
docker compose exec -T app php artisan migrate
docker compose exec -T app php artisan config:clear
docker compose up -d reverb
```

Khi thay khóa/cấu hình, khởi động lại `reverb`. Mở frontend qua **http://127.0.0.1:3000**; WebSocket được ánh xạ `127.0.0.1:8085` tới cổng 8080 trong Docker. Bản local dùng HTTP/WS. Triển khai máy chủ thật cần cấu hình HTTPS/WSS, origin và hostname phù hợp.

Sự kiện phát ngay, không phụ thuộc queue worker. Payload chỉ chứa ID thông báo cập nhật; client tải nội dung lại qua API kiểm tra quyền. Private channel `trade-in-order.{request_id}` và `dispute.{id}` chỉ cho người liên quan. Khi WebSocket gián đoạn, giao diện báo trạng thái và tải lại mỗi 15 giây; tin vẫn lưu được. Client UUID giúp gửi lại không nhân đôi tin. Tệp đính kèm dùng private disk và response `no-store`, `nosniff`.

## Kiểm chứng

```powershell
docker compose exec -T app php artisan test
npm run typecheck
npm run next:build
npm run build
```

Với frontend, API và Reverb đang chạy, chạy lần lượt các bộ Chrome sau:

```powershell
npm run test:frontend
npm run test:admin
npm run test:community
npm run test:realtime
```

Ba bộ đầu sử dụng dữ liệu API mô phỏng để kiểm tra UI, không sửa MySQL. Bộ `realtime` dùng API/Reverb thật, tạo tài khoản/hồ sơ local được gắn nhãn riêng; kiểm tra khách ↔ kỹ thuật viên, ảnh riêng tư, khóa chat và trao đổi ba bên. Cuối bài kiểm tra tự xóa tài khoản, hồ sơ, token và tệp đã tạo. Nếu lần chạy bị ngắt, chạy `docker compose exec -T app php tests/helpers/realtime-fixture.php cleanup` trước khi chạy lại. Helper chỉ chạy môi trường local và chỉ dọn dữ liệu có nhãn của chính nó.

Backend có kiểm thử quyền sở hữu, private channel và tệp, gửi lại không trùng, khóa hồ sơ, điều kiện đánh giá, kiểm duyệt, bồi thường giới hạn/chống trùng, voucher, đơn cũ và liên kết hoàn tiền. Ảnh kiểm chứng UI được lưu trong `storage/logs/reloop-live-chat.png`, `reloop-live-dispute.png`, `reloop-dispute-mobile.png` (không commit dữ liệu/tài khoản kiểm thử).
