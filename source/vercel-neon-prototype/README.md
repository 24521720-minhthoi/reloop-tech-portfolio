# ReLoop Tech — bản Vercel công khai

Website đang hoạt động: **https://reloop-tech-nine.vercel.app/**. Người nhận link mở được ngay, không cần đăng nhập ChatGPT hay Vercel. Dự án Vercel: `minh-thoi/reloop-tech`. Cơ sở dữ liệu: `reloop-demo-db`, gói Neon Free.

Bản website Next.js chạy trực tiếp trên Vercel, kế thừa giao diện và hành trình demo từ `../reloop-demo`. Backend nằm cùng website tại `/api`. Dữ liệu production được lưu bền vững trong Neon PostgreSQL; không phụ thuộc ChatGPT hoặc địa chỉ Sites cũ.

## Trải nghiệm

Mở link để xem cửa hàng. Chọn **Đổi vai trải nghiệm** để dùng Khách hàng, Kỹ thuật viên hoặc Quản trị viên. Không cần tài khoản hay mật khẩu. Mỗi trình duyệt nhận một phiên riêng có chữ ký; dữ liệu giữa người xem được tách riêng. Ba vai trong cùng trình duyệt dùng chung dữ liệu để trình bày toàn bộ hành trình.

- 40 thiết bị tham khảo, tìm kiếm, bộ lọc, so sánh, yêu thích và sáu bài hướng dẫn.
- Hồ sơ, sổ địa chỉ, giỏ hàng chọn từng máy, voucher `RELOOPDEMO` và tổng tiền tính tại server.
- Đặt hàng giữ chỗ, thanh toán mô phỏng, xử lý giao nhận, đánh giá và trả hàng.
- Thu mua, tiếp nhận, checklist kiểm định, báo giá, chấp nhận và chi trả/nhập kho mô phỏng.
- Quản trị thiết bị/giá/niêm yết, đơn hàng, hồ sơ hỗ trợ và phản hồi.
- Hộp thư demo, bản tin, điểm kiến thức và tra cứu catalog có nguồn.

Thanh toán, giao hàng, chi trả và email đều là mô phỏng. Dùng tên, địa chỉ và số điện thoại giả lập. Không nhập thông tin ngân hàng, OTP, giấy tờ hoặc dữ liệu cá nhân thật.

## Vị trí mã nguồn

- `app/`, `components/`: giao diện và các trang.
- `app/api/[...path]/route.ts`, `server/demo-api.ts`: backend.
- `server/database.ts`, `db/schema.ts`: PostgreSQL, truy vấn có tham số và tạo schema.
- `server/guest-session.ts`: cookie có chữ ký, tách phiên người xem và kiểm tra nguồn yêu cầu.
- `seed/`: catalog và nội dung khởi tạo.
- `scripts/check-demo.mjs`: kiểm tra luồng qua HTTP, chỉ cho phép chạy trên máy local.

## Chạy tại máy

```powershell
npm ci
npm run setup
npm run dev
```

Mở `http://localhost:3000`. Nếu chưa khai báo `DATABASE_URL`, cấu hình local sử dụng PostgreSQL nhúng PGlite ở `.data/reloop`; dữ liệu được giữ giữa các lần khởi động. Không đưa thư mục này hoặc `.env.local` lên Git/Vercel.

## Triển khai Vercel

1. Đăng nhập Vercel, liên kết thư mục này với dự án ReLoop hiện có hoặc dự án mới.
2. Trong **Storage**, kết nối Neon PostgreSQL để Vercel tạo `DATABASE_URL` cho môi trường Production. Dùng gói phù hợp với tài khoản; không tự động nâng cấp gói trả phí.
3. Thêm `RELOOP_SESSION_SECRET` vào Environment Variables dưới dạng Secret: chuỗi ngẫu nhiên ít nhất 32 ký tự. Giữ nguyên khóa giữa các lần deploy để giữ quyền truy cập phiên demo.
4. Chạy `npm run deploy`. Schema và 40 sản phẩm được tạo khi backend nhận yêu cầu đầu tiên.
5. Chia sẻ domain Production. Trong Deployment Protection, domain này cần được phép truy cập công khai.

`RELOOP_LOCAL_DB` không được bật trên Vercel. Backend yêu cầu cơ sở dữ liệu production thật, không lưu tạm dữ liệu người xem trên hệ thống file của serverless.

## Kiểm tra

```powershell
npm run typecheck
npm run build
npm run test:demo
```

Bản chuyển đổi đã đạt 147 kiểm tra local, gồm toàn bộ luồng mua hàng/thu mua/quản trị và kiểm tra token của người khác, cookie bị sửa, nguồn yêu cầu khác. Sau khi xuất bản, `node scripts/check-public.mjs` đã đạt thêm 34 kiểm tra trực tiếp trên link công khai về truy cập, dữ liệu PostgreSQL, đặt hàng, xử lý đơn và tách dữ liệu giữa người xem. Các kiểm tra dùng dữ liệu giả lập và không phát sinh giao dịch thật. Kết quả được lưu tại `outputs/qa-summary.json` và `outputs/public-qa.json`.

Backend Laravel gốc tiếp tục ở `../reloop-source/reloop-tech-backend-main`; bản Vercel dùng backend Node.js riêng cho demo.

## Kết nối Gemini (Free tier)

Trong Google AI Studio (https://aistudio.google.com/apikey), tạo API key cho dự án Free tier. Không bật billing nếu muốn giữ việc sử dụng trong hạn mức miễn phí. Trong Vercel → dự án reloop-tech → Settings → Environment Variables, thêm GEMINI_API_KEY dưới dạng Secret cho Production, rồi Redeploy. Không đưa khóa vào chat, mã nguồn hoặc biến NEXT_PUBLIC_. Khóa OPENAI_API_KEY cũ không được sử dụng bởi bản Gemini.

GEMINI_MODEL mặc định là gemini-3.5-flash-lite, có free tier tại thời điểm tích hợp. Backend gọi generateContent, gửi tối đa 8 tin nhắn gần nhất cùng dữ liệu catalog, giới hạn đầu ra và thời gian chờ. Nội dung trao đổi được gửi tới Google khi bật AI; dữ liệu Free tier có thể được dùng để cải thiện sản phẩm Google. Giao diện thông báo điều này. Không tự động gửi hồ sơ đơn hàng hoặc thông tin thanh toán. Lịch sử được lưu riêng theo phiên trong database ReLoop.

Bản demo giới hạn 6 yêu cầu AI/phút/người xem và 200 yêu cầu/ngày trên toàn website; hạn mức thực tế của Google có thể thấp hơn. Khi thiếu khóa, hết lượt hoặc Gemini lỗi, trợ lý tiếp tục tra cứu dữ liệu. Các giới hạn trong ứng dụng không bảo đảm miễn phí nếu chủ tài khoản bật billing bên Google. Kiểm tra tích hợp bằng phản hồi giả lập: node scripts/check-gemini.mjs; cần thử AI thật sau khi nhập khóa.
