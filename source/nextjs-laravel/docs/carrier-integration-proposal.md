# Đề xuất kết nối GHN/GHTK cho ReLoop

Tài liệu khảo sát ban đầu ngày 28/10/2026. Cập nhật 01/11/2026: GHN staging đã kết nối cho [B2C](ghn-staging-integration.md) và [thu mua C2B hai chiều](c2b-ghn-keh.md). Nội dung dưới đây giữ vai trò đề xuất ban đầu, không thay thế hai tài liệu triển khai. GHTK chưa kết nối tài khoản hãng; thu hồi RMA của đơn bán đã nối GHN staging, xem [hậu mãi tham khảo Shopee](customer-after-sales-shopee.md).

## Luồng nên áp dụng

1. Khách chọn địa chỉ tỉnh/thành, phường/xã theo danh mục hãng, nhập địa chỉ chi tiết. Không suy ra mã địa chỉ từ tên tự do nếu chưa đối chiếu danh mục hiện hành. GHN có API địa chỉ hai cấp; adapter phải theo đúng loại địa chỉ hãng hỗ trợ.
2. Backend lấy địa chỉ kho, trọng lượng/kích thước kiện và giá trị khai báo để hỏi dịch vụ và phí giao hàng. Hiển thị hãng, dịch vụ, phí/ước tính có thật ở checkout. Khi đổi địa chỉ hoặc giỏ, phải tính lại; backend tính lại trước xác nhận để chặn sửa phí ở trình duyệt.
3. Khách xác nhận đơn. Đơn trả trước cần đối soát; COD theo chính sách duyệt của cửa hàng. Quản trị kiểm tra hàng rồi mới tạo vận đơn. Tránh gọi production tự động chỉ vì khách mở checkout.
4. Lưu mã hãng trả về, nhãn vận đơn, số tiền COD và thông tin dịch vụ. Khi tạo thất bại hoặc timeout, đối chiếu mã tham chiếu đơn ReLoop trước khi gửi lại để tránh hai shipper tới lấy cùng một kiện.
5. Webhook cập nhật đã lấy, đang giao, đã giao, giao thất bại, chuyển hoàn. Backend xác minh nguồn callback, đối chiếu mã vận đơn/shop, chống xử lý lặp và sự kiện đến sai thứ tự; bổ sung tra trạng thái định kỳ để đối soát khi mất webhook.
6. Phân biệt **giao thành công**, **đã thu COD** và **đã đối soát tiền về cửa hàng**. Không ghi đã nhận tiền chỉ vì trạng thái giao hàng đã hoàn tất.

## Hai luồng đặc thù

- **Thu mua C2B:** khách là người gửi, kho ReLoop là người nhận. Cần kiểm tra tài khoản/dịch vụ hãng có hỗ trợ lấy tại địa chỉ khách thay đổi hay không; không mặc định API gửi hàng từ kho hỗ trợ mọi luồng thu gom. Tiền ReLoop mua máy là khoản chi sau kiểm định và khách đồng ý, tách khỏi tiền COD hãng thu hộ.
- **Trả hàng/khách từ chối báo giá:** vận đơn mới theo chiều ngược hoặc chức năng chuyển hoàn hãng cho phép. Phải có quyết định duyệt, địa chỉ nhận hợp lệ, liên kết với đơn gốc và quy định bên chịu phí. Không coi webhook chuyển hoàn đã gửi là xác nhận máy đã về kho và đủ điều kiện hoàn tiền.

## Tích hợp có thể mở rộng

Đề xuất interface `CarrierGateway` gồm danh mục địa chỉ, dịch vụ, báo phí, tạo/hủy/tra vận đơn và xác minh callback. Adapter GHN và GHTK ánh xạ dữ liệu về cùng mô hình Shipment. Một đơn hàng có thể có nhiều kiện/vận đơn và nhiều lần giao; không chỉ ghi đè một trường tracking_code.

Cần lưu provider, môi trường staging/production, mã tham chiếu ReLoop duy nhất theo kiện, mã hãng, dịch vụ, chiều giao/hoàn, gói phí đã báo, trọng lượng/kích thước, COD, khai giá, trạng thái gốc/trạng thái ánh xạ và dấu thời gian đối soát. Lưu callback có mã chống lặp và hạn lưu dữ liệu người nhận. Token chỉ nằm ở backend. Không đặt token trong frontend hoặc yêu cầu người mua nhập token của cửa hàng.

Website `localhost` chưa nhận callback từ Internet. Demo cần URL HTTPS công khai trỏ đúng backend hoặc môi trường staging được triển khai; không công khai toàn bộ Docker/MySQL. Nếu demo nội bộ không có callback, chỉ dùng tra trạng thái chủ động và ghi rõ đây là chế độ thử nghiệm.

## Trình tự triển khai đề xuất

- Bắt đầu **một hãng trong staging**, kiểm tra quyền tài khoản và khả năng tạo đơn, báo phí, callback. Có thể chọn GHN hoặc GHTK theo tài khoản thử nghiệm được cấp; không kết luận hãng nào rẻ hơn khi chưa có báo phí thực tế.
- Hoàn thiện B2C: địa chỉ → báo phí → tạo vận đơn quản trị → nhãn/tra cứu → webhook → hủy/giao thất bại → COD đối soát.
- Sau đó mở C2B và vận chuyển trả hàng khi hãng xác nhận dịch vụ tương ứng.
- Chỉ bật production sau khi kiểm tra token, shop/kho, gói hàng, phí, quy định đồ điện tử/pin và khai giá. API thật có thể tạo yêu cầu lấy hàng và phát sinh phí; việc khảo sát hiện tại không tạo vận đơn thật.

Cần tài khoản hãng, token đúng môi trường, shop/kho gửi, địa chỉ kho và URL callback. Không gửi token trong chat; khi chọn hãng sẽ bổ sung biến môi trường phù hợp. Chưa tự thêm biến có tên suy đoán vào `.env` hiện tại.

## Tài liệu chính thức

- [GHN callback trạng thái, sự kiện COD/phí, staging/production](https://api.ghn.vn/home/docs/detail?id=84).
- [GHN danh mục phường/xã hai cấp và Token/ShopId](https://api.ghn.vn/en/docs/master-data/get-ward-new).
- [GHTK tổng quan, staging/production, token và quyền/hạn dùng token](https://api.ghtk.vn/docs/submit-order/logistic-overview/).
- [GHTK tạo đơn và COD](https://api.ghtk.vn/docs/submit-order/submit-order-express/).
- [GHTK tính phí](https://api.ghtk.vn/docs/submit-order/calculate-shipping-fee/).
- [GHTK webhook](https://api.ghtk.vn/docs/submit-order/webhook/).
