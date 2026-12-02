# Kiểm tra dữ liệu CellphoneS v2 — 02/11/2026

## Kết luận

**Bản v2 đủ điều kiện làm đầu vào cho importer staging của ReLoop. Không cần crawl lại cả lô.** Các sửa RAM/SSD có căn cứ, dữ liệu nguồn được giữ nguyên và các trường chưa biết được để trống đúng cách. Trước khi hiển thị mô tả hoặc dùng cho RAG, cần lọc thêm một số đoạn còn lẫn gợi ý mua khác biến thể và nhãn tình trạng không khớp.

Đã kiểm tra trực tiếp bốn file trong `D:/reloop-tech/v2/`; chúng giống hệt các file tương ứng bên crawler. Không sửa các file này và không import database.

- CSV: [products-reloop-500-v2.csv](../../v2/products-reloop-500-v2.csv).
- SHA-256 v2: `fb245f73d24a2df3afa8c8ca75275f5adf652917fa5f452324ac53eb7c072e05`.
- SHA-256 v1 vẫn là `9de30e1aa8e65d195727e63aff1bfc912783027e664c7cda8a0728c622b59f8f`.
- [Số liệu kiểm tra độc lập](crawl-v2-audit-2026-11-02.json).
- [Các mô tả cần lọc thêm](crawl-v2-description-review.csv).

## Kết quả đối chiếu

| Hạng mục | Kết quả kiểm tra |
|---|---|
| Định dạng | 500 dòng, 28 cột đúng template, UTF-8 BOM, CSV và JSON đọc được |
| Trường bắt buộc | Đủ; giá VND nguyên dương, ngày có múi giờ |
| Khóa nguồn | 500 khóa duy nhất; 465 native variant ID không lặp |
| Thay đổi so với v1 | 117 ô thuộc 116 dòng; chỉ thay `description_text`, `storage_gb`, `ram_gb` |
| SSD | 26 ô bổ sung, khớp dung lượng lắp sẵn trong cấu hình nguồn; không lấy dung lượng nâng cấp tối đa |
| RAM | Surface dòng CSV 185 và 190 bổ sung 8 GB, có trong tên nguồn |
| Mô tả | Bổ sung 88 ô trống, xóa mô tả quảng cáo cũ ở dòng 42; tổng 88 dòng có mô tả |
| Bằng chứng mô tả | 164 đoạn đều có trong đúng vùng nội dung sản phẩm của HTML cache; không thấy đoạn được sinh thêm |
| HTML | 500 hash và thời điểm cache khớp metadata và CSV |
| Các cột còn lại | Giữ nguyên tên/model, URL, ID, giá, ảnh, cấu hình gốc, tình trạng và khả dụng nguồn |
| Dung lượng nhỏ | Cả 9 Nokia vẫn là 0.125 GB; không làm tròn thành 0 hoặc 1 |
| Khả dụng | Vẫn 284 `IN_STOCK`, 216 `OUT_OF_STOCK` |
| Báo cáo trường chưa biết | 3.864 dòng cảnh báo trường thiếu, khớp từng dòng/cột CSV; không phải 3.864 sản phẩm lỗi |
| Báo cáo cần xem lại | 12 cảnh báo trên 11 bản ghi: 2 bản ghi bất nhất nguồn và 9 Nokia cần schema bảo toàn dung lượng |

Có 5 đoạn khác chỉ số thứ tự giữa Chromium và libxml2 do xử lý HTML; nội dung nguyên văn vẫn tìm được trong cùng selector của sản phẩm. Không coi đó là mất bằng chứng.

## Các điểm còn cần xử lý

### Mô tả lấy đúng nguồn nhưng chưa hoàn toàn phù hợp để hiển thị

