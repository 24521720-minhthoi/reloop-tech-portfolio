# Giao Hàng Nhanh staging cho ReLoop

Ngày triển khai: 01/11/2026. Phạm vi tài liệu này: checkout B2C, quản trị vận đơn bán hàng, theo dõi phía khách, webhook và đối soát COD thử nghiệm. Thu mua C2B hai chiều đã được bổ sung, xem [quy trình C2B tham chiếu KEH](c2b-ghn-keh.md). Thu hồi RMA của khách mua đã nối GHN staging riêng, xem [hậu mãi tham khảo Shopee](customer-after-sales-shopee.md).

## Môi trường và tài khoản

- Chỉ có gateway `GhnStagingGateway::HOST = https://dev-online-gateway.ghn.vn`. Không đọc API host từ người dùng hoặc `.env`, không chuyển sang máy chủ production khi lỗi. Chỉ chạy trong Laravel `local` / `testing`.
- Tài khoản, API token và cửa hàng staging tách biệt production. Đăng nhập [Developer staging](https://developer.ghn.dev), menu tài khoản → Quản lý token. Nếu cần tạo kho, dùng giao diện [GHN staging](https://5sao.ghn.dev).
- Token production bị từ chối trên staging không có nghĩa token hỏng. Phải lấy token đúng môi trường; không thử tạo đơn ở production để chẩn đoán.
- Token chỉ nằm ở `.env` được git bỏ qua. Không đặt trong `NEXT_PUBLIC_*`, `.env.example`, mã JS, log hay ảnh chia sẻ.

```dotenv
RELOOP_SHIPPING_MODE=ghn_staging
GHN_STAGING_TOKEN=
GHN_STAGING_SHOP_ID=
GHN_STAGING_WEBHOOK_SECRET=
RELOOP_SHIPPING_ORIGIN_NAME="Kho ReLoop thử nghiệm"
RELOOP_SHIPPING_ORIGIN_PHONE=
RELOOP_SHIPPING_ORIGIN_PROVINCE="Hồ Chí Minh"
RELOOP_SHIPPING_ORIGIN_WARD="Phường Sài Gòn"
RELOOP_SHIPPING_ORIGIN_ADDRESS=
```

Webhook secret là chuỗi ngẫu nhiên riêng dài tối thiểu 32 ký tự, khác API token GHN. Backend dùng token qua header `Token` và Shop ID qua header `ShopId`. Nạp lại bằng `docker compose exec -T app php artisan config:clear`.

Nếu kho mặc định chưa có địa chỉ, điền ba trường tỉnh/thành, phường/xã, số nhà ở trên. Tên tỉnh/phường phải khớp danh mục mới của GHN. Liên hệ để trống sẽ dùng tên/số liên hệ của kho staging. Cấu hình nơi gửi dùng cho cả địa chỉ lấy và trả hàng trong request, với cờ địa chỉ hai cấp; không sửa địa chỉ của tài khoản GHN production.

Vào `/admin/orders` → **Kiểm tra kết nối GHN**: chỉ đọc kho, không tạo vận đơn. Thông tin kho phải thuộc token hiện tại và đang hoạt động. Dòng “đã điền cấu hình” chỉ xác nhận có trường cấu hình, chưa xác nhận hãng chấp nhận token.

## Luồng checkout

1. Khách thêm máy vào giỏ, chọn máy và checkout. Khi có cấu hình GHN staging, checkout chọn sẵn phương thức này; phương thức bảng phí ReLoop vẫn có nhãn riêng.
2. Chọn tỉnh/thành và phường/xã từ danh mục GHN mới, nhập tên, điện thoại, số nhà và email. Backend đối chiếu cả mã và tên địa chỉ, không ghép mã phường của tỉnh khác.
3. **Tính phí GHN** gọi API `/v2/shipping-order/preview`, dùng địa chỉ hai cấp (`is_new_to_address=true`). API preview không tạo vận đơn. Khối lượng và kích thước ban đầu là ước tính theo loại máy.
4. Báo phí lưu phía server, thuộc người dùng, gắn giá/passport sản phẩm, địa chỉ đầy đủ và cấu hình kho. Hiệu lực 10 phút. Đổi địa chỉ, sản phẩm, giá hoặc kho phải tính lại.
5. Voucher giảm phí GHN tối đa bằng phí của báo giá; ví giảm phần tiền hàng. Backend tính tổng cuối cùng, không tin `shipping_fee` từ trình duyệt. Chọn lại ưu đãi sẽ tính tổng lại.
6. Xác nhận checkout chỉ tạo đơn ReLoop. Vận đơn chỉ tạo khi admin xử lý. COD vượt 50 triệu bị từ chối trước khi hoàn tất checkout.

**GHN staging không đồng nghĩa mọi thanh toán đều thử nghiệm.** SePay Live hiện có vẫn nhận chuyển khoản thật. Để thử không chuyển tiền, chọn COD. Checkout hiển thị phân biệt này khi dùng GHN staging với BANKING.

## Quản trị vận đơn

Tại `/admin/orders/{id}`, đơn CARRIER đã trả tiền hoặc COD đã xác nhận có form cân đo. Kiểm tra bốn số đo và xác nhận checkbox trước khi tạo.

- `payment_type_id=1`: shop trả phí GHN. COD bằng chính số tiền còn phải thu sau voucher/ví, tránh thu phí vận chuyển hai lần.
- Một đơn ReLoop chỉ có một vận đơn. Khóa thao tác và ràng buộc unique ngăn double-click. `client_order_code=RLTTEST-...` là mã tham chiếu ổn định.
- Timeout hoặc kết quả không chắc chắn để lại hồ sơ `UNCERTAIN`, không tự gửi lại lệnh tạo. **Đồng bộ từ GHN** tra bằng mã tham chiếu để phục hồi kết quả.
- Chênh lệch cước sau cân đo hiển thị riêng, không tự tăng số tiền đã chốt với khách. Phí preview được tính với COD=0; phần cước/COD phát sinh ở bước tạo do shop chịu.
- API khai bảo hiểm tối đa 5 triệu theo tài liệu đã tham khảo; máy có giá trị lớn hơn không được trình bày như đã bảo hiểm đầy đủ. Đây là vận đơn thử nghiệm.
- **In nhãn** tạo token in ngắn hạn và mở đúng host staging; không đưa API token GHN vào URL in.
- **Hủy vận đơn** gửi yêu cầu rồi đọc lại trạng thái hãng. Chỉ trạng thái hủy/hoàn đã xác nhận mới cho quy trình hủy đơn ReLoop tiếp tục. Không tự mở bán lại máy chỉ vì đã bấm yêu cầu hủy.
- **Yêu cầu chuyển hoàn** dùng API GHN staging cho yêu cầu hủy/chưa nhận hàng đang chờ, tại trạng thái hãng cho phép. Kiểm tra kết quả từng mã và đồng bộ trạng thái; chưa tự hủy đơn hoặc hoàn tiền.
- Không có nút mô phỏng trạng thái cho vận đơn GHN; thao tác mô phỏng cũ chỉ dành cho hồ sơ `demo`.
- Xoay API token vẫn đồng bộ được vận đơn cũ nếu đúng Shop ID; đổi Shop ID bị chặn để tránh đối chiếu sai kho.

## Tự cập nhật trạng thái

Webhook: `POST /api/webhooks/shipping/ghn-staging`, JSON. Trên Developer **staging** → Cấu hình webhook → Order:

1. Dán URL HTTPS công khai của endpoint, không dùng `localhost`.
2. Thêm header `X-GHN-Webhook-Secret`, giá trị giống `GHN_STAGING_WEBHOOK_SECRET` trong `.env`.
3. Bật sự kiện trạng thái và COD, lưu cấu hình. Cổng GHN có thể cần thời gian cập nhật cấu hình.

Bridge `scripts/sepay-webhook-bridge.mjs` chỉ chuyển tiếp endpoint SePay và GHN staging, giới hạn JSON 64 KB và che lỗi debug. Không công khai storefront, admin hoặc database. Nếu dùng ngrok đang trỏ cổng 8787 thì thêm đường dẫn GHN vào cùng hostname; ngrok và bridge phải chạy khi nhận callback.

Backend xác thực secret, ShopID, mã tham chiếu và mã GHN; không tin trạng thái hoặc số tiền trong callback. Mỗi callback kích hoạt đọc lại API GHN có xác thực. Sự kiện trùng không tạo thêm bút toán; dữ liệu cũ không đẩy lùi tiến độ. GHN có thể trả `client_order_code` rỗng sau hủy: chỉ chấp nhận ngoại lệ này khi mã vận đơn đã biết và Shop ID vẫn khớp, trạng thái API là `cancel`.

Có thêm job dự phòng `shipping:sync-ghn-staging` mỗi 2 phút trong container `scheduler`. Job chỉ đọc GHN staging, không tạo vận đơn. Nó giúp cập nhật khi chưa cấu hình webhook hoặc tunnel tạm ngắt; mỗi lượt giới hạn 10 hồ sơ. Khởi động bằng `docker compose up -d scheduler`. Khách xem trạng thái lưu trên ReLoop được cập nhật mỗi 15 giây hoặc khi bấm cập nhật.

“Giao thành công” không phải “GHN đã chuyển tiền COD về shop”. Chỉ khi API chi tiết xác nhận chuyển COD, có ngày chuyển và khớp chính xác số tiền, ReLoop ghi bút toán `GHN_STAGING_COD`. Bút toán này không đại diện tiền thật đã về tài khoản ngân hàng.

## Kiểm thử

```powershell
docker compose exec -T app php artisan test --filter="GhnStagingShippingTest|CarrierShippingTest|VoucherWalletCheckoutTest|CheckoutWorkflowTest|OrderCancellationTest|SepayWebhookTest"
npm run typecheck
npm run next:build
npm run test:ghn
```

PHP tests dùng SQLite riêng, HTTP giả lập và token giả. Browser test GHN dùng API staging thật: danh mục, preview, tạo một vận đơn có dấu thử nghiệm, in, đồng bộ rồi hủy. Nó chọn COD, không chuyển khoản. Chỉ tạo/xóa tài khoản và thiết bị được gắn nhãn; nếu kết quả tạo/hủy chưa rõ thì giữ mã tham chiếu để kiểm tra, không xóa mất dấu vết.

Để kiểm tra chính GHN gửi webhook, chạy `$env:REQUIRE_GHN_WEBHOOK='1'` rồi `npm run test:ghn` trong PowerShell. Bài test đợi tối đa 120 giây và chỉ chấp nhận marker được backend lưu sau khi xác thực header và đối chiếu API GHN; thao tác đồng bộ thủ công không tạo marker này. `webhook_received_at` là dấu nhận tạm lưu 24 giờ, không lưu header hoặc payload khách hàng.

Xác minh thực tế lúc 15:28 ngày 01/11/2026 (Asia/Bangkok): webhook GHN staging đã đi qua tunnel HTTPS và được ReLoop xác thực, xử lý thành công. Vận đơn kiểm thử đã được GHN xác nhận hủy và fixture đã dọn. Không tự gửi callback giả qua tunnel, không chuyển khoản hoặc gọi shipper production.

MySQL ReLoop có thể dùng `DB_FORWARD_PORT=3307` khi cổng host 3306 bị dự án khác chiếm; trong Docker vẫn dùng `db:3306`.

## Tài liệu chính thức

- [Môi trường và tổng quan GHN](https://developer.ghn.vn/vi/docs/getting-started/overview)
- [Lấy token, tách staging/production](https://developer.ghn.vn/vi/docs/token/get-token)
- [Danh sách kho](https://developer.ghn.vn/vi/docs/shop/get-shop)
- [Tỉnh/thành mới](https://developer.ghn.vn/vi/docs/master-data/get-province-new), [phường/xã mới](https://developer.ghn.vn/vi/docs/master-data/get-ward-new)
- [Xem trước đơn](https://developer.ghn.vn/vi/docs/order/preview), [tạo đơn](https://developer.ghn.vn/vi/docs/order/create)
- [Tra theo mã shop](https://developer.ghn.vn/vi/docs/order/info-by-client-code), [chi tiết](https://developer.ghn.vn/vi/docs/order/info)
- [Hủy đơn](https://developer.ghn.vn/vi/docs/order/cancel), [in nhãn](https://developer.ghn.vn/vi/docs/order/print)
- [Webhook](https://developer.ghn.vn/vi/docs/webhook/callback-order-status), [trạng thái](https://developer.ghn.vn/vi/docs/master-data/order-status)
