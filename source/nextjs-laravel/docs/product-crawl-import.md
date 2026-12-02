# Chuẩn bị dữ liệu crawl 500 sản phẩm cho ReLoop

> Importer đã triển khai: xem [hướng dẫn nhập CSV trong Admin](catalog-import.md). Lô v2 đã được tiếp nhận vào catalog local và tạo mẫu demo đủ điều kiện.

> Cập nhật 02/11/2026: đã nhận `v2/products-reloop-500-v2.csv`. Xem [kết quả kiểm tra v2](import/products-reloop-v2-review.md); bản này đủ làm đầu vào staging, còn một số mô tả cần lọc trước khi công khai. [Báo cáo v1](import/products-reloop-500-review.md) được giữ để đối chiếu. Phần kiểm tra `products.csv` bên dưới là file WooCommerce cũ, không phải lô CellphoneS mới.

Đối chiếu ngày 01/11/2026 với `products.csv` và schema Laravel hiện có. Mẫu xuất mới: [reloop-crawl-template.csv](import/reloop-crawl-template.csv). File mẫu chỉ có header, chưa chứa sản phẩm và chưa phải một endpoint import đã triển khai.

## Kết quả kiểm tra file hiện tại

- 500 bản ghi, 84 cột, CSV dấu phẩy, UTF-8 có BOM.
- Toàn bộ 500 dòng thuộc `Nhà Sách Tiki`; thuộc tính là nhà xuất bản, số trang, dịch giả… File trong workspace không phải mỹ phẩm hay công nghệ.
- Không trùng SKU, tên, URL nguồn hoặc URL nguồn bỏ query trong chính file này. Điều đó chưa chứng minh không trùng model/biến thể khi gộp nhiều nguồn.
- Tên, giá gốc, ảnh và URL nguồn có đủ 500 dòng. Giá là chuỗi số, không kèm ký hiệu tiền; không phát hiện giá sale lớn hơn giá gốc.
- 9 dòng thiếu `Sale price`: khi chuẩn hóa dùng `Regular price`, không đổi thành 0.
- 29 cột hoàn toàn trống, gồm `Stock`, cân nặng, kích thước và nhiều cột WooCommerce không dùng. `ID` trống là bình thường nếu bên nhận tự tạo ID.
- Cả 500 dòng có `In stock?=1` nhưng không có số lượng tồn. Không dùng giá trị này làm tồn kho ReLoop; cần kiểm tra tool có đang gán mặc định hay lấy từ nguồn.
- Mô tả dài/ngắn đều chứa HTML. Cần chuyển về văn bản hoặc lọc HTML trước khi hiển thị; dữ liệu quét không phát hiện thẻ script trong Description, nhưng chưa phải chứng nhận HTML an toàn.
- Chưa xác minh HTTP của từng ảnh hoặc quyền tái sử dụng ảnh/nội dung. Có URL ảnh không có nghĩa ảnh tải được, đúng biến thể hoặc là ảnh thật của từng chiếc máy.

File theo cấu trúc xuất WooCommerce; ReLoop dùng Laravel/Next.js nên không tự hiểu những cột này.

## Chuyển các cột cũ thế nào

| Cột cũ | Cột chuẩn hóa / cách xử lý |
|---|---|
| `SKU` | `source_product_id`, giữ namespace của nguồn; không dùng làm serial/IMEI |
| `Name` | `title`; tách `brand`, `model_name`, cấu hình và nhãn tình trạng |
| `Categories` | Map vào danh mục ReLoop, không chép nguyên cây ngành hàng nguồn |
| `Sale price`, `Regular price` | `price_vnd`, `original_price_vnd`; lấy giá mua thông thường, không lấy giá trả góp/thưởng thu cũ/giá có điều kiện ngân hàng |
| `Images` | `image_url` chính và `gallery_urls_json` |
| `External URL` | `source_url`, bổ sung `source_site`, `crawled_at` |
| `Description`, `Short description` | `description_text` đã loại phần quảng cáo và HTML không cần thiết |
| `Attribute N name/value` | Chuyển thành cột cấu hình cố định hoặc `specs_json`, không phụ thuộc vị trí Attribute 1/2/3 |
| `In stock?`, `Stock` | Chỉ lưu khả dụng của nguồn vào `availability_source`; tồn kho ReLoop được quản lý riêng |
| `Published`, `Type`, thuế, download, grouped products… | Bỏ khỏi file chuẩn ReLoop |

## Hợp đồng dữ liệu cho tool crawl

