# ReLoop Tech - Nền Tảng Thương Mại Điện Tử Tuần Hoàn (Circular E-Commerce)

## Chạy giao diện Next.js

Giao diện dùng tông **trắng sứ – đen mực – cam** và font tiếng Việt Be Vietnam Pro tự lưu trong dự án. Xem [bảng màu, responsive và kiểm tra giao diện](docs/frontend-visual-system.md).

### Sản phẩm mẫu để kiểm thử

```bash
docker compose exec -T app php artisan db:seed --class=DemoProductSeeder
```

Seeder dành cho local/testing, thêm 8 niêm yết có nhãn **Mẫu test**: 2 iPhone 13, Galaxy S23, iPhone 12 lỗi Face ID, iPad Air 4, Galaxy Tab S7, MacBook Air M1 và Canon EOS M50. Mỗi thiết bị có serial `RLT-DEMO-001` đến `008`, hộ chiếu và checklist theo danh mục. Giá/tình trạng là giả lập, ảnh chỉ minh họa; xem [danh sách và cách test](docs/demo-products.md).

Chạy lại không tạo trùng, không đặt lại hàng đã bán/giữ chỗ và không sửa tài khoản hay dữ liệu cũ. Seeder này chạy riêng, không tự thêm hàng mẫu vào mọi lần seed mặc định.

### Chat, đánh giá và khiếu nại

- Chat khách ↔ kỹ thuật viên nằm trong theo dõi thu mua; nhân viên phân công qua `/operations/trade-in`.
- `/reviews`: đánh giá thiết bị đã nhận; `/admin/reviews`: duyệt và phản hồi đánh giá.
- `/support/cases`: khiếu nại B2C/C2B riêng; `/admin/disputes`: đối soát bằng chứng và xử lý; `/operations/disputes`: hồ sơ kỹ thuật viên liên quan.
- `/wallet`: lịch sử bồi thường và đổi voucher vào số dư nội bộ.

Xem [hướng dẫn tính năng, Reverb và kiểm thử](docs/community-support.md). Docker bổ sung dịch vụ `reverb` tại cổng local 8085. Mở **http://127.0.0.1:3000** khi chạy local.

Admin có thể [điều chỉnh và phát hành lại báo giá thu mua](docs/trade-in-quote-revisions.md) tại `/operations/trade-in`. Mỗi phiên bản lưu giá, người phát hành, lý do và thời hạn; khách xác nhận đúng phiên bản mới nhất trước khi tạo khoản chi. Chat dùng để trao đổi, không tự chốt giá.

### Đăng ký, thu mua và trả hàng

- `/orders`: **Hủy đơn hàng** cho đơn chưa thanh toán; đơn đã thanh toán/đang giao gửi yêu cầu xét duyệt. Admin xử lý tại chi tiết `/admin/orders/{id}` và lọc yêu cầu hủy trong danh sách đơn. Xem [quy trình hủy tham khảo Shopee](docs/order-cancellations.md).

- `/register`: tạo tài khoản khách hàng và đăng nhập sau khi đăng ký thành công.
- `/trade-in`: khai tình trạng, nhận giá sơ bộ và gửi yêu cầu thu mua.
- `/trade-in/requests`: theo dõi yêu cầu, xem biên bản/giá kiểm định, chấp nhận bán hoặc xác nhận địa chỉ nhận lại máy.
- `/orders`: chọn thiết bị thuộc đơn đã thanh toán để gửi yêu cầu trả hàng/hoàn tiền.
- `/returns`: theo dõi xét duyệt, chọn lấy tại nhà/tự gửi, xem tiến trình và mã đối soát hoàn tiền.
- `/admin/returns`: quản trị viên xét duyệt bằng chứng, cập nhật nhận hàng và ghi nhận giao dịch hoàn tiền đã thực hiện.
- `/operations/trade-in`: quản trị viên/kỹ thuật viên xác nhận giao nhận, nhập kết quả kiểm định và phát hành giá chính thức.
- `/support`: hướng dẫn cho khách hàng.

Các API tra cứu giao nhận yêu cầu đăng nhập và chỉ trả hồ sơ cho chủ yêu cầu hoặc nhân viên có quyền.
Các API cập nhật giao nhận (kể cả đường dẫn cũ `/trade-in/{id}/logistics-status`) yêu cầu vai trò quản trị/kỹ thuật viên.

Áp dụng migration mới trước khi sử dụng trả hàng sau mua:

```bash
docker compose exec app php artisan migrate
```

Xem [ghi chép tham khảo Adorama, KEH và Shopee](docs/reference-research.md) để biết cách áp dụng quy trình và phạm vi tích hợp vận chuyển/thanh toán.

Backend Laravel và frontend Next.js chạy riêng:

```bash
docker compose up -d
npm install
npm run next:dev
```

Mở **http://localhost:3000** để sử dụng cửa hàng. Cổng **8000** dành cho Laravel/API.
Next.js chuyển tiếp `/api/*` tới `API_PROXY_TARGET` (mặc định `http://127.0.0.1:8000`),
nên trình duyệt gọi API cùng nguồn với frontend. Sau khi thay cấu hình, khởi động lại Next.js.

Đăng nhập tài khoản đã seed `buyer@reloop.vn` / `12345678` để dùng giỏ hàng, đặt hàng và thu cũ.
Danh sách sản phẩm lấy từ database; nếu chưa có listing `ACTIVE`, cửa hàng hiển thị trạng thái trống.
Sản phẩm cần được kiểm định và niêm yết qua API quản trị. Giao diện không tự tạo sản phẩm mẫu.
Đặt hàng tạo đơn thật ở trạng thái chờ thanh toán; việc tích hợp cổng thanh toán thực tế là phần riêng.

```bash
npm run typecheck
npm run next:build
npm run build
docker compose exec app php artisan test
```

