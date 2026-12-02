# Voucher, phần thưởng và Ví ReLoop khi đặt hàng

## Vấn đề đã sửa

Phần thưởng `WALLET` từ vòng quay được cộng vào ví ngay, nhưng trước đây checkout chỉ nhận mã `SHIPPING`. Khách nhìn thấy quà trong tài khoản mà không có cách dùng khi mua. Mã SHIPPING đã quy đổi vào ví cũng không thể áp lại như voucher.

Hiện cả giỏ hàng và checkout có **Voucher & số dư ReLoop**:

- Kho voucher `/vouchers`, menu tài khoản và liên kết từ trang học, ví.
- Hộp chọn mã, nhập mã thủ công, xem hạn và lý do chưa đủ điều kiện; có gợi ý mã giảm phí ship tốt nhất.
- Chọn mã trong giỏ được giữ sang checkout. Đổi vận chuyển sẽ tính lại ưu đãi.
- Bật **Dùng số dư Ví ReLoop** để sử dụng quà đã cộng vào ví. Voucher giao hàng và số dư ví được dùng đồng thời.
- Tổng tiền, email, trang đơn, quản trị và VietQR/SePay thể hiện phần còn phải thanh toán ngoài ví.

## Quy tắc của ReLoop

Mỗi đơn dùng tối đa một voucher giao hàng còn hạn và thuộc người đặt. Tiền hàng tối thiểu theo `learning.minimum_order` (hiện 500.000đ). Mức giảm bằng `min(mệnh giá, phí giao hàng)`, không trừ vào giá sản phẩm hoặc hoàn phần mệnh giá dư thành tiền. Nếu vận chuyển đã miễn phí thì không tiêu voucher.

Quà WALLET/SHIPPING đã đổi ví không nhập lại như mã voucher: số tiền nằm trong số dư. Dùng ví tối đa bằng tiền hàng và số dư đang có; phí ship còn lại trả cùng phương thức đã chọn. Không tự động rút số dư ra ngân hàng. Chỉ dùng phần thưởng của tài khoản đã nhận quà, không chuyển giữa các tài khoản mẫu.

`POST /api/buyer/checkout/benefits` chỉ xem trước, không giữ hàng, tiêu mã hoặc trừ ví. Backend đọc giá các sản phẩm thuộc giỏ của khách, phí cấu hình, voucher và ví. Frontend không gửi một số tiền giảm để backend tin theo. Preview hiện phục vụ STANDARD/EXPRESS đang có trên giao diện; không mở rộng nhánh hãng vận chuyển thử nghiệm còn dang dở.

Khi đặt hàng, giao dịch DB khóa người mua, voucher và tài khoản ví; ghi sổ DEBIT cùng snapshot số dư đã dùng cho từng sản phẩm. `expected_total`/`expected_wallet_applied` buộc khách kiểm tra lại nếu giá hoặc ưu đãi thay đổi, không âm thầm tăng số tiền cần trả. Retry cùng checkout key trả cùng đơn, không trừ quà lần hai.

Ví dụ: hàng 8.900.000đ, ship 30.000đ, voucher tối đa 50.000đ, dùng ví 10.000đ → thực giảm ship 30.000đ → còn thanh toán 8.890.000đ. VietQR và SePay đối chiếu đúng 8.890.000đ.

Nếu tiền hàng được ví thanh toán đủ và phí giao hàng sau ưu đãi bằng 0, đơn tự PAID bằng WALLET sau khi ghi nhận debit, không sinh yêu cầu chuyển khoản 0đ.

## Hủy, hết hạn và hoàn tiền

- Đơn chưa thanh toán/hủy COD chưa thu: số dư đã dùng được trả ví đúng một lần, voucher còn hạn trở lại kho.
- Đơn hết hạn: hoàn ví và giải phóng voucher khi quy trình giải phóng giữ chỗ xử lý đơn.
- Đơn đã thanh toán cần duyệt hủy/nhận lại hàng như trước. Lúc hoàn tiền được đối soát, tiền ngân hàng/COD hoàn theo phần thực trả ngoài ví; phần ví trả về Ví ReLoop. Không cộng phần ví thành tiền ngân hàng.
- Trả từng sản phẩm: dùng snapshot phân bổ ví trên sản phẩm, tách tiền hoàn ngoài ví và hoàn vào ví; không vượt phần đã trả. Sổ hoàn có khóa idempotency và chặn tổng hoàn ví vượt phần ví đã dùng.
- Tiền ngân hàng đến sau khi hết hạn không khôi phục đơn và không hoàn ví thêm lần nữa; tiếp tục đối soát tiền đến muộn theo luồng SePay hiện có.

Các thao tác ghi nhận hoàn tiền ngân hàng vẫn cần admin kiểm tra giao dịch thật. Tích hợp này không tự phát lệnh chuyển tiền ra ngân hàng.

## Tham khảo Shopee

Tham khảo ngày 29/10/2026: [điều kiện mã miễn phí vận chuyển](https://help.shopee.vn/portal/4/article/79606), [tính giá trị đơn khi dùng voucher](https://help.shopee.vn/portal/4/article/85353), [lý do không dùng được mã](https://help.shopee.vn/portal/4/article/79234). Áp dụng cách chọn mã, xem điều kiện, giảm phí ship riêng và tổng tiền rõ ràng. Ngưỡng tối thiểu, thưởng và chính sách ví là quy tắc riêng của ReLoop, không tuyên bố trùng toàn bộ chương trình Shopee.

## Kiểm thử

`VoucherWalletCheckoutTest` kiểm tra preview không tiêu quà, cap ship, mã ví đã cộng, trạng thái hết hạn/không thuộc khách, dùng kết hợp, retry, số dư/giá thay đổi, hủy/hết hạn, net amount của SePay, thanh toán hoàn toàn bằng ví và hoàn từng sản phẩm.

`npm run test:benefits` dùng tài khoản, sản phẩm, voucher và ledger gắn nhãn riêng; thử giỏ → chọn mã → bật ví → đổi vận chuyển → checkout → QR → hủy hoàn quà, kiểm tra màn hình 320/390px. Không phát sinh chuyển khoản hoặc tiêu quà của khách thật; dọn đúng dữ liệu thử nghiệm khi kết thúc.

Các tài khoản mặc định từ seeder đã kiểm tra mật khẩu `12345678`: `admin@reloop.vn` (ADMIN), `inspector@reloop.vn` (INSPECTOR), `buyer@reloop.vn` (BUYER). Không seed lại hoặc đổi mật khẩu trong lần sửa này.
