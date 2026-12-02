# Kiểm tra lô 500 bản ghi CellphoneS — 02/11/2026

## Kết luận

**Đạt cấu trúc để tiếp nhận vào staging/catalog tham khảo. Chưa phù hợp để ghi trực tiếp thành 500 máy đang bán của ReLoop.** Không cần crawl lại toàn bộ; ưu tiên xử lý lại HTML đã lưu, chuẩn hóa và xem trước import.

Đã đọc trực tiếp CSV và đối chiếu độc lập 500 trang HTML trong batch, không chỉ dựa vào `report.md` của crawler. Chưa import database, chưa thay đổi CSV gốc hoặc bản sao trong ReLoop.

- CSV nguồn: `D:/crawlerlab3/exports/reloop/products-reloop-500.csv`.
- Batch: `D:/crawlerlab3/exports/reloop/batch500/20261101-223559-from20/`.
- Bản sao `D:/reloop-tech/products-reloop-500.csv` giống hệt nguồn.
- SHA-256: `9de30e1aa8e65d195727e63aff1bfc912783027e664c7cda8a0728c622b59f8f`.
- [Số liệu kiểm tra](crawl-audit-2026-11-02.json).
- [Danh sách dòng cần xem lại](crawl-review-issues-2026-11-02.csv). `csv_row` tính header là dòng 1; các cảnh báo không đồng nghĩa toàn bộ dòng bị loại. Một dòng có thể có nhiều cảnh báo.

## Các phần đã đạt

| Nội dung | Kết quả |
|---|---|
| Định dạng | CSV UTF-8 BOM, đúng 28 cột và thứ tự template; 500 bản ghi |
| Danh mục | 259 điện thoại, 80 laptop, 91 máy tính bảng, 70 máy ảnh |
| Hãng/model | 24 hãng; 296 cặp hãng/model sau so sánh không phân biệt hoa thường |
| Trường bắt buộc | Không trống trường bắt buộc theo hợp đồng dữ liệu |
| Khóa nguồn | Không trùng tổ hợp nguồn/sản phẩm/biến thể; không lặp 465 native variant ID |
| Giá | Số nguyên dương VND; không có giá bán lớn hơn giá gốc được điền |
| JSON | Cấu hình và kích thước là object; gallery là array, đọc được bằng JSON parser |
| Truy vết HTML | 500/500 khớp URL, thời gian và hash nội dung UTF-8 sau bỏ BOM với metadata cache |
| Tên và mã sản phẩm | 500/500 tên khớp H1; mã sản phẩm xuất hiện trong Product JSON-LD |
| Biến thể | 465/465 mã, màu và giá khớp biến thể đang chọn trong HTML lưu |
| Không có mã biến thể | 35 dòng không thấy native variant ID trong HTML; giá khớp khối giá chính hoặc Offer |
| Ảnh | 984 URL gallery khác nhau xuất hiện trong HTML, có log crawler HTTP 200 và kích thước ít nhất 300×300 |
| Metadata nhập | Toàn bộ `CRAWLED` / `STAGED` |

500 bản ghi không có nghĩa 500 model khác nhau hoặc 500 chiếc máy ReLoop sở hữu. Ví dụ hai dòng CSV 149 và 172 cùng tên MSI GF63 nhưng RAM lần lượt 16 GB và 8 GB: cần giữ riêng biến thể, không xóa chỉ vì trùng tên.

## Các điểm cần xử lý trước khi đưa lên giao diện

### 1. Khác kiểu dữ liệu với database ReLoop

9 dòng Nokia có `storage_gb=0.125`, tương ứng 128 MB theo quy ước 1024 MB/GB của crawler. Đây không tự động là dữ liệu crawl sai, nhưng `Specification` hiện cast RAM và bộ nhớ thành `integer`; migration hiện tại cũng yêu cầu hai cột này không null. Ép kiểu có thể làm 0.125 thành 0; gán dữ liệu thiếu thành 0 cũng sai.

Dòng CSV: **333, 335, 344, 347, 350, 353, 355, 358, 369**.