`npm run build` tạo tài nguyên Vite cho Laravel; `npm run next:build` build cửa hàng Next.js.
Các kiểm thử PHP sử dụng SQLite trong bộ nhớ theo `phpunit.xml`.

Khi frontend đang chạy, `npm run test:frontend` kiểm tra thao tác trong Chrome headless
với dữ liệu API mô phỏng, không thay đổi MySQL. Đặt `CHROME_PATH` nếu Chrome không nằm
ở vị trí mặc định; đặt `FRONTEND_URL` nếu frontend chạy ở cổng khác.

> **Hệ sinh thái B2C Bán máy điện tử đã kiểm định (Certified Pre-Owned) & C2B Thu mua máy cũ (Trade-in)**

---

## 1. Giới Thiệu Đồ Án & Tổng Quan Kiến Trúc

**ReLoop Tech** là nền tảng thương mại điện tử chuyên biệt cho các thiết bị điện tử tuần hoàn (Smartphones, Tablets,...). Dự án giải quyết trọn vẹn bài toán vòng đời thiết bị (Device Lifecycle) thông qua 2 trục nghiệp vụ cốt lõi:
1. **C2B (Consumer-to-Business) Trade-in & Inspection:** Người dùng cá nhân gửi yêu cầu bán lại máy cũ, kỹ thuật viên tiến hành thẩm định phần cứng/phần mềm 360°, chấm điểm phân hạng (Grade Assessment), định giá theo chính sách và tạo **Device Passport** (Hộ chiếu kỹ thuật số) định danh duy nhất cho từng máy vật lý.
2. **B2C (Business-to-Consumer) Certified Pre-Owned Marketplace:** Niêm yết bán các máy đã kiểm định minh bạch lịch sử, hỗ trợ giữ chỗ (Reservation trong 10 phút), giỏ hàng, đặt hàng và cổng thanh toán giao dịch.

### Kiến Trúc Phần Mềm (Layered Architecture)
Hệ thống tuân thủ nghiêm ngặt mô hình kiến trúc phân lớp tách biệt trách nhiệm:
```
[Client Request]
       │
       ▼
[Route & Middleware] (Sanctum Auth + CheckRole RBAC Guard)
       │
       ▼
[Controller] (Xác thực Request Data & Format JSON Response)
       │
       ▼
[Service Layer] (Chứa toàn bộ Business Rules, Transaction & Workflow)
       │
       ▼
[Repository Layer / Domain Model / Eloquent Entity] (Tương tác CSDL & Data Access)
       │
       ▼
[Database] (MySQL 8.0+ / UUIDv4 Dynamic Entities + BigIncrement Master Data)
```

---

## 2. Quy Tắc Thiết Kế CSDL & Quy Chuẩn Khóa Chính (Primary Keys)

Hệ thống được thiết kế tối ưu cho mô hình thương mại điện tử tuần hoàn với **32 bảng CSDL**, phân bổ thành 4 nhóm nghiệp vụ chính:

| Nhóm Bảng | Quy Tắc Khóa Chính | Ý Nghĩa Nghiệp Vụ |
| :--- | :--- | :--- |
| **Catalog Master Data** (`roles`, `categories`, `brands`, `product_models`, `grading_policies`) | `BIGINCREMENT` (`role_id`, `category_id`,...) | Danh mục tĩnh, dữ liệu tra cứu ổn định, tối ưu hóa index dạng số nguyên. |
| **Dynamic & Transactional Entities** (`users`, `device_units`, `device_passports`, `trade_in_requests`, `inspections`, `listings`, `orders`, `payments`,...) | `UUIDv4` (`user_id`, `device_unit_id`, `order_id`,...) | Thực thể động, bảo mật định danh, chống lộ ID tự tăng (ID enumeration attack), hỗ trợ phân tán dữ liệu và audit an toàn. |

### 4 Phân Nhóm CSDL Cốt Lõi:
- **Group 1: Auth & RBAC:** `users`, `roles`, `user_roles`, `personal_access_tokens`.
- **Group 2: Catalog & Device Identification (Trục định danh máy vật lý):** `categories`, `brands`, `product_models`, `specifications`, `device_units`, `device_identifiers`, `lifecycle_cycles`, `custody_records`, `device_passports`, `passport_versions`.
- **Group 3: C2B Trade-in & Inspection:** `trade_in_requests`, `evidences`, `inspections`, `test_results`, `grading_policies`, `grade_assessments`, `valuations`, `quote_decisions`, `acquisitions`, `payouts`.
- **Group 4: B2C Listing, Cart, Order & Payment:** `listings`, `carts`, `cart_items`, `orders`, `order_items`, `reservations`, `payments`, `payment_transactions`, `payment_callbacks`.

---

## 3. Chuẩn API Response (API Response Standard)

Mọi phản hồi từ REST API đều tuân thủ cấu trúc JSON tiêu chuẩn sau:

```json
{
  "success": true,
  "message": "Thao tác thành công",
  "data": {
    "item": "..."
  },
  "errors": null
}
```

Trường hợp lỗi nghiệp vụ / xác thực / phân quyền:
```json
{
  "success": false,
  "message": "Bạn không có quyền truy cập chức năng này.",
  "data": null,
  "errors": {
    "required_roles": ["ADMIN"],
    "user_roles": ["BUYER"]
  }
}
```

---

## 4. Hướng Dẫn Cài Đặt Chi Tiết (Setup Guide)

### Cách 1: Khởi Chạy Nhanh Bằng Docker & Docker Compose (Khuyên Dùng)