Một dòng đại diện một bản ghi sản phẩm/biến thể nguồn thực sự quan sát được. Một model có nhiều RAM/bộ nhớ/màu/hạng ngoại hình, nhưng không tự nhân bản mọi tổ hợp để đủ 500 dòng.

Các trường bắt buộc cho một dòng đủ điều kiện xét import: `source_site`, `source_product_id`, `source_url`, `crawled_at`, `title`, `category`, `brand`, `model_name`, `price_vnd`, `image_url`, `data_origin`, `import_status`. Không xác định được thì giữ dữ liệu raw và đánh dấu lỗi để xem lại, không đoán giá trị. `source_variant_id` bắt buộc khi nguồn cung cấp mã biến thể riêng; nếu không, importer cần fingerprint các thuộc tính biến thể.

| Nhóm | Các cột | Quy ước |
|---|---|---|
| Truy vết | `source_site`, `source_product_id`, `source_variant_id`, `source_url`, `crawled_at` | ID nguồn dạng chuỗi; URL chi tiết hợp lệ; thời gian ISO 8601 có múi giờ. Không có ID công bố có thể dùng ID dẫn xuất có tiền tố `urlsha256:` từ URL canonical, không giả danh ID của website |
| Định danh | `title`, `category`, `brand`, `model_name` | Danh mục hiện phù hợp: `Điện thoại`, `Laptop`, `Máy tính bảng`, `Máy ảnh`. Ví dụ brand `Apple`, model `iPhone 13`; không gộp màu/dung lượng vào model |
| Biến thể | `ram_gb`, `storage_gb`, `color`, `condition_label_source` | RAM/bộ nhớ là số GB; màu chuẩn hóa; nhãn tình trạng giữ nguyên lời nguồn như Cũ đẹp/LikeNew/Trầy đẹp. Không tự coi đây là grade được ReLoop kiểm định |
| Giá | `price_vnd`, `original_price_vnd` | Số nguyên VND không dấu phân cách, ví dụ `8900000`. Giá không công bố để trống và chuyển dòng sang kiểm tra, không dùng 0 hoặc giá đoán. Mẫu này ưu tiên nguồn Việt Nam; giá USD cần hợp đồng dữ liệu riêng có tiền tệ gốc và tỷ giá có thời điểm |
| Khả dụng nguồn | `availability_source` | `IN_STOCK`, `OUT_OF_STOCK`, `PREORDER`, `UNKNOWN`; không biến thành số lượng máy của ReLoop |
| Ảnh | `image_url`, `gallery_urls_json` | URL chính đầy đủ; gallery là JSON array. Kiểm tra tải được, đúng model/biến thể, tránh thumbnail nhỏ và placeholder. Quyền dùng ảnh cần được kiểm tra trước khi công khai |
| Mô tả/cấu hình | `description_text`, `specs_json` | Văn bản sạch; JSON object cho CPU, GPU, màn hình, pin thiết kế, camera… Không nhét toàn HTML vào một ô. Phân biệt dung lượng pin mAh với sức khỏe pin % |
| Thông tin do nguồn công bố | `warranty_text_source`, `accessories_text_source`, `defects_text_source`, `battery_health_percent_source` | Chỉ ghi khi nguồn thật sự công bố. Bảo hành của bên bán khác không trở thành cam kết của ReLoop. Không suy ra pin 99% từ nhãn ngoại hình 99% |
| Kích thước sản phẩm | `product_weight_g`, `product_dimensions_mm_json` | Chỉ ghi khi có dữ liệu. Không dùng trọng lượng thân máy làm trọng lượng cả kiện GHN; kiện gửi vẫn cần cân đo tại vận hành |
| Trạng thái nhập | `data_origin`, `import_status` | `CRAWLED`, `STAGED`. Đây là metadata đề xuất của quy trình tiếp nhận, không phải các giá trị được phép gán trực tiếp vào `Listing.status` hiện tại |

Giá trị chưa biết để ô trống; JSON trống có thể dùng `{}` hoặc `[]` theo kiểu trường. File UTF-8 BOM để Excel mở đúng tiếng Việt; dùng thư viện CSV để escape dấu phẩy, dấu nháy và xuống dòng. Không tự chèn `\\,` theo quy ước WooCommerce vào tên/model/thông số.

## Map với cơ sở dữ liệu ReLoop

