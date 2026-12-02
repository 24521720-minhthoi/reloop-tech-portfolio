# Thu mua hai chiều qua GHN staging — tham chiếu KEH

Ngày đối chiếu và triển khai: 01/11/2026.

## Căn cứ tham chiếu

[Trang Sell của KEH](https://www.keh.com/sell) mô tả ba bước tạo báo giá, gửi thiết bị và nhận tiền/đổi thiết bị. [FAQ thu mua KEH](https://www.keh.com/sell/faq), các mục **Shipping your gear**, **Processing time** và **Equipment drop off**, bổ sung:

- Báo giá từ 100 USD, gửi trong khu vực Hoa Kỳ liền kề đủ điều kiện được cấp nhãn FedEx trả trước. Khách in nhãn và mang kiện đến điểm gửi.
- Báo giá từ 300 USD có thể được lấy hàng tại nhà miễn phí, khách liên hệ KEH đặt lịch.
- Thiết bị được kiểm định sau khi đến KEH; khách được thông báo và xem xét đề nghị chính thức.
- Có gửi trả nếu khách không chấp nhận đề nghị. Phí có điều kiện về phạm vi địa chỉ và trường hợp. [Điều khoản thu mua](https://www.keh.com/sell/sell-your-gear-terms) ràng buộc hỗ trợ gửi trả theo diện đủ điều kiện vận chuyển; không diễn giải mọi trường hợp là miễn phí.
- KEH có tiếp nhận trực tiếp tại địa điểm bán lẻ.

KEH dùng FedEx; GHN là lựa chọn triển khai phù hợp thị trường Việt Nam của ReLoop. Không tuyên bố KEH dùng GHN hoặc đã công bố kiến trúc API nội bộ. Các ngưỡng USD không được sao chép hay tự quy đổi thành chính sách ReLoop.

## Quy trình ReLoop đã triển khai

1. Khách tạo yêu cầu thu mua, chọn lấy máy tại nhà hoặc mang đến điểm tiếp nhận. Tiếp nhận yêu cầu chưa đồng nghĩa đã đặt shipper.
2. Nếu lấy máy tại nhà, mở hồ sơ `/trade-in/requests/{id}` → **Giao nhận thiết bị thu mua** → **Thêm địa chỉ lấy máy**. Chọn tỉnh/thành, phường/xã từ GHN, xác nhận thông tin liên hệ và số nhà. Cũng xem được tại trang tracking.
3. Admin mở `/operations/trade-in?request={id}`, kiểm tra khối lượng/kích thước, bấm **Tính phí GHN thu mua**, xác nhận cước và tạo vận đơn staging.
4. Vận đơn INBOUND có người gửi là khách, người nhận là kho ReLoop. Nhãn in lấy từ GHN staging, có mã hãng riêng bên cạnh mã hồ sơ nội bộ. Nếu không giao được và hãng hoàn về người gửi, nơi nhận lại là khách; đây không phải một lần ReLoop đã nhận máy.
5. Webhook và job dự phòng cập nhật tiến trình GHN. Khi GHN báo giao kiện, hồ sơ sang `WAREHOUSE_ARRIVED`. Kho phải kiểm tra niêm phong, đúng thiết bị, ghi chú và xác nhận `WAREHOUSE_RECEIVED` rồi mới kiểm định.
6. Sau kiểm định, khách xem báo giá chính thức. Đồng ý dẫn đến quy trình chi trả ngân hàng hiện có. Vận đơn không tự tạo acquisition, payout hoặc xác nhận đã chuyển tiền.
7. Từ chối báo giá tạo hồ sơ trả máy nội bộ. Khách xác nhận lại địa chỉ hai cấp trong phần **Nhận lại máy: Kho ReLoop → khách**; có thể khác địa chỉ ban đầu.
8. Admin tính phí và tạo vận đơn RETURN riêng. Đây là chuyến mới từ kho đến khách, không dùng chức năng hủy hoặc chuyển hoàn của vận đơn gửi đến kho đã giao xong.
9. GHN giao tới khách mới cập nhật `RETURNED` và custody về khách. Nếu hãng chuyển hoàn kiện này về kho do không giao được, hệ thống báo cần đối chiếu, không đánh dấu khách đã nhận máy.

Khách mang máy trực tiếp không cần vận đơn INBOUND. Quy trình tiếp nhận trực tiếp được giữ; nếu sau đó từ chối báo giá vẫn có thể tạo RETURN qua GHN.

## Chính sách bản đồ án

- Chỉ GHN **staging**, không có chuyển sang host production khi lỗi. Dùng tài khoản và kho mẫu staging đã cấu hình; không gọi shipper thật.
- COD luôn bằng **0** ở cả hai chiều. ReLoop chịu phí trong bản thử nghiệm; không trừ cước vào báo giá thu mua hoặc thu thêm từ khách.
- Quy định chịu phí này là chính sách thử nghiệm của ReLoop, không phải bản sao toàn bộ điều kiện miễn phí KEH.
- Giá trị khai bảo hiểm tối đa 5 triệu theo giới hạn API được áp dụng; không trình bày là đã bảo hiểm đầy đủ cho máy giá trị cao hơn.
- Thông báo vận chuyển hiển thị trong hồ sơ và tracking. Chưa thêm email vận chuyển C2B riêng; email chấp nhận báo giá/chi trả vẫn dùng cơ chế đã có, hiện được nhận ở Mailpit local.
- Nếu không có báo giá đủ điều kiện hoặc muốn trả máy do sự cố khác, nhân viên cần xử lý nghiệp vụ trước; không tự đặt RETURN ngoài hồ sơ trả máy hiện có.

## Khóa và đối chiếu

- Chỉ chủ hồ sơ BUYER được sửa địa chỉ. Admin tạo vận đơn; inspector có quyền đọc theo hồ sơ tiếp nhận/phân công. Kiểm tra quyền ở backend, không chỉ ẩn nút.
- Địa chỉ có version chống hai tab ghi đè. Báo phí thuộc đúng hồ sơ, chiều vận chuyển, phiên bản địa chỉ, giá thiết bị, kho và số đo. Hiệu lực 10 phút.
- Tạo vận đơn lưu payload riêng trong database, không gửi ra API trình duyệt; một chiều chỉ có một lần tạo đang hoạt động. Double-click/retry trả cùng hồ sơ.
- Timeout giữ `UNCERTAIN` và mã tham chiếu. Đọc lại GHN theo mã tham chiếu trước khi gửi lại, tránh tạo trùng.
- Hủy được hãng xác nhận cho phép sửa địa chỉ/tạo lần mới; vẫn giữ vận đơn cũ và lịch sử. Hủy vận đơn không hủy yêu cầu thu mua, không tự thu hồi báo giá đã chốt.
- Webhook xác thực secret, Shop ID, mã GHN, tham chiếu; đọc lại API GHN để kiểm tra COD=0 và trạng thái, chống lặp và dữ liệu cũ. GHN xóa tham chiếu sau hủy chỉ được chấp nhận với đúng mã hãng đã biết và trạng thái `cancel`.
- Nhân viên không được bỏ qua GHN để xác nhận thủ công đang vận chuyển/đã trả máy. Khi giao đến kho vẫn cần bước tiếp nhận vật lý riêng.
- Sự cố, mất/hỏng hoặc GHN hoàn về nơi gửi cần người vận hành đối chiếu; không tự tạo lại chuyến hoặc tự xác nhận máy đã đến người nhận cuối.

## Webhook và lịch nền

Dùng chung webhook đã được xác minh cho B2C:

```text
POST /api/webhooks/shipping/ghn-staging
Header: X-GHN-Webhook-Secret
```

Không cần tạo webhook GHN thứ hai. Secret vẫn lấy từ `.env` riêng. Container `scheduler` đọc trạng thái mỗi hai phút; các màn hình đọc dữ liệu ReLoop mỗi 15 giây hoặc khi cập nhật.

## Kiểm thử

```powershell
docker compose exec -T app php artisan test --filter="C2BGhnShippingTest|GhnStagingShippingTest|TradeInOperationsWorkflowTest|C2BLogisticsAndReverseShipmentTest|TradeInPayoutTest|TradeInQuoteRevisionTest"
npm run typecheck
npm run next:build
npm run test:c2b-shipping
```

Các test PHP dùng SQLite và GHN giả lập để kiểm tra cả chu trình lấy máy → giao kiện → kho xác nhận → kiểm định → từ chối → gửi trả → khách nhận, cùng các trường hợp lỗi.

Bài browser dùng GHN staging thật, tạo một hồ sơ gửi đến kho và một fixture thiết bị đã kiểm định để thử chiều gửi trả. Nó không giả lập thiết bị vật lý đã được GHN giao xong. Hai vận đơn thử đều COD=0, kiểm tra nhãn, giao diện mobile, webhook, rồi được hãng xác nhận hủy trước khi dọn fixture. Không chuyển tiền hoặc tác động đơn thực của người dùng.

## Câu mô tả dùng cho báo cáo

“ReLoop Tech tham chiếu mô hình thu mua của KEH: tiếp nhận thiết bị, kiểm định, phát hành đề nghị chính thức và hoàn trả khi khách không chấp thuận. Hệ thống dùng GHN staging thay cho FedEx để minh họa vận chuyển hai chiều tại Việt Nam; tiền thu mua được chi trả riêng sau khi khách chấp nhận báo giá.”

Nguồn kỹ thuật: [GHN tạo đơn và các khối địa chỉ gửi/nhận/trả](https://developer.ghn.vn/vi/docs/order/create), [chi tiết vận đơn](https://developer.ghn.vn/vi/docs/order/info), [webhook](https://developer.ghn.vn/vi/docs/webhook/callback-order-status).