Dự án đã đóng gói sẵn môi trường Docker hoàn chỉnh gồm 3 container độc lập:
- **`reloop_app`**: PHP 8.2-FPM kèm Composer 2 và các PHP extension cần thiết (`pdo_mysql`, `mbstring`, `exif`, `pcntl`, `bcmath`, `gd`, `zip`).
- **`reloop_web`**: Nginx Web Server (Proxy sang PHP-FPM, mở cổng `8000:80`, hỗ trợ upload ảnh/video kiểm định đến 64MB).
- **`reloop_db`**: MySQL 8.0 Server (Mở cổng `3306:3306`, lưu trữ bền vững qua volume `reloop_db_data`, tích hợp healthcheck).

#### Các bước khởi chạy bằng Docker:

```bash
# 1. Clone repository
git clone https://github.com/your-org/reloop-tech.git
cd reloop-tech

# 2. Tạo tệp .env cho môi trường Docker
cp .env.example .env

# Lưu ý: Trong file .env, biến DB_HOST đã được thiết lập sẵn là `db` để kết nối vào container MySQL:
# DB_CONNECTION=mysql
# DB_HOST=db
# DB_PORT=3306
# DB_DATABASE=reloop_tech
# DB_USERNAME=reloop_user
# DB_PASSWORD=reloop_password

# 3. Khởi động và build toàn bộ cụm container trong nền
docker compose up -d --build

# 4. Cài đặt Composer dependencies trong container App
docker compose exec app composer install

# 5. Tạo Application Key
docker compose exec app php artisan key:generate

# 6. Chạy Migration và Seed dữ liệu Master Data + Test Accounts
docker compose exec app php artisan migrate:fresh --seed

# 7. (Tùy chọn) Chạy bộ kiểm thử tự động trong container
docker compose exec app php artisan test
```

Ứng dụng sẽ sẵn sàng tại: **`http://localhost:8000`**

#### Các lệnh Docker hữu ích trong quá trình phát triển:
```bash
# Xem logs container App theo thời gian thực
docker compose logs -f app

# Xem logs Nginx Web Server
docker compose logs -f web

# Truy cập vào shell của container App
docker compose exec app bash

# Dừng cụm container
docker compose down

# Dừng và xóa toàn bộ volumes dữ liệu CSDL
docker compose down -v
```

---

### Cách 2: Cài Đặt Trực Tiếp Trên Máy Cục Bộ (Local Machine)

