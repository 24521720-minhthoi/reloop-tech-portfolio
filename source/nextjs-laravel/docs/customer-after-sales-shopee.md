# Hủy đơn, trả hàng và hoàn tiền khách mua ReLoop

Cập nhật 01/11/2026. Đây là quy trình của ReLoop tham khảo cách phân luồng của Shopee, không sử dụng API Shopee và không sao chép điều kiện của SPX sang GHN.

## Căn cứ tham khảo

- [Shopee: Hủy đơn](https://shopee.vn/blog/cach-huy-don-tren-shopee/): yêu cầu hủy khi vận chuyển phụ thuộc điều kiện và kết quả từ hãng, chưa đồng nghĩa đã hủy thành công.
- [Shopee: Quy trình trả hàng/hoàn tiền](https://help.shopee.vn/portal/4/article/190242): xét bằng chứng, có phương án hoàn tiền không trả hàng hoặc trả hàng rồi hoàn tiền; yêu cầu bàn giao hàng trong thời hạn được thông báo.
- [Shopee: Theo dõi tiền hoàn](https://help.shopee.vn/portal/4/article/189473): tách số tiền, kênh nhận và tiến trình hoàn. Thời gian của Shopee không phải cam kết của ReLoop.
- [GHN staging: Tạo đơn](https://developer.ghn.dev/vi/docs/order/create), [hủy](https://developer.ghn.dev/vi/docs/order/cancel), [chuyển hoàn trong mạng lưới](https://developer.ghn.dev/vi/docs/order/return). Tạo kiện mới khách → kho dùng API tạo đơn với người gửi là khách. API chuyển hoàn dùng cho kiện giao chưa hoàn tất đang nằm trong mạng lưới GHN; hai thao tác này khác nhau.

## Chính sách ReLoop được thực thi

- Đơn chưa thanh toán: hủy ngay khi đủ điều kiện. Đơn đã trả tiền hoặc đã có vận đơn: yêu cầu xét duyệt. Đã nhận hàng dùng trả hàng, không dùng hủy.
- Yêu cầu trả hàng trong **15 ngày sau giao thành công**, không mở chỉ vì đã thanh toán. Dùng mốc sự kiện giao trong fulfillment; hồ sơ cũ thiếu sự kiện dùng ngày tạo fulfillment đã giao, hoặc ngày tạo đơn mang trạng thái giao/hoàn tất. Không dùng `updated_at` để tự kéo dài hạn.
- Đơn chưa nhận nhưng đã bàn giao vận chuyển có thể báo **Chưa nhận hàng**, đề nghị hoàn tiền không trả hàng. Admin phải đối soát việc không tiếp tục giao và nhập mã xác nhận hãng; vận đơn tích hợp còn khả năng giao sẽ chặn duyệt hoàn.
- Dự kiến phản hồi hồ sơ mới sau 3 ngày lịch, hiển thị trên hồ sơ; đây không phải tự động duyệt. Có thể yêu cầu bổ sung bằng chứng.
- Được duyệt trả hàng: bàn giao trong **6 ngày**. Quá hạn chặn xác nhận địa chỉ/báo phí/tạo vận đơn mới, hướng khách liên hệ hỗ trợ. Admin có thể gia hạn thêm 6 ngày kèm lý do; không tự đóng hồ sơ khi hãng chưa lấy hàng. Vận đơn đã tạo vẫn tiếp tục được đồng bộ.
- Mỗi thiết bị chỉ có một hồ sơ chưa đóng hoặc đã hoàn tiền. Hồ sơ hủy và trả hàng không được xử lý song song.

Các thời hạn cấu hình ở `config/after_sales.php`; nội dung giao diện và nguồn tri thức chatbot hiện dùng chính sách 15/6 ngày. Hồ sơ cũ có `ship_by=NULL` không bị tự đặt hạn hồi tố; admin dùng chức năng gia hạn khi cần quy định hạn bàn giao cụ thể.

## Thao tác cho khách và quản trị

1. Khách vào `/orders`, chọn thiết bị đủ điều kiện → **Yêu cầu trả hàng / hoàn tiền**. Nhập lý do, mô tả, tối đa 5 ảnh/video ban đầu, 10 MB/tệp. Bằng chứng lưu riêng tư, chỉ chủ hồ sơ và admin được tải.
2. Admin vào `/admin/returns`, mở hồ sơ: duyệt trả hàng, hoàn không cần gửi trả hoặc từ chối có giải thích. Khi đang yêu cầu bổ sung bằng chứng thì chưa được kết luận. Khách có thể bổ sung tối đa 5 tệp/lần, toàn hồ sơ tối đa 10 tệp.
3. Nếu trả hàng: khách xác nhận địa chỉ tỉnh/thành + phường/xã từ danh mục GHN. Backend kiểm tra cả mã và tên, khóa phiên bản địa chỉ. Admin cân đo, tính cước, kiểm tra báo phí còn hạn 10 phút rồi tạo vận đơn staging riêng.
4. Có thể tự gửi theo hướng dẫn ReLoop: khách nhập hãng và mã vận đơn thực tế. Đây là luồng đối chiếu thủ công, không giả danh đã tạo vận đơn GHN. Không nhận mã ReLoop làm bằng chứng hãng đã lấy kiện.
5. GHN lấy kiện → `IN_TRANSIT`; GHN giao kiện đến kho → `WAREHOUSE_ARRIVED`. Kho xác nhận nhận kiện → `RECEIVED`, nhập biên bản serial/IMEI, phụ kiện, tình trạng. Nếu đã lưu định danh máy thì kết luận đạt phải khớp một serial/IMEI đó. Chưa đạt chuyển `INSPECTION_REVIEW`, chờ đối soát/bổ sung bằng chứng, không tự hoàn tiền.
6. Kết luận đạt → `REFUND_PENDING`. Tài khoản nhận tiền và tiến trình hoàn nằm trong chính hồ sơ. Nếu không cần trả hàng, bước này bắt đầu sau quyết định duyệt.
7. Khách nhập ngân hàng, số tài khoản và tên chủ tài khoản. Admin khóa phiên bản người nhận và số tiền → tạo VietQR → chuyển tiền thực tế bằng ứng dụng ngân hàng → nhập mã giao dịch và xác nhận đối soát. Phần ví được hoàn đúng nguồn đã dùng, cùng giao dịch DB hoàn tất hồ sơ.

Máy nhận lại vẫn giữ listing ở `SOLD`, chưa hiện bán trên cửa hàng. Sau hoàn tiền của hồ sơ có trả hàng, máy thuộc công ty và ở `PENDING_INSPECTION`; cần kiểm định/niêm yết lại qua vận hành. Hoàn tiền không yêu cầu trả máy không thay đổi quyền sở hữu máy của khách. Khi kiểm tra không đạt, máy giữ tại kho để xử lý khiếu nại và thống nhất cách giao lại, không tự tạo vận đơn mới.

Khách có thể hủy yêu cầu trước khi bàn giao nếu không có vận đơn hãng đang hoạt động. Đã tạo vận đơn phải được GHN xác nhận hủy trước. Đã khai báo kiện tự gửi thì cần nhân viên xác minh thay vì cho khách tự đóng hồ sơ.

## Tiền được hoàn thế nào

- Giá thiết bị lấy từ snapshot dòng đơn, không lấy giá niêm yết hiện tại hoặc số tiền trình duyệt gửi lên.
- Tách phần Ví ReLoop đã dùng theo từng thiết bị; hoàn qua sổ ví có khóa giao dịch và mã thao tác duy nhất.
- Trả hàng được duyệt: hoàn phần tiền hàng + phần cước giao ban đầu thực trả được phân bổ theo giá từng dòng. Tổng phân bổ bảo toàn từng đồng, không hoàn lại phần cước đã được voucher giảm. Hoàn không gửi trả mặc định hoàn giá trị thiết bị, không cộng cước ban đầu; riêng lý do chưa nhận hàng có phần cước được phân bổ.
- ReLoop chịu cước GHN gửi trả được duyệt trong bản đồ án, COD=0. Cước này không bị trừ vào tiền hoàn của khách.
- Hủy toàn bộ đơn đã trả tiền: phần ngân hàng là tổng còn phải trả sau ví/voucher của đơn; phần ví được cộng lại nếu chưa hoàn trước đó. Đơn COD chưa thu tiền không phát sinh hoàn tiền ngân hàng.
- Chuẩn bị và hoàn tất đều kiểm tra tiền đã xác minh thu còn lại. Đơn COD mới chỉ giao thành công mà chưa đối soát thu tiền không thể tạo QR hoàn một khoản chưa xác minh.
- Tài khoản được mã hóa trong DB; API thông thường chỉ hiện số cuối. Chỉ admin đang xử lý được xem đầy đủ tài khoản và QR. Khách không thể đổi người nhận trong lúc khóa; người xử lý chỉ mở lại khi xác nhận chưa chuyển tiền và không còn giao dịch chưa rõ kết quả.
- Mã ngân hàng không dùng lại giữa các hồ sơ hoàn mới và được đối chiếu với lịch sử hoàn/chi trả cũ. Lặp xác nhận cùng phiên và mã trả lại kết quả đã có, không cộng ví lần nữa. Endpoint xác nhận hoàn cũ bị chặn nếu không đi qua hồ sơ hoàn mới.

**Không có API tự chuyển tiền ngân hàng trong thay đổi này.** SePay Live nhận và đối soát tiền vào vẫn giữ nguyên. QR chỉ hướng dẫn giao dịch của admin; bấm tạo QR hoặc nhận webhook GHN không tự xác nhận đã hoàn tiền. Nhập mã giao dịch là xác nhận của nhân viên, không phải xác minh tự động từ ngân hàng. Chưa có cam kết thời gian tiền đến tài khoản bên ngoài.

## Hủy đơn khi đang vận chuyển

- Chưa lấy hàng: admin hủy vận đơn ở chi tiết đơn và đồng bộ GHN; sau đó xét duyệt hủy đơn ReLoop.
- Đã vào mạng lưới: khi có yêu cầu hủy/chưa nhận hàng đang chờ, admin có thể **Yêu cầu GHN chuyển hoàn**. Backend chỉ gọi staging, kiểm tra `result` đúng mã vận đơn; HTTP 200 không phải kết quả thành công của từng kiện. GHN chỉ chấp nhận một số trạng thái như lưu kho/giao thất bại/chờ trả; đang giao có thể cần hãng hỗ trợ.
- Kết quả chưa chắc chắn: giữ `RETURN_REQUESTED`, không tự gửi lại hay cho từ chối hồ sơ khi hãng đang xử lý. Đồng bộ hoặc liên hệ hãng để đối soát. Trạng thái chuyển hoàn/hoàn về được xác minh qua API mới xóa cờ đang chờ.
- ReLoop chờ hãng xác nhận hủy/hoàn trước khi duyệt hủy. Hàng đã bàn giao giữ nguyên tồn kho đến khi có biên nhận kho và kiểm tra đúng thiết bị. Tiền ngân hàng chờ đủ điều kiện nhận hàng và đối soát riêng.

## Webhook, email và môi trường

Dùng lại `/api/webhooks/shipping/ghn-staging` và secret hiện có; **không cần tạo webhook thứ hai**. Vận đơn RMA dùng tham chiếu `RLTRMA-…`, FK `order_return_id` và mã GHN riêng, không ghi đè vận đơn bán hoặc C2B. Hủy rồi tạo lại tăng số lần và giữ lịch sử. Mất phản hồi tạo đơn giữ `UNCERTAIN`, đồng bộ theo tham chiếu; không tự tạo lại.

Webhook kiểm tra secret, kho và mã, rồi tra API GHN thay vì tin trạng thái/COD trong payload. RMA bắt buộc COD=0. Callback cũ/trùng không đẩy lùi trạng thái, không phát sinh thanh toán. Job GHN mỗi 2 phút đồng bộ cả ba loại vận đơn hiện có.

Mỗi sự kiện hồ sơ có thông báo email lưu trong `after_sales_notifications`. Gửi qua mail transport đã cấu hình, không chứa thông tin tài khoản đầy đủ. Mail lỗi không rollback giao dịch; job `after-sales:retry-mail` thử lại nhóm đang chờ/lỗi mỗi 5 phút. Log/array được ghi `PREVIEW`, không gọi là đã gửi đến hộp thư. Với cấu hình local hiện tại xem tại Mailpit `http://localhost:8025`; nhận thư thật cần SMTP tương ứng. Giao diện tải tiến trình mỗi 15 giây khi tab hiển thị.

GHN staging không gọi shipper thật. SePay Live và chuyển khoản bằng QR ngân hàng vẫn có thể liên quan tiền thật; không xem staging vận chuyển là sandbox ngân hàng.

## Kiểm chứng

```powershell
docker compose exec -T app php artisan migrate
docker compose exec -T app php artisan test --filter='CustomerAfterSalesTest|OrderReturnWorkflowTest|OrderCancellationTest|VoucherWalletCheckoutTest|CommunitySupportTest|GhnStagingShippingTest|C2BGhnShippingTest|CarrierShippingTest|AssistantChatTest|CheckoutWorkflowTest|AdminWorkspaceTest'
npm run test:after-sales
npm run test:cancellation
npm run test:frontend
npm run typecheck
npm run next:build
```

Nhóm backend: **107 bài, 1.137 assertions đạt**. PHP dùng SQLite riêng và HTTP fake, kiểm tra cả kiểm định kho/định danh, chia tiền theo nguồn, cước sau voucher, quyền truy cập, callback giả/cũ/trùng, mất phản hồi và chống gửi lại/hoàn lại.

`test:after-sales` dùng Chrome, Next/Laravel/MySQL và **API GHN staging thật**: địa chỉ, preview, tạo/in nhãn, nhận webhook có xác thực qua tunnel và hủy có xác nhận. Trang khách/admin và QR được kiểm tra ở 320/390px. Hai đơn test có nhãn riêng, thanh toán giả lập bằng fixture, không chuyển ngân hàng. Việc GHN thực sự giao kiện và kho kiểm tra được xác minh bằng contract tests, không tuyên bố hãng đã vận chuyển vật lý trong bài browser.

Ảnh kiểm tra: `storage/logs/reloop-rma-ghn.png`, `storage/logs/reloop-refund-bank.png`. Dữ liệu test chỉ dọn sau khi mọi vận đơn staging của fixture đã được xác nhận hủy. Helper không seed/reset hoặc thay đổi tài khoản thật. Bài browser hủy đơn dùng sandbox chỉ trong tiến trình CLI dựng fixture, không đổi `.env` hay cấu hình SePay Live của cửa hàng đang chạy.

Kiểm tra cuối sau khi khởi động lại Docker/tunnel: `test:after-sales` tiếp tục nhận callback xác thực từ GHN staging và dọn vận đơn có xác nhận hủy; `test:cancellation` và `test:frontend` đều đạt. Frontend production được khởi động lại tại HTTP cổng 3000.