Importer/schema cần giữ dung lượng chính xác và hỗ trợ chưa biết/không áp dụng, chẳng hạn lưu số MB nguyên hoặc GB thập phân ở vùng staging. Nếu schema bán hàng chưa hỗ trợ, giữ nguyên trong `specs_json`, chưa map sang cột integer. Không làm tròn thành 1 GB.

197 dòng thiếu RAM và 98 dòng thiếu bộ nhớ; trong mỗi nhóm có 70 máy ảnh. Không bắt máy ảnh khai RAM/SSD như laptop, không tự điền 0 để qua validation.

### 2. 27 laptop thiếu dung lượng dù đã có trường ổ cứng

Ví dụ dòng 3, Dell DC15250: `storage_gb` trống nhưng `specs_json["Ổ cứng"]` có `512GB SSD M.2 PCIe NVMe Hỗ trợ SSD M.2 2280 tối đa 2TB`.

Normalizer hiện bỏ toàn bộ giá trị khi gặp “hỗ trợ”, “tối đa”, “mở rộng” hoặc nhiều dung lượng. Cách này tránh chọn nhầm dung lượng nâng cấp nhưng bỏ sót cấu hình đang lắp.

Cần tách dung lượng lắp sẵn khỏi phần hỗ trợ/nâng cấp và số hiệu khe M.2; chỉ điền khi phân biệt chắc chắn. Không chọn số lớn nhất hoặc số đầu tiên cho mọi chuỗi. Dòng 19 có chuỗi gồm cả 512 GB và 1 TB chưa xác định rõ, cần gắn cờ xem lại.

Hai laptop dòng **185 và 190** cũng chưa có `ram_gb` dù tên đã ghi `8GB`; cú pháp có dấu `/` khiến regex hiện tại bỏ sót. Nên hỗ trợ cú pháp này khi có đủ ngữ cảnh CPU/RAM/SSD, không suy RAM từ một số GB đơn lẻ.

### 3. Mô tả gần như chưa có

**499/500 dòng trống `description_text`.** Nếu đưa nguyên bộ lên web, phần mô tả sẽ rất nghèo; chatbot RAG chủ yếu chỉ có tên và bảng thông số.

Không nên kết luận tất cả đều do nguồn không công bố: crawler mới đọc một số selector mô tả ngắn và Product JSON-LD. Cần kiểm tra vùng bài viết/đặc điểm thực sự thuộc sản phẩm trong HTML cache. Nếu không có thì giữ trống hoặc tạo mô tả theo mẫu từ các thông số đã xác minh, phân biệt rõ nội dung do ReLoop biên soạn với nội dung nguyên nguồn.

Dòng 42 là mô tả duy nhất, nhưng có câu quảng cáo và cam kết bảo hành/đổi mới của CellphoneS. Cần loại phần này trước khi hiển thị dưới thương hiệu ReLoop; không biến chính sách nguồn thành cam kết của mình.

### 4. Một số dữ liệu nguồn tự có dấu hiệu không nhất quán

- Dòng 19 có tên `Laptop Asus Zenbook 14 ROG Zephyrus G14 GA403UU-QS101W`: tên ghép nhiều dòng máy, cấu hình ổ cứng cũng có nhiều dung lượng. Đưa vào hàng chờ kiểm tra; không tự sửa model bằng kiến thức suy đoán.
- Dòng 8 có tên Huawei Matepad `11.5''S`, nhưng bảng cấu hình ghi màn hình `11 inches`. Đây là dấu hiệu cần đối chiếu thêm, chưa đủ để khẳng định thông số đúng thay thế là gì.

Tên/giá khớp HTML chỉ chứng minh lấy đúng nội dung nguồn; không chứng minh website nguồn luôn đúng về kỹ thuật.

### 5. Khả dụng, hình ảnh và dữ liệu kiểm định