#### Yêu cầu môi trường:
- PHP >= 8.2 (kèm extension: `pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `curl`, `gd`, `zip`)
- Composer >= 2.x
- MySQL Server >= 8.0 (XAMPP / Laragon / Native MySQL)

#### Các bước thực hiện:

```bash
# 1. Clone source code dự án
git clone https://github.com/your-org/reloop-tech.git
cd reloop-tech

# 2. Cài đặt các thư viện phụ thuộc PHP
composer install

# 3. Tạo tệp cấu hình môi trường từ mẫu
cp .env.example .env

# 4. Tạo mã khóa bảo mật cho ứng dụng
php artisan key:generate

# 5. Cấu hình CSDL trong tệp .env (Mặc định cho Local MySQL):
# Đổi DB_HOST=127.0.0.1 và điều chỉnh thông tin root/password:
# DB_CONNECTION=mysql
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=reloop_tech
# DB_USERNAME=root
# DB_PASSWORD=

# 6. Chạy Migration và nạp dữ liệu khởi tạo (Master Data & Test Accounts)
php artisan migrate:fresh --seed

# 7. Khởi chạy máy chủ phát triển
php artisan serve
```

Máy chủ API sẽ hoạt động tại: **`http://127.0.0.1:8000`**

---

## 5. Bảng Tài Khoản Kiểm Thử Chuẩn (Test Accounts)

Tất cả tài khoản kiểm thử mặc định sử dụng mật khẩu: `12345678`

| STT | Họ & Tên | Email Đăng Nhập | Mật Khẩu | Vai Trò (`role_code`) | Phạm Vi Quyền Hạn |
| :---: | :--- | :--- | :---: | :---: | :--- |
| **1** | System Administrator | `admin@reloop.vn` | `12345678` | **`ADMIN`** | Toàn quyền quản trị hệ thống: Thống kê dashboard, phân quyền User, tạo Model máy, xem danh sách đơn hàng. |
| **2** | Senior Inspector | `inspector@reloop.vn` | `12345678` | **`INSPECTOR`** | Kỹ thuật viên kiểm định: Tiếp nhận hàng chờ thu mua, test linh kiện, phân hạng máy, định giá (48h), tạo Device Passport. |
| **3** | Regular Buyer | `buyer@reloop.vn` | `12345678` | **`BUYER`** | Khách hàng: Duyệt sản phẩm marketplace, quản lý giỏ hàng, giữ chỗ máy (10 phút), thanh toán đơn hàng, gửi yêu cầu thu mua C2B. |
| **4** | Customer Support (Role) | *Có sẵn role `CSKH`* | - | **`CSKH`** | Chăm sóc khách hàng & hỗ trợ giải quyết khiếu nại. |

---

## 6. Danh Mục API Endpoints & RBAC Protection

### A. Authentication (`/api/auth/*`)
- `POST /api/auth/register` : Đăng ký tài khoản mới (Mặc định gán role `BUYER`).
- `POST /api/auth/login` : Đăng nhập & cấp phát Sanctum Token kèm danh sách roles.
- `POST /api/auth/logout` : Đăng xuất & thu hồi Token hiện tại (*Yêu cầu Auth*).
- `GET  /api/auth/profile` : Lấy thông tin tài khoản đang đăng nhập (*Yêu cầu Auth*).

### B. Admin Routes (`/api/admin/*` & `/api/v1/admin/*` - *Middleware: auth:sanctum + role:ADMIN*)
- `GET  /api/admin/dashboard` : Thống kê tổng quan sàn (users, devices, listings, orders, trade-ins, revenue).
- `GET  /api/admin/users` : Danh sách tất cả người dùng và vai trò liên kết.
- `POST /api/admin/users/assign-role` : Gán vai trò cho người dùng cụ thể.
- `POST /api/admin/product-models` : Thêm mới Product Model theo Brand và Category.
- `GET  /api/admin/orders` : Danh sách toàn bộ đơn hàng trên sàn.
- `GET  /api/admin/roles` : Danh sách vai trò trong hệ thống.
- `GET  /api/admin/payouts` : Danh sách các khoản giải ngân thu mua máy cũ.
- `POST /api/admin/payouts/{id}/approve` : Duyệt chi tiền (`PAID_OUT`) -> Tự động sinh `DeviceUnit` vào kho (`IN_STOCK`), cấp số Serial/IMEI, tạo Device Passport và mở vòng đời thiết bị.
- `POST /api/v1/admin/listings/publish` (hoặc `POST /api/admin/listings/{id}/publish`) : Kiểm tra thiết bị `IN_STOCK`, chuyển đổi trạng thái `Listing` sang `ACTIVE`, sẵn sàng hiển thị trên sàn B2C.

### C. Inspector Routes (`/api/inspector/*` - *Middleware: auth:sanctum + role:INSPECTOR*)
- `GET  /api/inspector/queue` : Hàng chờ các yêu cầu thu mua máy cũ cần kiểm định.
- `POST /api/inspector/inspections/start` : Bắt đầu quy trình kiểm định một máy cụ thể.
- `POST /api/inspector/inspections/{id}/tests` : Nhập kết quả chẩn đoán từng linh kiện (Màn hình, pin, camera, face ID,...).
- `POST /api/inspector/inspections/{id}/grade` : Chấm điểm phân hạng chất lượng (Grade A, Grade B,...).
- `POST /api/inspector/inspections/{id}/valuation` : Đưa ra báo giá thu mua chính thức (Có thời hạn 48 giờ).
- `POST /api/inspector/device-passports/snapshot` : Sinh phiên bản mới của Device Passport.
- `GET  /api/inspector/grading-policies` : Xem tiêu chuẩn phân hạng máy.

### D. Buyer & Marketplace Routes (`/api/buyer/*` & `/api/v1/buyer/*` - *Middleware: auth:sanctum + role:BUYER*)
- `GET  /api/buyer/listings` : Xem danh sách máy đang bán trên marketplace.
- `GET  /api/buyer/listings/{id}` : Xem chi tiết máy kèm dữ liệu Device Passport minh bạch.
- `GET  /api/buyer/cart` : Xem giỏ hàng cá nhân.
- `POST /api/buyer/cart/add` : Thêm máy vào giỏ hàng.
- `POST /api/buyer/cart/remove` : Xóa máy khỏi giỏ hàng.
- `POST /api/buyer/listings/{id}/reserve` : Giữ chỗ độc quyền máy trong **10 phút** để tiến hành thanh toán.
- `POST /api/buyer/checkout` (hoặc `/api/v1/buyer/checkout`) : Chốt mua máy, sinh đơn hàng và bản ghi thanh toán.
- `GET  /api/buyer/orders` : Lịch sử mua hàng của người dùng.
- `POST /api/v1/buyer/orders/{id}/pay` (hoặc `/api/buyer/orders/{id}/pay`) : Sinh URL/QR thanh toán Sandbox (MoMo / VNPay / Banking Simulation) cho đơn hàng đang giữ chỗ.

### E. C2B Trade-in Workflow Routes (`/api/v1/trade-in/*` - *Middleware: auth:sanctum + role:BUYER*)
- `POST /api/v1/trade-in/submit` : Khai báo thiết bị -> Tự động tính giá sơ bộ (Preliminary Valuation) -> Tạo bản ghi Trade-in request (status: `SUBMITTED`).
- `POST /api/v1/trade-in/{id}/respond` : Khách hàng chấp nhận (`ACCEPT`) hoặc từ chối (`REJECT`) Giá cuối cùng (`Final Valuation`) trong vòng 48 giờ.
- `GET  /api/v1/trade-in/{id}` : Lấy chi tiết tiến trình kiểm định và báo giá yêu cầu thu mua.

### F. Payment Gateway Webhook (`POST /api/v1/payment/callback` & `/api/payment/callback`)
- Nhận kết quả thanh toán từ cổng thanh toán đối tác với cơ chế chống thanh toán trùng lặp (Idempotency Key) và tự động chuyển Quỹ đối soát hoàn tiền (`REFUND_PENDING`) nếu thanh toán quá hạn giữ chỗ.

---

## 7. Chạy Bộ Kiểm Thử Tự Động (Automated Testing)

Dự án đã tích hợp sẵn Feature Test toàn diện kiểm tra tính năng xác thực và phân quyền RBAC:

```bash
# Chạy bộ test tính năng Auth & Role Guard
php artisan test --filter=ReLoopTechAuthAndRoleTest
```

Kết quả:
```
PASS Tests\Feature\ReLoopTechAuthAndRoleTest
✓ admin can login and access admin dashboard
✓ admin forbidden from inspector routes
✓ inspector can access queue
✓ buyer cart and trade in
✓ unauthenticated request returns standard json
```

---

## 8. R05 - Chống tranh mua & bảo toàn lịch sử đơn hàng

Luồng reserve/checkout khóa pessimistic từng listing bằng `DB::transaction()` và
`lockForUpdate()`. Chỉ buyer đầu tiên nhận được reservation 10 phút; request
tranh mua sau nhận HTTP `409` với thông báo thiết bị đã được giữ chỗ hoặc đặt mua.

Reservation hết hạn được giải phóng bằng command:

```bash
php artisan reservations:expire
```

Command được scheduler chạy mỗi phút. Marketplace, reserve và checkout cũng
thực hiện lazy cleanup để không giữ thiết bị quá hạn khi scheduler chưa chạy.

Khi tạo order, `orders.snapshot_data` và các cột snapshot trong `order_items`
(`product_name`, `device_passport_code`, `unit_price`/`price_at_purchase`,
`serial_number`, `grade`, `specs_snapshot`) được ghi tại thời điểm mua. Vì vậy
thay đổi product master, giá listing hoặc passport version không làm thay đổi
lịch sử đơn cũ.

Chạy tiêu chí nghiệm thu R05:

```bash
php artisan test --filter=R05ConcurrencyAndOrderHistoryTest
```

---

## 9. C2B Trade-in Workflow - Quy Trình Thu Mua & Nhập Kho Máy Cũ

Quy trình thu mua khép kín bao gồm 4 giai đoạn cốt lõi:

1. **Khách hàng khai báo (Customer Declaration):**
   - Khách hàng gửi yêu cầu qua `POST /api/v1/trade-in/submit` kèm model, tình trạng tự đánh giá (`declared_condition`), dung lượng lưu trữ (`storage_gb`) và hình ảnh/video bằng chứng.
   - Hệ thống tự động kích hoạt thuật toán tính toán định giá sơ bộ (`preliminary_price`), sinh bản ghi `trade_in_requests` với trạng thái `SUBMITTED`.

2. **Kỹ thuật viên kiểm định (Inspector Diagnostic & Valuation):**
   - Kỹ thuật viên nhận máy từ hàng chờ `GET /api/inspector/queue`.
   - Bắt đầu kiểm định qua `POST /api/inspector/inspections/start` (`INSPECTING`).
   - Nhập checklist chẩn đoán phần cứng 360° (màn hình, pin, camera, cảm ứng...) qua `POST /api/inspector/inspections/{id}/tests`.
   - Chấm điểm phân hạng Grade (A/B/C) theo tiêu chuẩn qua `POST /api/inspector/inspections/{id}/grade`.
   - Phát hành báo giá chính thức Final Valuation qua `POST /api/inspector/inspections/{id}/valuation` (hiệu lực chính xác 48 giờ).

3. **Khách hàng phản hồi (Customer Response):**
   - Khách hàng phản hồi báo giá qua `POST /api/v1/trade-in/{id}/respond`.
   - Nếu quá 48 giờ, hệ thống từ chối phản hồi và chuyển trạng thái thành `EXPIRED`.
   - Nếu khách hàng chọn `ACCEPT`: Ghi nhận `QuoteDecision`, tạo bản ghi mua bán `Acquisition` (`ACQUIRED`), tạo bản ghi giải ngân `Payout` (`PENDING`).
   - Nếu khách hàng chọn `REJECT`: Chuyển trạng thái `REJECTED`, không sinh giải ngân.

4. **Quản trị viên duyệt chi & Nhập kho (Admin Payout & Stock Onboarding):**
   - Quản trị viên duyệt giải ngân qua `POST /api/admin/payouts/{id}/approve`.
   - Payout chuyển sang `PAID_OUT`, Acquisition hoàn tất `COMPLETED`.
   - Hệ thống **tự động sinh mới thực thể `DeviceUnit`** vào kho (`IN_STOCK`), cấp định danh `DeviceIdentifier` (Serial Number, IMEI), mở vòng đời thiết bị `LifecycleCycle` (`IN_STOCK`), tạo `CustodyRecord` (Kho/Warehouse) và cấp phát `DevicePassport` kèm `PassportVersion` snapshot.

Chạy tiêu chí nghiệm thu toàn bộ hành trình C2B Trade-in:

```bash
php artisan test --filter=C2BTradeInWorkflowTest
```

---

## 10. Giai Đoạn 3: B2C Checkout & Tích Hợp Thanh Toán Sandbox Kèm Xử Lý Ngoại Lệ

Giai đoạn 3 hiện thực hóa chu trình mua sắm máy tuần hoàn từ kho đã kiểm định và xử lý các tình huống phức tạp trong thanh toán:

1. **Duyệt đăng bán thiết bị từ kho thu mua (`publishListing`):**
   - Quản trị viên/Kỹ thuật viên duyệt thiết bị đạt chuẩn `IN_STOCK` (đã qua thẩm định và cấp Passport) lên sàn Marketplace.
   - Endpoint: `POST /api/v1/admin/listings/publish`
   - Thiết bị chuyển trạng thái kho sang `AVAILABLE`, tạo/cập nhật `Listing` sang `ACTIVE`.

2. **Khởi tạo thanh toán Sandbox:**
   - Người mua tạo đơn qua `POST /api/buyer/checkout` (giữ chỗ thiết bị độc quyền 10 phút).
   - Gọi `POST /api/v1/buyer/orders/{id}/pay` để sinh liên kết thanh toán (`payment_url`) và mã QR (`qr_code`) giả lập Sandbox (hỗ trợ MoMo, VNPay, Banking Simulation).
   - Tự động sinh `PaymentTransaction` với mã `TXN-...`.

3. **Xử lý 2 tình huống ngoại lệ bắt buộc:**
   - **a) Thanh toán lặp (Duplicate Callback):**
     Áp dụng cơ chế **Idempotency Key** độc nhất. Khi nhận callback lặp cho đơn hàng đã `PAID` hoặc transaction đã `SUCCESS`, hệ thống trả về HTTP 200 OK ngay lập tức với cờ `is_duplicate: true`, không cập nhật lại trạng thái và không nhân đôi giao dịch.
   - **b) Thanh toán muộn (Late Payment / Overdue Reservation Conflict):**
     Nếu webhook thanh toán thành công gửi đến sau khi thời gian giữ chỗ 10 phút đã hết hạn VÀ thiết bị đã được giải phóng về sàn hoặc đã được người khác đặt mua:
     - Hệ thống **bảo toàn tính bất biến**: Giữ nguyên trạng thái `EXPIRED` của đơn cũ, không ghi đè thành `PAID` và không chuyển quyền sở hữu máy.
     - Tự động ghi nhận giao dịch vào **Quỹ đối soát hoàn tiền (`REFUND_PENDING`)**, gắn lý do `LATE_PAYMENT_DEVICE_RELEASED` vào `payment_callbacks` để kế toán/CSKH xử lý hoàn tiền minh bạch cho khách.

