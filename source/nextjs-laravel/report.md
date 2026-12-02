# Kết quả crawl ReLoop Tech

Hợp lệ: **500/500**. Từ chối: 94; trùng bản ghi: 0; URL lỗi: 0.

Dừng: target_reached. Khả dụng nguồn không phải số lượng tồn ReLoop. Dữ liệu CRAWLED/STAGED, chưa import database.

| Nhóm thiết bị | Dòng hợp lệ |
|---|---:|
| Điện thoại | 259 |
| Laptop | 80 |
| Máy tính bảng | 91 |
| Máy ảnh | 70 |

Đã xử lý 595 lượt trang sản phẩm và 48 trang danh mục. Bỏ 1070 liên kết đã gặp và 200 thẻ không chứng minh là thiết bị cũ thuộc phạm vi. Các lỗi trong errors.csv gồm cả dòng bị từ chối và lịch sử phiên chạy; không phải tất cả đều thuộc CSV hợp lệ.

| Trường | Dòng thiếu/chưa công bố trong CSV hợp lệ |
|---|---:|
| source_variant_id | 35 |
| ram_gb | 197 |
| storage_gb | 98 |
| color | 35 |
| original_price_vnd | 115 |
| description_text | 499 |
| warranty_text_source | 500 |
| accessories_text_source | 500 |
| defects_text_source | 500 |
| battery_health_percent_source | 500 |
| product_weight_g | 500 |
| product_dimensions_mm_json | 500 |

Chi tiết từng lỗi/cảnh báo ở errors.csv; dữ liệu bị từ chối ở rejected.csv và observations.jsonl; HTML trong raw/. Các biến thể không tự nhân tổ hợp.

Ảnh là ảnh sản phẩm do nguồn công bố, chưa xác nhận ảnh từng chiếc máy hoặc quyền tái xuất bản. Bảo hành, phụ kiện, lỗi và pin chỉ ghi nếu nguồn công bố; không tạo IMEI, kiểm định hoặc tồn kho.

Nguồn: https://cellphones.com.vn/hang-cu.html ; robots và điều khoản được ghi trong report.json. Chỉ trang công khai không query, không gọi API riêng, không vượt CAPTCHA/chặn truy cập.