- 284 dòng nguồn báo còn hàng; **216 dòng nguồn báo hết hàng**. Các dòng hết hàng vẫn dùng làm catalog/lịch sử giá, không coi là có thể mua ngay tại ReLoop.
- HTTP ảnh và kích thước đạt theo log crawler; lần kiểm tra này không tải lại ảnh. Chưa kiểm tra trực quan toàn bộ 984 ảnh đúng màu/model hoặc quyền tái xuất bản. Tên file ảnh khác model chưa đủ kết luận ảnh sai.
- Toàn bộ dữ liệu bảo hành, phụ kiện, lỗi cụ thể, sức khỏe pin, trọng lượng và kích thước đang chưa có. Giữ trạng thái chưa công bố; không tự tạo IMEI, pin 99%, checklist kiểm định hoặc cam kết phụ kiện.
- Trọng lượng máy có được bổ sung sau này cũng không thay thế trọng lượng cả kiện gửi GHN.

## Cách xử lý tiếp

1. Giữ nguyên lô nguồn hiện tại làm bằng chứng; sửa normalizer rồi xuất bản mới có báo cáo chênh lệch.
2. Ưu tiên RAM/ổ cứng, mô tả sạch và cờ bất nhất. Chạy lại trên cache trước; chỉ tải bổ sung trang cần thiết nếu nguồn cho phép.
3. Tạo importer có staging, kiểm tra lỗi, xem trước và cập nhật theo khóa nguồn. Bổ sung schema giữ được null và dung lượng thập phân trước khi map vào catalog.
4. Phân biệt catalog tham khảo với đơn vị máy demo và tồn kho thực. Chỉ tạo máy demo có nhãn rõ để thử giỏ hàng/checkout; máy thực đi qua nhập kho và kiểm định.

Không cần thêm cột bắt buộc vào CSV ngay. Các cột hiện tại đủ cho tiếp nhận; vấn đề chính là chất lượng một số giá trị và cách importer bảo toàn chúng.

## Prompt gửi Codex trong dự án crawler

```text
Hãy kiểm tra và sửa crawler hiện có dựa trên:
- docs/product-crawl-import.md và template 28 cột của ReLoop;
- báo cáo products-reloop-500-review.md và crawl-review-issues-2026-11-02.csv;
- batch exports/reloop/batch500/20261101-223559-from20.

Giữ nguyên CSV nguồn làm bằng chứng; xuất file mới. Ưu tiên tái xử lý HTML cache,
không crawl lại toàn bộ hoặc nhân bản biến thể chỉ để đủ 500.

Sửa việc bỏ sót dung lượng ổ cứng ở 27 laptop: phân biệt dung lượng lắp sẵn,
nâng cấp tối đa, chuẩn/kích thước M.2 và các lựa chọn cấu hình chưa xác định.
Không chọn số lớn nhất hoặc số đầu tiên một cách máy móc.
Sửa đọc RAM cho tiêu đề Surface có cú pháp Core i5 / 8GB / 128GB.
Giữ chính xác dung lượng Nokia 128MB = 0.125GB theo quy ước hiện tại,
không làm tròn và không biến thông tin thiếu thành 0.

Kiểm tra lại vùng mô tả thực sự thuộc sản phẩm trong HTML lưu; không lấy menu,
footer, sản phẩm gợi ý hoặc cam kết quảng cáo của nguồn làm nội dung ReLoop.
Nếu nguồn không có thì giữ trống và báo cáo; không bịa pin, bảo hành hay phụ kiện.
Đánh dấu riêng tên/thông số nguồn có dấu hiệu bất nhất, không tự sửa từ phỏng đoán.

Giữ nguyên hợp đồng 28 cột, UTF-8 BOM, JSON hợp lệ và provenance.
Phân biệt OUT_OF_STOCK với IN_STOCK; không tạo tồn kho hoặc import ReLoop.
Xuất CSV mới, báo cáo số ô bổ sung/giữ trống, danh sách cần xem lại và các kiểm thử
parser cần thiết cho các trường hợp trên. Không cần chỉnh code Laravel/Next.js.
```

## Phạm vi kiểm chứng

Đối chiếu nội dung tại thời điểm crawl với HTML/cache và log ảnh đã lưu. Không thực hiện request mạng trong lần kiểm tra này, không xác nhận giá/tồn hiện tại, không chạy lại bộ kiểm thử C# của dự án crawler. Con số kiểm thử trong báo cáo triển khai của crawler là thông tin do batch cung cấp, không phải kết quả chạy mới ở ReLoop.