Chạy tiêu chí nghiệm thu Giai đoạn 3 (B2C & Payment Edge Cases):

```bash
php artisan test --filter=B2COrderAndPaymentEdgeCasesTest
```

Chạy toàn bộ bộ test tự động của nền tảng ReLoop Tech:

```bash
php artisan test
```

---

## 11. Vietnamese Market Grading Scale

The grading policy uses dual labels for international and Vietnamese buyers:

| Code | International label | Vietnamese label |
|---|---|---|
| `GRADE_A_PLUS` | 99% / Like New Plus | 99% Like New |
| `GRADE_A` | 98% / Excellent | 98% Trầy nhẹ |
| `GRADE_B` | 95% / Bargain | 95% Cấn nhẹ |
| `GRADE_C` | 88% / As-Is | 88% Xước nhiều |

Passport and assistant responses expose `grade_code`, `grade_label_vn`, and
`grade_label_international`. The grading policy endpoint also returns both
labels and the normalized market criteria.

## 12. R22 - Passport Assistant & Device Second Life Cycle

### Passport Assistant

API assistant đọc dữ liệu realtime từ Device Passport, PassportVersion,
Inspection, TestResult và GradeAssessment. Assistant chỉ trả lời trên dữ liệu
đã được kiểm định; nếu hồ sơ thiếu thông tin, hệ thống nêu rõ là chưa có dữ
liệu thay vì tự suy đoán:

```http
POST /api/v1/assistant/chat-passport
Authorization: Bearer <token>
Content-Type: application/json

{
  "device_passport_id": "<passport-uuid>",
  "question": "Máy này pin còn bao nhiêu và đã thay linh kiện gì chưa?"
}
```

### Second Life Cycle

Inspector có thể khởi tạo vòng đời thứ hai bằng:

```http
POST /api/inspector/device-units/{deviceUnitId}/second-life
Authorization: Bearer <inspector-token>
Content-Type: application/json

{
  "snapshot_data": {
    "grade": "GRADE_B",
    "origin": "SECOND_TRADE_IN"
  }
}
```

DeviceUnit và serial/IMEI được giữ nguyên. Cycle cũ chuyển `COMPLETED`,
custody records cũ được ẩn danh, PassportVersion cũ chuyển `FROZEN`, và hệ
thống tạo cycle cùng PassportVersion mới với `cycle_number = 2`.

---

## 13. Khai Báo Trắc Nghiệm 3 Bước Chuẩn KEH & Instant Valuation Engine

Quy trình thẩm định sơ bộ thiết bị cũ (C2B Trade-in) được xây dựng theo benchmark **KEH.com** với trắc nghiệm 3 bước:

### 1. Bộ Danh Mục Trắc Nghiệm Chuẩn:
- **Bước 1 (Ngoại hình - Cosmetic Condition):**
  - `LIKE_NEW_99`: 99% / Like New (Vỏ đẹp không trầy xước, zin nguyên bản). Hệ số: 100%.
  - `MINOR_SCRATCH_98`: 98% / Trầy dăm nhẹ (Xước góc rất nhỏ, tổng thể đẹp). Hệ số: 90%.
  - `HEAVY_SCRATCH_95`: 95% / Trầy xước nhiều (Có vết xước rõ hoặc cấn viền nhẹ). Hệ số: 80%.
  - `DENTED_88`: 88% / Cấn móp sâu (Vỏ xước nhiều hoặc móp cạnh). Hệ số: 65%.
- **Bước 2 (Màn hình & Linh kiện):**
  - Màn hình (`screen_status`): `ORIGINAL_INTACT` (Zin 100%), `SCRATCHED` (Trầy xước 93%), `REPLACED` (Đã thay màn 80%).
  - Pin (`battery_status`): `HEALTH_ABOVE_85` (Pin zin tốt 100%), `HEALTH_BELOW_85` (Chai pin 92%), `REPLACED` (Pin thay mới 95%).
- **Bước 3 (Phụ kiện đi kèm - Accessories):**
  - `FULL_BOX`: Fullbox trùng IMEI (+300.000 đ).
  - `CABLE_ONLY`: Chỉ có cáp sạc (0 đ).
  - `NO_ACCESSORY`: Máy trần (-200.000 đ).

### 2. Endpoints Báo Giá Tức Thì & Tiếp Nhận:
- **Tính giá sơ bộ tức thì (Preview không lưu DB):**
  ```http
  POST /api/v1/trade-in/estimate
  Authorization: Bearer <buyer-token>
  Content-Type: application/json

  {
    "model_id": 1,
    "cosmetic_condition": "LIKE_NEW_99",
    "screen_status": "ORIGINAL_INTACT",
    "battery_status": "HEALTH_ABOVE_85",
    "accessories": "FULL_BOX",
    "storage_gb": 256
  }
  ```
- **Gửi đơn thu mua máy cũ (Lưu DB & Khởi tạo Vận đơn):**
  ```http
  POST /api/v1/trade-in/submit
  Authorization: Bearer <buyer-token>
  Content-Type: application/json

  {
    "model_id": 1,
    "cosmetic_condition": "LIKE_NEW_99",
    "screen_status": "ORIGINAL_INTACT",
    "battery_status": "HEALTH_ABOVE_85",
    "accessories": "FULL_BOX",
    "storage_gb": 256,
    "delivery_method": "DOOR_TO_DOOR_PICKUP",
    "pickup_address": "123 Đường Lê Lợi, Bến Nghé, Quận 1, TP.HCM",
    "pickup_contact_name": "Nguyễn Văn Khách Hàng",
    "pickup_contact_phone": "0909123456"
  }
  ```