- `brands`, `categories`, `product_models`: hãng, danh mục và dòng máy.
- `specifications` hiện chỉ có RAM, bộ nhớ, màu theo model. Các cấu hình bổ sung và liên kết chính xác từng biến thể cần được xử lý trong thiết kế importer/schema; không có sẵn cơ chế nhận nguyên 28 cột CSV.
- `device_units`, `device_identifiers`, `device_passports`, `passport_versions`, `listings`: mô tả từng chiếc máy ReLoop thực sự quản lý. Một sản phẩm bên ngoài không chứng minh ReLoop sở hữu một chiếc máy, biết serial/IMEI, đã kiểm định hoặc có quyền bán ảnh đó.

Khuyến nghị triển khai import hai bước: tiếp nhận vào vùng staging, kiểm tra/làm sạch/deduplicate → xem trước các dòng hợp lệ/lỗi → xác nhận tạo catalog hoặc dữ liệu demo có nhãn rõ. Chỉ tạo tồn kho thực sau quy trình nhập kho/kiểm định. Demo checkout có thể dùng đơn vị máy giả lập được đánh dấu riêng, không gán kết quả kiểm định thật cho dữ liệu crawl.

Khóa bản ghi nguồn nên gồm `source_site + source_product_id + source_variant_id`; khi thiếu variant ID dùng fingerprint RAM/bộ nhớ/màu/tình trạng trong cùng nguồn. Gộp catalog nhiều nguồn cần khóa model/biến thể riêng, đồng thời giữ từng báo giá theo nguồn; không xóa một giá tham khảo chỉ vì cùng tên máy. Import lại phải cập nhật đúng bản ghi thay vì tạo thêm tồn kho.

Giá bán nguồn chỉ là giá tham khảo có thời điểm, không phải giá thu mua của ReLoop. Không dùng trực tiếp làm báo giá thu mua hoặc tạo kết quả kiểm định cho RAG.

## Nguồn phù hợp và kế hoạch 500 bản ghi

Ưu tiên [CellphoneS hàng cũ](https://cellphones.com.vn/hang-cu.html), có điện thoại, tablet, Mac, laptop, máy ảnh; [laptop cũ](https://cellphones.com.vn/hang-cu/laptop.html) hữu ích cho cấu hình RAM/CPU/SSD. Nguồn bổ sung: [Di Động Việt iPhone cũ](https://didongviet.vn/iphone-cu.html), [XTmobile điện thoại cũ](https://www.xtmobile.vn/dien-thoai-cu). Đây là đề xuất nguồn dữ liệu phù hợp, không phải khẳng định đã có quyền crawl/tái xuất bản hoặc đã kiểm tra tool crawl hoạt động với các trang đó.

Một mục tiêu phân bổ: 250 điện thoại + 150 laptop + 75 tablet + 25 máy ảnh = 500 dòng hợp lệ sau loại trùng; có thể điều chỉnh theo dữ liệu thực thu được. Chưa xác nhận một nguồn duy nhất đủ 500 bản ghi khác nhau. KEH vẫn phù hợp tham chiếu UI/phân hạng và quy trình thu mua, nhưng không nên dùng giá USD làm giá bán VND của file này.

Trước khi chạy cả lô, xuất thử 20 sản phẩm từ nguồn chính, đủ nhiều thương hiệu và biến thể. Kiểm tra model, RAM, bộ nhớ, màu, giá đúng phiên bản và ảnh. Sau khi schema ổn mới crawl toàn bộ, đếm lại bản ghi hợp lệ; ghi lỗi và thử lại theo nguyên nhân, không lấp bằng dữ liệu đoán.

Kiểm tra robots.txt/điều khoản của nguồn khi triển khai. [Robots CellphoneS](https://cellphones.com.vn/robots.txt) đang chặn nhiều đường dẫn kỹ thuật, tài khoản/checkout và URL query; đừng dùng phân trang/bộ lọc có query hoặc API không được phép chỉ để đủ số lượng. Ưu tiên trang danh mục/chi tiết công khai phù hợp quy định; hạn chế tốc độ, cache URL đã lấy và dừng/backoff khi gặp 429/chặn truy cập. Nếu không đủ dữ liệu hợp lệ, chọn thêm nguồn phù hợp hoặc feed được cấp phép.

Để trình bày đồ án: lưu URL nguồn và thời gian crawl, báo số URL thu thập/thành công/trùng/lỗi, số dòng hợp lệ sau chuẩn hóa và ảnh chụp màn hình xem trước import. Phân biệt rõ dữ liệu tham khảo, demo và tồn kho thực của ReLoop.
