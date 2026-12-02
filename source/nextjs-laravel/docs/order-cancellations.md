# Hủy đơn B2C trong ReLoop

Tham khảo chính thức: [Shopee — Tôi có thể hủy đơn hàng không?](https://help.shopee.vn/portal/4/article/79182), [Shopee Blog — Hướng dẫn hủy đơn](https://shopee.vn/blog/cach-huy-don-tren-shopee/) (đã đọc 28/10/2026). Shopee phân điều kiện theo trạng thái và nhà vận chuyển; một số tài khoản/đơn SPX đủ điều kiện có thể gửi yêu cầu khi đang vận chuyển. Sau khi yêu cầu bị từ chối, người mua không gửi lại yêu cầu hủy cùng đơn. Đây là tham khảo nghiệp vụ; ReLoop không gọi API của Shopee/SPX.

## Các bước sử dụng

Khách mở `/orders`, chọn **Hủy đơn hàng** hoặc **Yêu cầu hủy đơn**, chọn lý do, ghi chú nếu cần và xác nhận. Nút **Giữ lại đơn hàng** đóng form mà không thay đổi đơn. Hủy áp dụng cho toàn bộ đơn, không xóa lịch sử mua hoặc ảnh chụp thông tin sản phẩm lúc đặt.

| Tình trạng ReLoop | Cách xử lý |
| --- | --- |
| Chưa thanh toán | Hủy ngay, giải phóng giữ chỗ của chính đơn, đóng giao dịch chờ thanh toán |
| Đã thanh toán, chưa bàn giao | Gửi yêu cầu; admin chấp thuận/từ chối, không tự hủy khi khách vừa gửi |
| Đã bàn giao vận chuyển | Gửi yêu cầu xác minh dừng giao; admin chỉ chấp thuận khi có xác nhận và mã tham chiếu của nhà vận chuyển |
| Đã nhận hàng / hoàn tất | Sử dụng Trả hàng / Hoàn tiền, không tạo hủy đơn |

Admin vào `/admin/orders`, dùng bộ lọc **Chờ xử lý hủy đơn** hoặc **Chờ hoàn tiền đơn hủy**, mở chi tiết đơn và xem mục **Yêu cầu hủy đơn hàng**:

1. Chấp thuận hoặc từ chối, ghi phản hồi cho khách. Đơn đã có yêu cầu hủy đang chờ xử lý phải được xử lý trước khi tiếp tục cập nhật giao hàng.
2. Nếu đã bàn giao: với GHN staging và trạng thái đủ điều kiện, dùng Yêu cầu GHN chuyển hoàn rồi đồng bộ kết quả. Nếu hãng chưa cho phép, liên hệ hỗ trợ hãng. Chỉ sau khi có xác nhận hủy/hoàn mới duyệt hủy đơn ReLoop; nhập mã phản hồi đối soát.
3. Đơn hủy đang vận chuyển hoàn vẫn giữ thiết bị ở trạng thái đã bán. Kho phải nhập biên nhận và xác nhận đã kiểm tra đúng serial, đủ thiết bị, đủ điều kiện nhập tồn trước khi thiết bị được niêm yết lại.
4. Hồ sơ hoàn tiền tách phần ngân hàng và phần ví đã dùng. Khách xác nhận ngân hàng nhận tiền ngay trong đơn; admin khóa người nhận/số tiền, tạo QR, chuyển tiền bằng app ngân hàng rồi nhập mã giao dịch và xác nhận đối soát. Phần ví được cộng lại đúng nguồn một lần. Đơn có vận chuyển hoàn phải nhận lại kho trước bước này. Chỉ sau đối soát mới hiện **Đã đối soát hoàn tiền**.

Đơn chưa thanh toán không tự phát sinh hoàn tiền. Nếu thông báo thanh toán thành công đến sau khi đơn đã hủy, đơn vẫn `CANCELLED`, khoản tiền chuyển `REFUND_PENDING` để admin đối soát. Không lấy lại thiết bị từ đơn mới của khách khác hay của cùng khách.

Mỗi đơn có một hồ sơ hủy. Gửi lại khi yêu cầu đang chờ hoặc đã được chấp thuận trả về hồ sơ đã có; không tạo trùng và không giải phóng tồn kho thêm lần nữa. Từ chối hủy giữ nguyên đơn và thanh toán, khách có thể liên hệ hỗ trợ hoặc thực hiện trả hàng khi đủ điều kiện. Không tự động chấp thuận do admin chưa phản hồi.

## Dữ liệu và bảo vệ giao dịch

- `order_cancellations` lưu lý do, trạng thái, người duyệt, mốc vận chuyển hoàn, tiền/mã hoàn và lịch sử xử lý. Quan hệ một-một với đơn, chỉ chủ đơn gửi yêu cầu và admin xử lý.
- `reservations.order_id` gắn giữ chỗ với đúng đơn. Migration liên kết giữ chỗ cũ đang hoạt động với đơn chờ thanh toán phù hợp, không hủy đơn cũ.
- Tạo đơn mới không tái sử dụng giữ chỗ đã thuộc một đơn đang mở. Hủy và callback thanh toán cùng khóa dòng đơn trước khi cập nhật; kiểm tra giữ chỗ theo mã đơn, không chỉ theo người mua.
- Callback trùng cho giao dịch thành công/chờ hoàn/đã hoàn không ghi thêm lượt hoàn. Thanh toán sau hủy không đổi lại trạng thái đơn hay bán thiết bị lần nữa.
- Yêu cầu hủy và hồ sơ trả hàng không được xử lý song song. Yêu cầu hủy đang chờ ngăn bàn giao vận chuyển qua API.
- Báo cáo tính cả tiền thu của đơn hủy đã thanh toán và tiền thực tế đã đối soát hoàn, tránh trừ hoàn tiền hai lần hoặc làm sai doanh thu thuần.

Đây là quy trình ReLoop áp dụng theo khả năng hiện có: phối hợp vận chuyển và hoàn tiền ngân hàng được xác minh thủ công. Không có cam kết thời gian hoàn tiền, chức năng dừng giao SPX tự động hay thông báo đã chuyển tiền khi chưa đối soát.

## API

```text
POST /api/buyer/orders/{id}/cancel
     reason, note, confirmed
POST /api/admin/orders/{id}/cancellation/review
     decision: APPROVE/REJECT, note, [carrier_confirmed, carrier_reference]
POST /api/admin/orders/{id}/cancellation/received
     receipt_reference, note, confirmed
POST /api/admin/orders/{id}/cancellation/refund
     refund_reference, note, confirmed
```

Danh sách đơn của khách/admin có `cancellation` và `cancellation_mode`; khách đang chờ kết quả được tải lại mỗi 15 giây khi tab hiển thị. Mã giao dịch hoàn tiền không dùng trùng giữa các hồ sơ hủy.

## Kiểm tra

```powershell
docker compose exec -T app php artisan migrate
docker compose exec -T app php artisan test --filter=OrderCancellationTest
npm run test:cancellation
```

Kiểm thử PHP dùng SQLite trong bộ nhớ. Browser test dùng Chrome, frontend/API và MySQL thật với tài khoản/thiết bị/đơn có nhãn riêng; không sửa đơn của người dùng. Cuối bài tự xóa dữ liệu và token của fixture. Nếu lần chạy bị ngắt, dọn bằng `docker compose exec -T app php tests/helpers/order-cancellation-fixture.php cleanup`. Helper giới hạn local/testing và kiểm tra danh tính trước khi dọn.

Ảnh giao diện kiểm chứng nằm tại `storage/logs/reloop-cancel-customer.png` và `storage/logs/reloop-cancel-admin.png`.

## Cập nhật 01/11/2026

Hoàn tiền nay dùng hồ sơ người nhận được mã hóa và khóa phiên bản trước khi tạo QR; endpoint `/cancellation/refund` không còn cho ghi nhận từ một mã giao dịch tùy ý. Admin thực hiện quy trình mới ngay tại chi tiết đơn, phần ngân hàng chuyển thực tế rồi đối soát, phần ví cộng lại đúng nguồn. Có yêu cầu GHN staging chuyển hoàn cho đơn đủ trạng thái hãng cho phép; kết quả chưa chắc chắn không tự gửi lại. Xem [hướng dẫn hậu mãi B2C và căn cứ Shopee](customer-after-sales-shopee.md) để thao tác người nhận, QR, bằng chứng và đối soát.