---

## 14. Logistics & Shopee Reverse Logistics (Hoàn Hàng Ngược C2B)

### 1. Phương Thức Vận Chuyển:
- `DOOR_TO_DOOR_PICKUP`: Shipper ReLoop đến tận nhà lấy máy.
- `DROP_OFF`: Khách hàng tự gửi máy tại điểm giao dịch bưu cục ReLoop Drop-off Point.
- Tự động sinh mã vận đơn `tracking_code` (dạng `RLT-SP-XXXXXX`) ngay khi tiếp nhận đơn.

### 2. Lộ Trình Vận Chuyển Real-Time (Tracking Timeline):
```
[PICKUP_SCHEDULED] -> [IN_TRANSIT] -> [WAREHOUSE_RECEIVED] -> [IN_INSPECTION] -> [FINAL_QUOTE_PENDING]
```
- Tra cứu lộ trình: `GET /api/v1/trade-in/{id}/tracking` hoặc `GET /api/v1/logistics/tracking/{trackingCode}`.

### 3. Shopee Reverse Logistics (Khi Khách Hàng Bấm REJECT Báo Giá):
Khi khách hàng gửi `POST /api/v1/trade-in/{id}/respond` với `decision = "REJECT"`:
1. `CustodyRecord` tự động chuyển trạng thái `RETURN_PENDING`.
2. Tạo đơn trả hàng ngược `ReverseShipment` với mã vận đơn `RLT-REV-XXXXXX` qua hãng vận chuyển `Shopee Xpress / ReLoop Logistics`.
3. Điểm giao trả tự động trích xuất từ địa chỉ lấy hàng ban đầu của khách hàng.
4. Ghi nhận `rejection_reason` và ghi vết kiểm toán minh bạch (`audit_note`) trong `QuoteDecision` và `ReverseShipment`.

---

## 15. Chuẩn Hóa API Response Cho Giao Diện Next.js

Hệ thống tối ưu hóa 100% dữ liệu JSON cho các màn hình Frontend Next.js:

### 1. B2C Cart & Checkout (Sticky Bottom Bar & 10-Minute Timer):
Endpoint `GET /api/buyer/cart` trả về:
```json
{
  "success": true,
  "data": {
    "cart_id": "...",
    "expires_at": "2026-10-27T12:20:00.000000Z",
    "sticky_bottom_bar": {
      "item_count": 1,
      "total_price": 24500000,
      "formatted_total_price": "24.500.000 đ",
      "can_checkout": true,
      "expires_at": "2026-10-27T12:20:00.000000Z",
      "reservation_countdown_seconds": 600,
      "has_active_reservation": true
    },
    "items": [...]
  }
}
```

### 2. Trang Chi Tiết Sản Phẩm B2C (Tab Device Passport Checklist & % Badge):
Endpoint `GET /api/buyer/listings/{id}` trả về:
```json
{
  "success": true,
  "data": {
    "listing_id": "...",
    "price": 24500000,
    "grade_code": "GRADE_A_PLUS",
    "grade_label_vn": "99% Like New",
    "device_passport_tab": {
      "grade_badge": {
        "grade_code": "GRADE_A_PLUS",
        "grade_label_vn": "99% Like New",
        "grade_label_international": "99% / Like New Plus",
        "badge_text": "99% Like New"
      },
      "checklist": [
        { "component_name": "Pin", "status": "PASS", "is_original": true, "note": "Pin Zin 98%" },
        { "component_name": "Màn hình", "status": "PASS", "is_original": true, "note": "Màn hình Zin nguyên bản" },
        { "component_name": "Camera", "status": "PASS", "is_original": true, "note": "Lấy nét nhanh" }
      ],
      "passport_code": "PASS-XXXXXXXX",
      "verified_at": "..."
    }
  }
}
```

### 3. Trang Quản Lý Đơn Trade-In C2B (Shopee Vertical Timeline):
Endpoint `GET /api/v1/trade-in/{id}` trả về mảng `tracking_timeline`:
```json
{
  "success": true,
  "data": {
    "request_id": "...",
    "tracking_code": "RLT-SP-ABC123",
    "delivery_method": "DOOR_TO_DOOR_PICKUP",
    "logistics_status": "PICKUP_SCHEDULED",
    "tracking_timeline": [
      {
        "status": "PICKUP_SCHEDULED",
        "title": "Đã lên lịch lấy hàng",
        "description": "Shipper ReLoop đã lên lịch đến tận nơi nhận máy...",
        "location": "Trung tâm xử lý ReLoop Hub",
        "event_time": "2026-10-27T12:00:00.000000Z"
      }
    ]
  }
}
```

---

## 16. Kiểm Thử Hệ Thống (Automated Test Verification)

Hệ thống sở hữu bộ test suite tự động 31 bài kiểm thử Feature & Unit:

```bash
php artisan test
```

### Kết Quả Kiểm Thử (100% Pass):
```text
   PASS  Tests\Unit\ExampleTest
   PASS  Tests\Feature\AssistantAndDeviceLifecycleTest (2 tests)
   PASS  Tests\Feature\B2COrderAndPaymentEdgeCasesTest (4 tests)
   PASS  Tests\Feature\C2BLogisticsAndReverseShipmentTest (2 tests)
   PASS  Tests\Feature\C2BTradeInWorkflowTest (6 tests)
   PASS  Tests\Feature\ExampleTest (1 test)
   PASS  Tests\Feature\FrontendResponseStandardizationTest (3 tests)
   PASS  Tests\Feature\KEHTradeInQuestionnaireTest (4 tests)
   PASS  Tests\Feature\R05ConcurrencyAndOrderHistoryTest (3 tests)
   PASS  Tests\Feature\ReLoopTechAuthAndRoleTest (5 tests)

  Tests:    31 passed (274 assertions)
  Duration: 2.40s
```

