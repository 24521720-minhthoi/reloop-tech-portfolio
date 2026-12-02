# Điều chỉnh báo giá thu mua

ReLoop giữ chat làm kênh giải thích kiểm định, bổ sung bằng chứng và trao đổi về giá. Giá dùng để chi trả đến từ báo giá chính thức được chủ thiết bị xác nhận. Tin nhắn trong chat không tạo quyết định bán hay khoản chi.

## Sử dụng

1. Nhân viên nhận máy, phân công và hoàn thành kiểm định ở `/operations/trade-in`. Báo giá đầu tiên vẫn được phát hành cùng kết quả kiểm định hiện hữu.
2. Khách xem giá và trao đổi tại `/trade-in/requests/[id]`. Liên kết **Trao đổi về kết quả kiểm định & báo giá** mở khung chat của hồ sơ.
3. Khi cần điều chỉnh, **admin** mở cùng hồ sơ vận hành, chọn **Điều chỉnh & phát hành báo giá mới**, nhập giá, lý do gửi khách, thời hạn phản hồi và xác nhận phát hành. Kỹ thuật viên xem lịch sử và giải thích kết quả, không có quyền phát hành điều chỉnh.
4. Hệ thống giữ nguyên số tiền của phiên bản cũ, đánh dấu `SUPERSEDED`, tạo phiên bản mới, lưu người phát hành/lý do/thời hạn, thêm mốc vào timeline và thông báo trong chat. Giá mới xuất hiện qua realtime; khi mất kết nối có tải lại định kỳ.
5. Khách xem lại và chọn **Đồng ý bán với giá …** hoặc **Từ chối & nhận lại máy**. Nếu form xác nhận cũ đang mở lúc báo giá đổi, form tự đóng và yêu cầu xem lại phiên bản mới.
6. Đồng ý tạo đúng một khoản chi với số tiền của phiên bản mới nhất. Từ chối đi vào luồng chuyển hoàn hiện hữu. Cả hai lựa chọn khóa điều chỉnh tiếp theo; vấn đề sau đó xử lý qua hỗ trợ/khiếu nại.

Hết hạn không đồng nghĩa đồng ý bán. Admin có thể phát hành lại báo giá đã hết hạn với giá cũ hoặc giá mới, nhưng vẫn phải có lý do, thời hạn và xác nhận của khách. Báo giá còn hạn giữ nguyên giá thì trả lời qua chat, không tạo thêm phiên bản vô nghĩa. Thời hạn mặc định 48 giờ, có thể chọn 24/48/72 giờ hoặc 7 ngày khi phát hành lại.

## Tính toàn vẹn

- Các thao tác phát hành, điều chỉnh và phản hồi cùng khóa dòng `trade_in_requests` trong giao dịch DB. Phiên bản tăng theo hồ sơ, ràng buộc unique `(request_id, revision_number)`.
- Mọi form điều chỉnh gửi `expected_valuation_id`; form phản hồi gửi `valuation_id`. Hai admin cùng mở một báo giá: người lưu sau phải tải phiên bản mới, không ghi đè thay đổi của người lưu trước.
- Đường dẫn phản hồi cũ bằng mã hồ sơ tiếp tục dùng được với báo giá đầu tiên. Với phiên bản từ 2 trở đi, phải gửi mã báo giá mới nhất; không âm thầm chấp nhận mức giá mà client chưa xem.
- API phát hành ban đầu không được dùng để bỏ qua quyền điều chỉnh hay phát hành thêm giá sau khi khách đã chốt. Chỉ chủ thiết bị được xác nhận bán.
- Đối soát khoản chi kiểm tra báo giá đã chấp nhận, đúng phiên bản mới nhất và số tiền trùng khớp trước khi ghi nhận thanh toán/nhập kho.
- `TradeInQuoteUpdated` chỉ phát ID hồ sơ lên private channel hiện có; client tải nội dung qua API xác thực lại quyền. Lịch sử chỉ chủ hồ sơ, admin và kỹ thuật viên phụ trách xem được.

## API và migration

```text
GET  /api/trade-in-quotes/{request_id}
POST /api/admin/trade-in/{request_id}/quotes
     expected_valuation_id, final_price, reason, valid_hours, confirmed
POST /api/v1/trade-in/{request_id}/respond
     valuation_id, decision, [thông tin nhận lại máy khi từ chối]
```

`GET /api/v1/trade-in/{request_id}` trả `final_offer` mới nhất cùng `quote_history`. Mỗi phiên bản có ID, số phiên bản, giá, trạng thái, thời hạn, người phát hành và lý do.

Migration `2026_10_28_000000_version_trade_in_quotes` bổ sung metadata vào `valuations` và đánh số báo giá có sẵn theo thời điểm tạo. Migration giữ nguyên số tiền và quyết định cũ. Chạy `docker compose exec -T app php artisan migrate` trước khi chạy bản frontend mới.

## Kiểm chứng

`tests/Feature/TradeInQuoteRevisionTest.php` kiểm tra lịch sử/actor, quyền admin, bảo vệ các API cũ, gửi lại, hết hạn, trả lại máy, riêng tư, chat không tự chốt và khoản chi sai số tiền.

`npm run test:realtime` dùng hồ sơ local riêng, kiểm tra admin điều chỉnh từ giao diện, khách nhận giá mới qua Reverb, form xác nhận cũ đóng, lịch sử còn nguyên và xác nhận mới tạo duy nhất khoản chi đúng tiền. Kiểm tra bố cục ở 320/390px; ảnh nằm ở `storage/logs/reloop-quote-customer.png` và `storage/logs/reloop-quote-mobile.png`. Bài kiểm tra tự dọn dữ liệu/tài khoản/token đã tạo.

## Liên hệ quy trình KEH

KEH công bố giá sơ bộ, kiểm định để xác định đề nghị cuối và lựa chọn chấp nhận hoặc nhận lại thiết bị; khách liên hệ bộ phận Purchasing Support khi cần trao đổi. Nguồn: [How to Sell](https://kehcamera.happyfox.com/kb/article/3-how-to-sell/), [FAQ KEH](https://www.keh.com/faq).

Chat trực tiếp với KTV và lịch sử/phát hành phiên bản nói trên là thiết kế riêng của ReLoop. Các tài liệu công khai đã xem không xác nhận KEH có form cho khách tự nhập giá thương lượng.