| Dòng CSV | Vấn đề | Cách xử lý trước khi công khai |
|---|---|---|
| 176 | Máy iPhone 12 Pro Max 128GB nhưng toàn bộ mô tả hướng khách sang bản 256GB | Bỏ đoạn này; giữ mô tả trống nếu không có nội dung đúng máy |
| 192 | Đoạn cuối iPhone 15 Pro có khẳng định hiệu suất máy cũ và câu gợi ý lựa chọn khác | Bỏ đoạn cuối, giữ phần thông số phù hợp; không dùng lời quảng cáo làm chứng cứ kiểm định |
| 477 | Máy iPhone 16e Cũ Xước Cấn nhưng hai đoạn ghi “cũ đẹp”, đoạn cuối hướng sang bản 256GB đã kích hoạt | Loại các đoạn nhãn tình trạng không khớp và gợi ý biến thể khác |
| 485 | Máy iPhone 16e Cũ Trầy Xước nhưng có cùng các đoạn “cũ đẹp” và gợi ý 256GB | Xử lý như dòng 477 |
| 58 | Đoạn cuối giới thiệu bảng giá theo tháng nhưng không có bảng đi kèm | Bỏ đoạn giới thiệu bảng giá; giữ mô tả cấu hình phù hợp |

Đây là vấn đề chọn nội dung, không phải lỗi nguồn gốc hay cấu trúc CSV. Có thể xử lý trong bước làm sạch/import hoặc biên tập nội dung; không cần crawl lại 500 trang. Giữ nguyên văn nguồn ở staging để truy vết, chỉ xuất bản bản mô tả đã được duyệt. Một vài câu mang tính quảng cáo như “hàng đầu thế giới” cũng nên được biên tập khi xuất bản.

### Trường trống và bất nhất đã được giữ đúng

- 412 mô tả còn trống là chấp nhận được ở staging; không cần bịa nội dung để đạt tỷ lệ điền 100%. Giao diện có thể dùng bảng cấu hình đã có và nhãn “Chưa bổ sung mô tả”.
- 72 dòng thiếu bộ nhớ gồm 70 máy ảnh, 1 điện thoại và 1 laptop. Máy ảnh không bắt buộc có SSD/RAM như laptop.
- Dòng 19 vẫn chưa xác định được SSD, tên nguồn ghép Zenbook/ROG Zephyrus. Giữ hàng chờ kiểm tra trước khi xuất bản cấu hình chính xác.
- Dòng 8 vẫn có khác biệt tên 11.5 inch và bảng màn hình 11 inch. Chưa tự chọn giá trị thay thế.
- Bảo hành, phụ kiện, khuyết điểm từng chiếc, sức khỏe pin, cân nặng và kích thước vẫn chưa được xác định. Không chuyển giá trị trống thành cam kết ReLoop.

## Bước tiếp theo ở ReLoop

1. Dùng CSV v2 làm dữ liệu nguồn, lưu hash và khóa nguồn khi tiếp nhận; import lại cập nhật đúng bản ghi thay vì nhân bản.
2. Xây dựng vùng staging và màn hình/xuất báo cáo xem trước. Giữ riêng dữ liệu nguyên nguồn, dữ liệu chuẩn hóa, các cảnh báo và mô tả đã biên tập.
3. Bảo toàn trường chưa biết và 0.125 GB. Schema `specifications` hiện là integer không null, nên chưa được ép nguyên CSV vào bảng này.
4. Giữ 2 bản ghi bất nhất ở hàng chờ xem lại. Chín Nokia là trường hợp tương thích schema, không phải mặc định dữ liệu crawl sai.
5. Giữ phân biệt catalog nguồn, máy demo phục vụ thử checkout và máy thực đã nhập kho/kiểm định. Khả dụng tại CellphoneS không phải tồn kho ReLoop.
6. Với chatbot, ưu tiên thông số có cấu trúc và mô tả đã duyệt; không dùng đoạn gợi ý biến thể khác hoặc nhãn tình trạng nguồn như kết quả kiểm định của ReLoop.

## Giới hạn kiểm tra

Không gọi mạng, không xác nhận lại giá/tồn hiện tại và không xem trực quan toàn bộ ảnh. Đối chiếu nguồn gốc nội dung không đồng nghĩa xác nhận mọi thông số kỹ thuật do website nguồn công bố. Không chạy lại bộ kiểm thử C#; con số 79 kiểm thử là thông tin trong báo cáo của crawler. Các kiểm tra độc lập của lần này được ghi riêng trong JSON audit ở trên.