---

## 17. Bản Quyền & Giấy Phép
Dự án được xây dựng và phát triển dưới giấy phép mã nguồn mở [MIT License](LICENSE).

Quy trình tìm kiếm, checkout có địa chỉ/email, COD, QR, đối soát và cấu hình hộp thư local được ghi tại [docs/checkout-and-payments.md](docs/checkout-and-payments.md). Hộp thư thử nghiệm: http://127.0.0.1:8025.

Chọn hạng/so sánh máy, tư vấn nhân viên, biên tập bài viết, nguồn giá sơ bộ và trò chơi thưởng: [docs/discovery-advice-and-learning.md](docs/discovery-advice-and-learning.md). Tài liệu phân biệt rõ trợ lý tra cứu hiện tại với RAG vector + LLM chưa cấu hình.

Chuyên mục kiến thức theo cấu trúc KEH, danh mục/thẻ, ảnh biên tập, email xác nhận/hủy đăng ký và hướng dẫn so sánh: [docs/journal-and-comparison.md](docs/journal-and-comparison.md).

Trang chủ và cửa hàng riêng, menu nhiều cột, bộ lọc lưu theo URL: [docs/home-shop-and-navigation.md](docs/home-shop-and-navigation.md).

Chatbot RAG có nguồn, Gemini/OpenAI/Ollama, tra cứu đơn riêng và chuyển nhân viên: [docs/assistant-and-rag.md](docs/assistant-and-rag.md). Khi chưa có key hoặc model lỗi, trợ lý dùng chế độ tra cứu có nguồn.

Khảo sát tích hợp vận chuyển GHN/GHTK, phí checkout, vận đơn, callback, COD và chuyển hoàn: [docs/carrier-integration-proposal.md](docs/carrier-integration-proposal.md). Tích hợp GHN staging đã có riêng tại [docs/ghn-staging-integration.md](docs/ghn-staging-integration.md); không gọi shipper thật.

## Chi trả thu mua cho người bán

Xem [quy trình tham khảo KEH và chi trả tại Việt Nam](docs/trade-in-payouts-keh.md). Người bán bổ sung tài khoản nhận tiền trong hồ sơ thu mua. Admin mở `/admin/payouts`, khóa người nhận để tạo VietQR, chuyển khoản thực tế bằng app ngân hàng rồi ghi nhận mã giao dịch và serial để nhập kho. Tạo QR chưa xác nhận đã chuyển tiền; route `/approve` cũ cũng yêu cầu đầy đủ dữ liệu đối soát.

Kiểm tra giao diện hai phía bằng `npm run test:payouts` với dữ liệu riêng được dọn sau khi thử. Không thực hiện chuyển khoản thật trong bài test.

## GHN staging cho đồ án

Checkout chọn địa chỉ hai cấp, tính phí qua API GHN staging, áp voucher/ví; admin cân đo, tạo/in/hủy vận đơn và khách theo dõi tiến độ. Có webhook và job dự phòng trong container scheduler, chỉ đọc trạng thái staging. Xem [cấu hình và quy trình GHN](docs/ghn-staging-integration.md).

Chạy `docker compose up -d scheduler` cho đồng bộ định kỳ, `npm run test:ghn` cho bài kiểm thử dùng GHN staging thật. Không dùng token production; gateway không có máy chủ giao hàng live. GHN thử nghiệm độc lập với SePay Live: chọn COD để test không chuyển tiền.

## Vận chuyển thu mua C2B tham chiếu KEH

Đã bổ sung GHN staging cho hai chiều khách → kho và kho → khách sau khi từ chối báo giá. Khách xác nhận địa chỉ trong hồ sơ; admin tính phí, tạo/in/đồng bộ/hủy vận đơn tại khu vận hành. Kho xác nhận đúng thiết bị sau khi GHN giao kiện mới kiểm định. Cả hai chiều COD=0, không tự chi trả thu mua và không gọi shipper thật. Dùng chung webhook GHN hiện có.

Xem [căn cứ KEH, chính sách và hướng dẫn C2B](docs/c2b-ghn-keh.md). Kiểm thử trình duyệt: `npm run test:c2b-shipping`.

## Hậu mãi B2C tham khảo Shopee

Đã nối GHN staging cho hàng khách gửi trả, tách hãng giao kiện → kho nhận → kiểm tra serial/IMEI → hoàn tiền. Có hạn trả hàng, gia hạn, bổ sung bằng chứng, nhận tiền ngân hàng được mã hóa, QR riêng cho admin và hoàn phần ví đúng nguồn. Đơn hủy dùng cùng quy trình người nhận/đối soát. Có yêu cầu chuyển hoàn GHN cho đơn đang vận chuyển ở trạng thái hãng cho phép.

Xem [quy trình, căn cứ Shopee, chính sách và cách kiểm thử](docs/customer-after-sales-shopee.md). Khách vào `/orders` hoặc `/returns`; admin vào `/admin/returns` và `/admin/orders`. Dùng chung webhook GHN đã cấu hình. Tiền ngân hàng do admin chuyển thực tế rồi xác nhận, chưa có API tự chuyển tiền. Kiểm thử staging: `npm run test:after-sales`; không chuyển tiền ngân hàng trong bài test.

## Nhập catalog từ CSV

Trang quản trị: `/admin/imports`. Hỗ trợ xem trước CSV 28 cột, cảnh báo từng dòng, lưu catalog nguồn, cập nhật không tạo trùng và tạo mẫu demo local/testing. Lô v2 đã nhập gồm 500 bản ghi nguồn và 282 máy demo đủ điều kiện. Chi tiết trong [docs/catalog-import.md](docs/catalog-import.md).
