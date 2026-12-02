# Trang chủ, Cửa hàng và điều hướng ReLoop

Tham khảo ngày 28/10/2026:

- [Trang chủ KEH](https://www.keh.com/): khối giới thiệu, cam kết, nội dung theo nhu cầu, danh mục, tư vấn/thu mua, bài mới, đánh giá và bản tin.
- [KEH Shop All Gear](https://www.keh.com/shop/shopby): trang mua hàng riêng, danh mục, thương hiệu, bộ lọc/sắp xếp, tải thêm và thu mua.
- [Danh mục Digital Cameras](https://www.keh.com/shop/cameras/digital-cameras.html): điều hướng danh mục và trang sản phẩm theo nhóm.

ReLoop dùng mô hình này cho điện thoại và các thiết bị của dự án, giữ thương hiệu và nội dung riêng. Các số đánh giá, điểm uy tín, bảo hành 180 ngày hoặc ưu đãi của KEH không được dùng như cam kết của ReLoop.

## Địa chỉ và bố cục

- `/`: trang chủ giới thiệu, ba nhóm nhu cầu, sáu ô danh mục/ngân sách, tối đa bốn máy mới niêm yết, tư vấn nhân viên/thu mua, ba bài Journal mới, đánh giá công khai và đăng ký email. Trang chủ không chứa toàn bộ danh sách và bộ lọc cửa hàng.
- `/shop`: cửa hàng với năm danh mục thiết bị, thương hiệu thực tế, lọc danh mục/thương hiệu/ngoại hình/khoảng giá/dung lượng, sắp xếp giá và tải thêm từng 12 sản phẩm.
- `/search?q=...` vẫn mở được như một lối vào cửa hàng. Tìm kiếm trong header dẫn thẳng đến `/shop?q=...`.
- Link cũ `/?category=...` và `/?q=...` chuyển sang `/shop` với tham số tương ứng. Các liên kết mua tiếp từ giỏ/đơn hàng/sản phẩm đã chuyển sang cửa hàng riêng.

## Thanh điều hướng

Năm mục chính: Trang chủ, Cửa hàng, Thu mua, Lời khuyên, Hỗ trợ. Logo luôn trở về trang chủ. Trên màn hình nhỏ, bỏ liên kết Trang chủ trùng với logo để giữ bốn mục còn lại vừa màn hình, vẫn có ô tìm kiếm riêng.

Menu Cửa hàng có ba vùng: danh mục thiết bị, các dòng máy/ngân sách và thương hiệu/hướng dẫn. Dòng máy và thương hiệu lấy từ các máy đang bán, tải lại khi mở menu. Có nút xem toàn bộ cửa hàng hoặc toàn bộ danh mục. Khi không có hàng, hiển thị rõ thay vì tạo sản phẩm hoặc tồn kho giả.

Mở bằng click/Enter; mũi tên lên/xuống chuyển danh mục; Escape đóng và trả focus về nút mở. Menu tài khoản và menu cửa hàng đóng lẫn nhau; bấm bên ngoài hoặc chọn liên kết sẽ đóng menu. Phần che nền nằm dưới menu. Menu di động giới hạn trong màn hình và cuộn riêng.

## Bộ lọc và dữ liệu

Tham số URL: `category`, `q`, `brand`, `grade`, `price`, `storage`, `sort`. Ví dụ:

```text
/shop?category=phone&brand=Apple&price=from5&sort=price-asc
```

Lưu trạng thái lọc trong URL để reload/chia sẻ vẫn giữ lựa chọn. Tìm kiếm không phân biệt dấu tiếng Việt. Khoảng giá có biên rõ ràng: dưới 5 triệu; từ 5 đến dưới 10; từ 10 đến dưới 20; từ 20 trở lên. Các thẻ lọc có thể bỏ riêng hoặc xóa toàn bộ. Thiết bị không có dung lượng được công bố không được suy ra dung lượng khi lọc.

`GET /api/reviews/highlights` trả tối đa bốn đánh giá APPROVED mới nhất và tổng/điểm trung bình của các đánh giá đã duyệt. Không chỉ chọn đánh giá tích cực, không trả email hoặc ghi chú kiểm duyệt. Nếu chưa có đánh giá, trang chủ hiển thị trạng thái chờ, không tạo sao hay lời chứng thực giả. Kiểm thử Feature bao gồm trạng thái chờ duyệt, công khai và ẩn lại.

Ảnh minh họa dùng tài sản local; nguồn các ảnh Journal mới tại [CREDITS.md](../public/images/journal/CREDITS.md). Ảnh sản phẩm vẫn theo dữ liệu của chính niêm yết; không lấy ảnh quảng cáo thay làm bằng chứng kiểm định.

## Kiểm tra

```powershell
npm run typecheck
npm run next:build
npm run test:frontend
npm run test:shop
docker compose exec -T app php artisan test --compact --filter=CommunitySupportTest
```

`test:shop` dùng API/MySQL thực và tài khoản, máy mẫu có định danh riêng rồi dọn đúng dữ liệu đó. Không chạy đồng thời với `test:journal` hay `test:discovery` vì dùng chung helper fixture. Kiểm tra màn hình 320, 390, 768, 1024 và 1440 px, bộ lọc, tải lại URL, tìm kiếm và lớp phủ menu.
