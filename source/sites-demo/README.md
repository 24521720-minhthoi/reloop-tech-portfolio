# ReLoop Tech — bản demo trực tuyến

Bản demo kế thừa giao diện, cấu trúc danh mục và quy trình của mã Laravel/Next.js trong `../reloop-source/reloop-tech-backend-main`. Bản được triển khai này sử dụng Vinext và Cloudflare D1 để có backend và dữ liệu bền vững trên cùng website.

## Trải nghiệm

Đăng nhập ChatGPT và mở `/login` để chọn vai Khách hàng, Kỹ thuật viên hoặc Quản trị viên. Mỗi tài khoản ChatGPT có không gian dữ liệu riêng; các vai trong cùng tài khoản dùng chung hành trình demo.

- Cửa hàng: tìm kiếm, bộ lọc, ảnh, cấu hình, hồ sơ minh họa, so sánh và yêu thích.
- Tài khoản: hồ sơ, địa chỉ, địa chỉ mặc định được dùng khi thanh toán.
- Đặt hàng: giữ chỗ 10 phút, giỏ hàng chọn từng máy, giá tính ở server, mã RELOOPDEMO miễn phí giao nhận, COD và thanh toán thử nghiệm. Mã QR chỉ mở hồ sơ đơn.
- Vận hành: quản trị cập nhật giao nhận, quản lý giá và niêm yết, xét duyệt trả hàng, nhận hàng trả và hoàn tiền mô phỏng.
- Thu mua: giá sơ bộ, dòng thời gian, nhận máy, checklist, báo giá 48 giờ, khách chấp nhận/từ chối; chi trả mô phỏng tạo thiết bị trong kho, quản trị có thể đăng bán.
- Hỗ trợ: hồ sơ và phản hồi của quản trị; tra cứu catalog có nguồn, chuyển tiếp đến hồ sơ hỗ trợ.
- Nội dung: sáu hướng dẫn, bản tin có xác nhận trong hộp thư demo, đánh giá đơn đã nhận, câu hỏi kiến thức và điểm học tập hằng ngày.

## Phạm vi

Không chuyển tiền, gọi shipper hay gửi email thật. Điểm học tập không có giá trị tiền tệ. 40 sản phẩm ban đầu lấy từ catalog người dùng cung cấp; giá/thông số là dữ liệu tham khảo và checklist được ghi rõ là mô phỏng. Không nhập thông tin ngân hàng, OTP, giấy tờ hoặc dữ liệu nhạy cảm. Bản demo nhận bằng chứng bằng mô tả chữ; upload ảnh/video và tích hợp thực tế được giữ ở mã Laravel gốc.

## Kiểm tra và chạy local

```powershell
npm run dev -- --hostname 127.0.0.1 --port 5173
node scripts/check-demo.mjs
npx tsc --noEmit --incremental false
```

`scripts/check-demo.mjs` chỉ cho phép máy chủ loopback và chỉ tạo hồ sơ thử nghiệm local. Đã kiểm tra 143 điều kiện về quyền, tài khoản, địa chỉ, yêu thích, checkout trùng, thanh toán lặp, giao nhận, trả hàng, kiểm định, chi trả/nhập kho, tư vấn, hộp thư và điểm hằng ngày. Kết quả nằm trong `outputs/qa-summary.json`.

Migrations ở `drizzle/`. Không sửa migration đã triển khai. Dùng quy trình Sites để dựng, đóng gói và xuất bản cùng một phiên bản nguồn. `.openai/hosting.json` giữ ID website và binding DB; không chứa khóa bí mật. Dữ liệu runtime, thư viện và kết quả kiểm tra được loại khỏi Git.

## Backend Laravel gốc

Backend gốc tiếp tục nằm trong `../reloop-source/reloop-tech-backend-main`, đã bổ sung API hồ sơ, sổ địa chỉ, yêu thích, khôi phục mật khẩu, kiểm tra tình trạng máy chủ và giới hạn đăng nhập. Script `scripts/setup-local.ps1` tạo SQLite local khi chưa có cấu hình; không thay cấu hình đã tồn tại. SMTP, Laravel/MySQL production, nhà cung cấp thanh toán và vận chuyển cần được cấu hình riêng trước khi nhận giao dịch thật.
