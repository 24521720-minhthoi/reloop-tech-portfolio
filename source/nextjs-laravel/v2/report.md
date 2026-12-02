# Xử lý lại cache ReLoop — v2

500 bản ghi, 28 cột, UTF-8 BOM; không trùng khóa và 0 lỗi bắt buộc. Không gọi mạng, không import database.

CSV gốc giữ nguyên SHA-256 `9de30e1aa8e65d195727e63aff1bfc912783027e664c7cda8a0728c622b59f8f`. Thời điểm crawl từng dòng, URL, SKU/biến thể, giá, ảnh, cấu hình nguồn và trạng thái còn/hết hàng giữ nguyên.

| Trường | Ô thay đổi | Bổ sung ô trống | Xóa nội dung không phù hợp |
|---|---:|---:|---:|
| description_text | 89 | 88 | 1 |
| storage_gb | 26 | 26 | 0 |
| ram_gb | 2 | 2 | 0 |

Có mô tả sạch từ cache ở 88 dòng; không tự tạo mô tả. Nguồn của từng đoạn và quy tắc trích xuất ở provenance.jsonl; các ô thay đổi ở changes.csv.

Giá trị nâng cấp tối đa và kích thước/chuẩn khe M.2 không được xem là dung lượng đang lắp. Chuỗi nhiều dung lượng chưa phân biệt giữ trống. Nokia 128MB giữ chính xác 0.125 GB; không ép integer.

| Cờ cần xem lại | Số cảnh báo |
|---|---:|
| SOURCE_SCREEN_SIZE_CONFLICT | 1 |
| STORAGE_OPTIONS_AMBIGUOUS | 1 |
| SOURCE_MODEL_FAMILY_CONFLICT | 1 |
| FRACTIONAL_CAPACITY_SCHEMA | 9 |

Chi tiết ở review-required.csv. Cảnh báo không tự thay thế thông số nguồn và không có nghĩa toàn bộ dòng bị loại. parser-issues.csv giữ cả mâu thuẫn JSON-LD NewCondition với tiêu đề hàng cũ đã có từ v1.

| Trường còn chưa xác định | Số dòng |
|---|---:|
| source_variant_id | 35 |
| ram_gb | 195 |
| storage_gb | 72 |
| color | 35 |
| original_price_vnd | 115 |
| description_text | 412 |
| warranty_text_source | 500 |
| accessories_text_source | 500 |
| defects_text_source | 500 |
| battery_health_percent_source | 500 |
| product_weight_g | 500 |
| product_dimensions_mm_json | 500 |

Danh sách từng dòng/trường: unresolved-fields.csv. Ô trống không đồng nghĩa nguồn hoàn toàn không công bố; chỉ phản ánh phần xác định được từ cache và bộ lọc này. Không tạo pin, IMEI, kiểm định, phụ kiện hay bảo hành ReLoop.

Trạng thái nguồn: IN_STOCK: 284, OUT_OF_STOCK: 216. Không tạo tồn kho ReLoop.

Đối chiếu cụ thể với báo cáo đầu vào:

- Khôi phục SSD cho 26/27 laptop được báo; dòng CSV 19 vẫn trống, không chọn giữa 512GB và 1TB.
- Bổ sung RAM 8GB cho Surface dòng 185 và 190.
- Bổ sung 88 mô tả; xóa mô tả quảng cáo/bảo hành ở dòng 42. Có 412 dòng vẫn chưa xác định được đoạn mô tả phù hợp từ cache.
- Giữ nguyên 9 Nokia storage_gb=0.125; 284 IN_STOCK và 216 OUT_OF_STOCK.
- Dòng 8: màn hình tiêu đề 11.5''S khác bảng 11 inches. Dòng 19: tên ghép Zenbook/ROG Zephyrus và nhiều dung lượng SSD. Giữ nguyên dữ liệu để xem lại.
- Build thành công, 79 kiểm thử đạt. final-audit.json: 500 dòng/28 cột/500 khóa, 0 lỗi bắt buộc. verification.json: đối chiếu độc lập đủ 500 hash HTML và 164 đoạn mô tả.
- Verifier dùng nội dung nguyên văn trong đúng selector của sản phẩm. Với 5 đoạn, chỉ số đoạn khác giữa Chromium HTML5 và libxml2 do cách sửa HTML; nội dung vẫn khớp nguyên văn trong cùng vùng sản phẩm, ghi rõ trong verification.json.
- Quá trình phân tích HTML đầy đủ được lưu ở thư mục cache-v2 trước đó; bản cuối chỉ siết thêm bộ lọc trên provenance và sửa quote CR/LF. Không tải lại dữ liệu website, không sinh mô tả và không import database.
