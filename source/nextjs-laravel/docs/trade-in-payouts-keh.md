# Chi trả thu mua C2B — tham khảo KEH, áp dụng tại Việt Nam

Đối chiếu ngày 29/10/2026: [KEH Sell](https://www.keh.com/sell), [KEH Sell FAQ](https://www.keh.com/sell/faq).

## KEH xử lý như thế nào

FAQ hiện tại phân biệt **Trade Voucher** và **Digital Cash Payment**, phát hành qua email sau khi khách chấp nhận đề nghị. Trade Voucher dùng mua hàng, có thưởng 5% theo điều kiện KEH. Digital Cash Payment dùng email bảo mật từ Dash Solutions để khách xác minh và chọn cách tiếp cận khoản tiền, gồm tài khoản ngân hàng qua ACH, thẻ hoặc PayPal/Venmo. QR chuyển khoản nội địa Việt Nam không phải bước KEH mô tả.

Bài [Processing Time](https://kehcamera.happyfox.com/kb/article/8-processing-time/) ghi cập nhật 22/08/2025 còn nói séc/PayPal và Quick Pay. Luồng triển khai này ưu tiên FAQ và trang Sell hiện tại, đồng thời giữ yêu cầu khách chủ động xác nhận đúng báo giá mới nhất.

## Phạm vi ReLoop

Lần sửa này hoàn thiện **nhận tiền qua tài khoản ngân hàng Việt Nam**. Dùng cùng mạch: kiểm định → chấp nhận giá → cung cấp người nhận → thực hiện khoản chi → biên nhận. Mức thưởng, hạn voucher và đối tác thanh toán của KEH là chính sách riêng của họ; ReLoop không tự cấp thêm thưởng thu mua 5%.

SePay đang tích hợp cho thông báo thu tiền B2C. Khoản chi thu mua không được tự đánh dấu PAID_OUT từ sự kiện tiền vào/ra hoặc chỉ vì đã tạo QR. Nhân viên dùng app ngân hàng thực hiện chuyển tiền thật; ReLoop tạo QR và lưu kết quả đối soát do admin xác nhận. Chưa tích hợp API ra lệnh chuyển tiền của ngân hàng.

## Người bán

Mở `/trade-in/requests/{request_id}` → **Nhận tiền bán thiết bị**:

1. Chọn ngân hàng, nhập số tài khoản và tên chủ tài khoản đúng như ngân hàng. Xác nhận tài khoản thuộc mình hoặc được phép nhận tiền qua đó.
2. Lưu trước hoặc sau khi chấp nhận báo giá. Tài khoản chưa có không ngăn khách chấp nhận đề nghị, nhưng khoản chi chưa thể chuẩn bị/chuyển tiền.
3. Khi admin bắt đầu chi trả, thông tin người nhận bị khóa. Nếu sai phải liên hệ bộ phận xử lý; không đổi giữa lúc ngân hàng đang chuyển.
4. Theo dõi PENDING / PROCESSING / PAID_OUT, số tiền đã chốt, mã giao dịch và lịch sử xử lý. Realtime và polling 10 giây cập nhật trạng thái. PAID_OUT là nhân viên đã đối soát khoản chuyển, không phải chỉ đồng ý bán.

Tên được người bán cung cấp, chưa phải kết quả tra cứu tên chủ tài khoản từ ngân hàng. Admin phải đối chiếu tên app ngân hàng trả về trước khi xác nhận chuyển. Không thu mật khẩu, OTP hoặc số thẻ. Danh mục 48 ngân hàng hỗ trợ chuyển khoản lấy từ [API ngân hàng công khai VietQR](https://api.vietqr.io/v2/banks), lưu offline kèm nguồn/ngày trong `resources/data/vietqr-banks.json`. Không gửi tên/số tài khoản khách đến API tra cứu bên thứ ba.

## Quản trị

Mở `/admin/payouts` → **Chi tiết & chi trả**:

1. Kiểm tra báo giá đã được khách chấp nhận, số tiền và tài khoản nhận. Khoản chưa có tài khoản hiển thị yêu cầu người bán bổ sung; admin không nhập thay.
2. **Khóa người nhận & tạo VietQR**: PENDING → PROCESSING. Lưu người xử lý, phiên bản người nhận và token chuẩn bị. QR chuẩn NAPAS chứa **ngân hàng/tài khoản của người bán**, số tiền theo báo giá và nội dung `RP` + 20 ký tự cuối UUID khoản chi. Bitmap tạo nội bộ, không gửi dữ liệu tài khoản đến dịch vụ ảnh QR.
3. Người đang xử lý quét QR bằng app ngân hàng cửa hàng, kiểm tra tên người thụ hưởng và tự xác nhận chuyển tiền. Nhân viên khác chỉ xem trạng thái; không được tạo thêm QR, đối soát hoặc mở khóa khoản của đồng nghiệp.
4. Khi ngân hàng báo thành công, nhập mã giao dịch, serial/IMEI thực tế, xác nhận người nhận và số tiền. Backend đối chiếu token chuẩn bị, người thực hiện, báo giá mới nhất đã chốt, số tiền và tính duy nhất của mã giao dịch/serial trước khi PAID_OUT, nhập kho và ghi lịch sử.
5. Nếu chắc chắn chưa chuyển, chính người đang xử lý có thể mở lại khoản chi với ghi chú và xác nhận chưa chuyển. Token cũ bị vô hiệu. Nếu chưa rõ ngân hàng đã trừ tiền hay chưa, giữ trạng thái PROCESSING để đối soát.

Retry cùng token/mã giao dịch/serial/số tiền trả kết quả đã xử lý, không nhập kho hoặc gửi biên nhận lần hai. Yêu cầu có dữ liệu khác sau khi hoàn tất bị chặn. Route `/approve` cũ dùng cùng quy tắc xác nhận với `/reconcile`, không còn đường tắt để tự đánh dấu trả tiền.

## Dữ liệu và thông báo

`trade_in_requests.payout_details` và `payouts.beneficiary` dùng encrypted cast của Laravel. Trường mã hóa bị ẩn khi serialize model chung; API riêng chỉ cho chủ hồ sơ hoặc ADMIN theo chức năng. INSPECTOR không được đọc tài khoản nhận tiền. Danh sách khoản chi chỉ trả tên ngân hàng và bốn số cuối. Audit không lưu số tài khoản đầy đủ.

Khi chấp nhận giá, gửi thông báo trạng thái chờ chi trả và liên kết hồ sơ cần đăng nhập. Khi đối soát xong, gửi biên nhận có số tiền/mã giao dịch/tài khoản che bớt. Mốc gửi chống lặp. Lỗi SMTP không rollback khoản chi đã ghi nhận. Môi trường hiện dùng Mailpit local; muốn gửi đến Gmail thật cần cấu hình SMTP riêng.

## Kiểm thử

```powershell
docker compose exec -T app php artisan test --filter="TradeInPayoutTest|AdminWorkspaceTest|C2BTradeInWorkflowTest|TradeInQuoteRevisionTest|C2BLogisticsAndReverseShipmentTest|TradeInOperationsWorkflowTest"
npm run typecheck
npm run next:build
npm run test:payouts
```

Các tình huống: tài khoản riêng tư/được mã hóa, thiếu người nhận, phiên bản cũ, khóa khi chuẩn bị, hai admin cùng thao tác, xác nhận bắt buộc, tiền sai, token cũ, dùng trùng mã giao dịch, retry không nhập kho hai lần và SePay không tự xác nhận chi. Browser smoke dùng chủ hồ sơ, tài khoản ngân hàng mẫu và chứng từ gắn nhãn TEST riêng; thao tác đối soát được mô phỏng cho đúng hồ sơ đó rồi dọn sạch. Không thực hiện chuyển khoản ngân hàng thật.
