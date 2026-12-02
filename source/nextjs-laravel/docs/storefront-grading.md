# Phân hạng và tên sản phẩm trên cửa hàng

## Hệ thống nhãn dùng chung

| Mã | Nhãn | Nhãn tình trạng nguồn tương ứng |
|---|---|---|
| `GRADE_A_PLUS` | Như mới | Like New, Như Mới |
| `GRADE_A` | Cũ đẹp | Cũ Đẹp |
| `GRADE_B` | Trầy xước | Cũ Trầy Xước |
| `GRADE_C` | Xước cấn | Cũ Xước Cấn |

`GradingPolicy` là nơi định nghĩa nhãn và mô tả. Trang `/grading` gọi API công khai `/api/catalog/grading`; danh sách sản phẩm, chi tiết, nhóm lựa chọn, so sánh, giỏ hàng và policy của kỹ thuật viên cùng lấy nhãn này. Tên tiếng Việt được ưu tiên theo cách gọi thị trường Việt Nam; A+/A/B/C là mã nội bộ. Không gọi đây là chứng nhận TCVN/QCVN hoặc tự coi 99% là một kết quả đo ngoại hình/pin.

Với snapshot nguồn chưa có grade, `Listing` và `PassportVersion` suy ra hạng ngoại hình từ nhãn tình trạng đã công bố. Nhãn chung “Cũ” không đủ để suy ra A/B/C; khi đó hiển thị “Đã qua sử dụng”. Hạng đã được ghi nhận chính thức trong snapshot không bị ghi đè bởi nhãn nguồn.

## Giao diện và hồ sơ

- Bỏ hậu tố Demo/Mẫu test khỏi tên hiển thị, đoạn thông báo thử nghiệm và lời mô tả thử nghiệm ở luồng mua sắm. Metadata nguồn vẫn được giữ nội bộ để truy vết.
- Lựa chọn cùng model được nhóm theo A+ → A → B → C; trong nhóm sắp giá tăng dần, giữ thông tin bộ nhớ/màu, không tự tạo biến thể hoặc đánh dấu hàng hết là còn.
- Hồ sơ sản phẩm nguồn có phần ngoại hình đã ghi nhận; pin/chức năng/phụ kiện chỉ hiển thị thông tin đã được công bố. Không chuyển phần chưa biết thành kiểm tra đạt.
- Hạng ngoại hình từ nguồn không chuyển trạng thái passport thành VERIFIED, không tạo serial/IMEI hoặc đánh giá 5 sao của người mua.
- Tiêu chuẩn kiểm định chi tiết và kết quả kiểm tra thực vẫn là dữ liệu riêng; nhận xét của khách hàng vẫn theo đơn đã nhận và kiểm duyệt hiện có.

## Lịch sử và dữ liệu hiện có

Không cần import lại CSV. Lớp hiển thị áp dụng ngay cho listing hiện có; snapshot, order item và CSV gốc được giữ nguyên. Tên sản phẩm của order item được làm sạch khi hiển thị, không sửa tên nguyên bản trong database. Đơn mới chụp lại tên và hạng đang hiển thị của listing vào snapshot lúc đặt hàng.

Các sản phẩm được tạo mới từ catalog lưu ngay tên chuẩn và hạng tương ứng, đồng thời vẫn giữ `grading_basis=SOURCE_APPEARANCE` và nguồn gốc dữ liệu nội bộ.

## Phù hợp thị trường Việt Nam

Yêu cầu đã làm rõ là dùng cách gọi phù hợp thị trường Việt Nam. Nhãn giao diện ưu tiên Như mới / Cũ đẹp / Trầy xước / Xước cấn; không giới thiệu A+/A/B/C hay 99% là tiêu chuẩn quốc gia.

Nguồn tham khảo cách gọi: [CellphoneS hàng cũ](https://cellphones.com.vn/hang-cu.html). Về ý nghĩa nhãn 99% và việc tiêu chí thay đổi theo bên bán, xem [FPT Shop giải thích điện thoại cũ 99%](https://fptshop.com.vn/tin-tuc/danh-gia/dien-thoai-cu-99-la-gi-206776). Không quy đổi nhãn ngoại hình thành phần trăm sức khỏe pin.

## Nội dung chia sẻ ở trang chủ

Ở bản local, khi chưa có đánh giá người mua được duyệt, trang chủ dùng bộ 8 nhận xét hư cấu phục vụ trình bày đồ án, với tên nhân vật, ngày và 4–5 sao. Nội dung tách khỏi database đánh giá, không có nhãn xác minh mua hàng và không tạo giao dịch. Xem [cấu hình, phạm vi và kiểm tra](review-showcase.md).

Khi API highlights trả đánh giá người mua được duyệt, khu vực ưu tiên đúng nội dung, tên, số sao và tổng điểm của API. Nhãn Đã mua hàng phụ thuộc `verified_purchase`, không được gán cho nội dung hư cấu. Không cộng điểm hoặc số lượng của hai bộ dữ liệu.

Kiểm tra: `CatalogPresentationTest`, `CatalogImportTest`, các bài kiểm thử checkout/kiểm định/đánh giá liên quan và `npm run test:catalog-import` (gồm so sánh nhãn trên trang sản phẩm với trang phân hạng, nhóm lựa chọn và gallery).
