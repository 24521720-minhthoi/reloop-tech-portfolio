# Chọn máy, tư vấn, kiến thức và thưởng ReLoop

Đọc/tham khảo ngày 28/10/2026: [KEH Grading](https://www.keh.com/shop/grading-system), [KEH Expert Advice](https://www.keh.com/expert-advice/), [Shopee Game của Shop](https://help.shopee.vn/portal/4/article/79146) và [Shopee Xu](https://help.shopee.vn/portal/4/article/79109). ReLoop dùng ý tưởng minh bạch tình trạng, tư vấn trước mua và học nhận thưởng; không sao chép nội dung, cam kết, số hotline, tỷ lệ thưởng hoặc nhận diện KEH/Shopee. Phần thưởng/màu/phí là lựa chọn riêng của ReLoop.

## Các trang và chức năng

| Trang | Chức năng |
|---|---|
| `/products/{id}` | Chọn từng máy cùng model, hạng/giá riêng, phụ kiện nếu đã công bố; thêm so sánh; tra cứu hồ sơ có nguồn; liên hệ nhân viên; gợi ý cùng danh mục/khoảng giá |
| `/grading` | Giải thích hạng ReLoop, tách ngoại hình khỏi pin, linh kiện, lỗi và phụ kiện |
| `/compare` | Tối đa ba máy, mã listing riêng; giá/model/bộ nhớ/RAM/màu/checklist; chưa công bố hiển thị rõ |
| `/buying-guide` | Chọn loại máy, ngân sách VND, nhu cầu; lọc hàng thật đang bán và hướng dẫn kiểm tra phù hợp nhu cầu |
| `/cart` | Gợi ý ngoài các máy đã có trong giỏ và khung trợ giúp |
| `/advice` | Thư viện bài viết Việt Nam, lọc chủ đề/từ khóa, thời gian đọc, ngày cập nhật và nguồn |
| `/admin/articles` | Admin soạn/sửa/lưu nháp/xuất bản/ẩn bằng bỏ xuất bản; văn bản thuần được escape, không chạy HTML tùy ý |
| `/help/chat` | Khách mở tư vấn theo listing hoặc nhu cầu chung, gửi/đọc lịch sử với nhân viên |
| `/admin/advice`, `/operations/advice` | Admin/inspector tiếp nhận, phản hồi, kết thúc tư vấn |
| `/learn` | Quiz kiến thức, vòng quay, phần thưởng riêng, đổi voucher vào ví |

“Select Gear Grade” được chuyển thành **chọn tình trạng và chiếc máy**. Các hạng không có máy đang bán không được tạo giả. Mỗi listing tương ứng một thiết bị; không suy đoán phụ kiện tương thích hoặc gắn nhãn “khách khác đã mua” khi thiếu dữ liệu mua kèm. Không thêm thuê tháng/trả góp giả khi backend chưa có nghiệp vụ này.

Màu chung mới: trắng `#ffffff`, xanh mực `#10293a`, xanh nhạt `#eef6fa`, chữ phụ xanh đậm `#37596d`; cam đậm chỉ dùng làm điểm nhấn hành động. Đã thay các thang neutral và nền hồng/cam nhạt trước đó, giữ Be Vietnam Pro tự lưu.

## Tư vấn với người thật

Hội thoại/tin nhắn lưu MySQL; kênh Reverb `private-advice.{id}` chỉ chủ hội thoại hoặc ADMIN/INSPECTOR được đọc. Event `AdviceUpdated` chỉ chứa ID, client lấy nội dung qua API có quyền truy cập. Tin nhắn có `client_key` chống gửi trùng. Có polling dự phòng 15 giây khi kết nối lỗi; hộp thư nhân viên cũng cập nhật định kỳ. Đóng phiên khóa cả API gửi và giao diện, vẫn giữ lịch sử. Không dùng “nhân viên online” khi chỉ biết socket đã kết nối.

Số điện thoại lấy từ **Quản trị → Cấu hình cửa hàng → support_phone**. Có số thật mới tạo liên kết `tel:`; không dùng hotline giả hoặc số của KEH. Cửa hàng chưa nhập số thì hướng khách tới tin nhắn. Khách chưa đăng nhập cần đăng nhập để lưu chat. Tư vấn trước mua tách khỏi chat kiểm định C2B và hồ sơ khiếu nại.

## Chatbot/RAG: trạng thái thật và cách triển khai

Hiện có hai phần:

- `PassportAssistantService`: câu trả lời theo quy tắc từ hồ sơ, không phải LLM. API cũ giới hạn staff, hồ sơ đang công khai hoặc chủ hồ sơ thu mua liên quan; không cho tài khoản bất kỳ đọc passport riêng chỉ vì biết UUID.
- `POST /catalog/listings/{id}/assistant`: tra cứu từ khóa tiếng Việt không dấu trên checklist của listing đang công khai và các đoạn bài **đã xuất bản**. Xếp theo từ khóa, lấy tối đa ba trích đoạn (tối đa 1.200 ký tự/đoạn), trả URL và phiên bản. Không tìm thấy thì nói thiếu dữ liệu. Mode `EVIDENCE_LOOKUP`; giao diện ghi rõ chưa dùng mô hình AI sinh câu trả lời. Bản nháp và hồ sơ không niêm yết không tham gia truy xuất công khai.

**Đây chưa phải RAG vector + LLM.** Không có cấu hình model/API hay vector index trong phiên bản này; không phát sinh chi phí gọi AI hoặc gửi hồ sơ khách ra dịch vụ khác. Tham khảo kiến trúc RAG từ [bài nghiên cứu gốc](https://arxiv.org/abs/2005.11401).

Để triển khai RAG đầy đủ cho dự án:

```mermaid
flowchart LR
  A[Bài được duyệt và Passport công khai] --> B[Chia đoạn, gắn nguồn và phiên bản]
  B --> C[Embedding và chỉ mục vector]
  D[Câu hỏi và phạm vi được phép đọc] --> E[Truy xuất kết hợp từ khóa và vector]
  C --> E
  E --> F[Model tạo câu trả lời từ nguồn đã chọn]
  F --> G[Kiểm tra dẫn nguồn, từ chối khi thiếu dữ liệu]
  G --> H[Hiển thị nguồn hoặc chuyển nhân viên]
```

Nên dùng worker cập nhật index khi xuất bản/ẩn bài hoặc thay phiên bản passport; xóa đoạn cũ khi nguồn bị ẩn. Chọn mô hình chạy local hoặc nhà cung cấp AI trước khi bật generation. Không đưa địa chỉ, thanh toán, chat riêng hoặc lịch sử chủ cũ vào index công khai. Tài liệu đưa vào prompt là dữ liệu tham khảo, không được coi là chỉ thị. Có bộ kiểm thử câu hỏi thiếu dữ liệu, dẫn nguồn, prompt injection và truy cập chéo trước khi phát hành. Tính giá thu mua vẫn là dịch vụ nghiệp vụ có kiểm định, không giao quyền chốt giá/thanh toán cho chatbot.

## Căn cứ giá sơ bộ đang dùng

`ValuationService::explainPreliminaryPrice` trả cả số tiền và bảng giải thích:

1. Có giá niêm yết ACTIVE cùng model: lấy **trung bình nội bộ × 70%** làm cơ sở. Công khai số mẫu và giá trung bình. Đây không phải bình quân giao dịch toàn thị trường.
2. Thiếu dữ liệu: dùng mốc mẫu theo hãng/model (Apple/iPhone 12 triệu, Samsung/Galaxy 10 triệu, nhánh tablet 9 triệu, khác 6,5 triệu; thứ tự nhánh Apple hiện áp dụng trước tablet). Đánh dấu `DEMO_FALLBACK`. Mẫu kiểm thử trong giá nội bộ cũng được đánh dấu `is_demo` theo tiêu đề.
3. Cộng bộ nhớ: 256GB +1 triệu, từ 512GB +2 triệu. Nhân hệ số ngoại hình (1 / 0,90 / 0,80 / 0,65), màn hình (1 / 0,93 / 0,80), pin (1 / 0,92 / 0,95); cộng phụ kiện (+300.000 / 0 / −200.000).
4. Làm tròn 50.000đ, sàn 1 triệu. Báo giá sơ bộ có hạn 48 giờ; sau kiểm định phát hành giá cuối để khách chủ động xác nhận.

Ví dụ: cơ sở nội bộ 6.000.000đ, 256GB +1 triệu, trầy nhẹ ×0,90, màn hình nguyên bản ×1, pin dưới 85% ×0,92, cáp đi kèm +0 → 5.796.000đ, làm tròn 5.800.000đ. Con số 70% và các hệ số là quy tắc đồ án, không phải tỷ lệ KEH hoặc giá thị trường được xác minh.

Màn báo giá có mục “Giá này được tính từ đâu?”. `preliminary_basis` lưu snapshot khi tạo yêu cầu để sau này đối chiếu, không tính lại lịch sử theo giá mới. Luồng API legacy còn cho nhập giá sơ bộ khi thiếu questionnaire được gắn nhãn `LEGACY_INPUT`, không được coi là mốc đã xác minh. Để thương mại hóa cần bảng giá chuẩn theo model/biến thể có ngày cập nhật, người duyệt và nguồn dữ liệu hợp lệ; chưa tích hợp thu thập giá thị trường tự động.

Đã bỏ checklist dự phòng tự suy ra pin 95–100%, màn hình zin hoặc camera đạt chỉ từ hạng. Thiếu dữ liệu trả `UNKNOWN`, nguyên bản chưa có chứng cứ trả `null`, không tự tạo ngày kiểm định. Ưu tiên checklist đã đóng băng trong snapshot; chỉ lấy kết quả kiểm định hoàn tất nếu cần đối chiếu nguồn.

## Trò chơi và sử dụng thưởng

Một bài/ngày/tài khoản theo `Asia/Ho_Chi_Minh`, chọn 5 trong ngân hàng câu hỏi. Server chỉ gửi đáp án/lời giải sau khi nộp; phải đủ 5 câu và đúng ít nhất 4. Kết quả bài đã nộp không sửa bằng retry. Một lượt quay có thưởng trong cùng ngày; không mua lượt, không nạp tiền để quay.

| Quà | Tỷ lệ |
|---|---:|
| Voucher phí giao hàng 5.000đ | 50% |
| Voucher phí giao hàng 10.000đ | 30% |
| Tín dụng ví ReLoop 10.000đ | 15% |
| Tín dụng ví ReLoop 20.000đ | 5% |

Server dùng `random_int`, khóa attempt/user và ngân sách theo ngày, mỗi attempt chỉ một reward. Trả lại reward cũ khi bấm/retry trùng. Ngân sách thử nghiệm 500.000đ/ngày; không đủ cho toàn bộ cơ cấu giải thì dừng trước lượt quay và không đổi tỷ lệ. Hiệu ứng SVG không quyết định giải. Cấu hình tại `config/learning.php`.

Voucher SHIPPING tồn tại 7 ngày, thuộc riêng người nhận. Áp một lần tại checkout cho đơn từ 500.000đ, giảm đúng phí giao hàng; không đụng đơn giá máy nên không làm sai số tiền hoàn từng thiết bị. Mức giảm bằng giá trị thấp hơn giữa mệnh giá voucher và phí giao hàng; không bắt khách đổi hình thức giao hàng khi mệnh giá lớn hơn phí ship. Server kiểm tra quyền, trạng thái và hạn; không tin giá trị giảm gửi từ client. Snapshot `shipping_discount` có trên đơn và email. Hủy được chấp thuận hoặc hết hạn thanh toán trả voucher còn hiệu lực; đơn đã nhận hàng không hoàn phần giảm phí thành tiền mặt.

Voucher chưa dùng có thể đổi **một lần** vào wallet ledger. Quà WALLET được cộng ngay; `learning_reward_id` unique chống cộng lặp, tách khỏi `dispute_id` của bồi thường. Voucher đã áp đơn không được đổi ví. Ví hiển thị nguồn quà kiến thức riêng; số dư là tín dụng nội bộ, **đã dùng được cho tiền hàng tại checkout, không tự rút ra ngân hàng**. Đây là chương trình thử nghiệm đồ án, không phải tiền mặt chuyển khoản tự động.

## Kiểm tra

`npm run typecheck`, `npm run next:build`, `npm run test:frontend`, `npm run test:checkout`, `npm run test:discovery`; `docker compose exec -T app php artisan test` dùng SQLite test riêng.

`test:discovery` dùng Chrome 19337, hai tài khoản test riêng, kiểm tra hạng/so sánh, thư viện, đăng bài, chat cập nhật trực tiếp/đóng phiên, quiz, quay idempotent, áp voucher/hủy/đổi ví và 320/390px. Tài khoản, dữ liệu và email gắn tag được dọn sau khi chạy. Không đụng tài khoản khách thật hoặc xóa cơ sở dữ liệu. Ảnh xem lại tại `storage/logs/reloop-advice-library.png`, `reloop-learning-desktop.png`, `reloop-learning-mobile.png`.
