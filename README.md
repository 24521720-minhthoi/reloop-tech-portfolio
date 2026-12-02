# ReLoop Tech

ReLoop Tech là đồ án nhóm về một cửa hàng thiết bị đã qua sử dụng. Hệ thống theo dõi từng chiếc máy từ thu mua, kiểm định và nhập kho đến niêm yết, bán lại và hậu mãi.

[Xem website demo](https://reloop-tech-zeta.vercel.app/) · [Xem trích đoạn kết quả thực hiện (PDF)](docs/reloop-tech-results.pdf)

![Trang chủ ReLoop Tech với hai lối vào mua và bán thiết bị](images/storefront.png)

## Những phần có minh chứng

| Luồng | Kết quả trình bày trong báo cáo |
| --- | --- |
| Thu mua và bán lại | Khai báo tình trạng, báo giá sơ bộ, kiểm định, báo giá chính thức, đối soát chi trả, nhập kho và công bố niêm yết. |
| Hồ sơ thiết bị | Mã máy và hồ sơ công khai theo từng niêm yết. Màn hình kho thử minh họa việc quản lý serial/IMEI và lịch sử hồ sơ. |
| Cửa hàng | Tại thời điểm ghi nhận, danh mục công khai hiển thị 500 sản phẩm. Trạng thái tồn kho của từng niêm yết được hiển thị riêng. |
| Thanh toán và giao nhận | Bản chạy thử minh họa bản ghi SePay sai số tiền, vận đơn GHN staging, cách áp dụng Ví ReLoop và phiếu hoàn tiền có mã đối soát. |
| Trợ lý | Gợi ý thiết bị theo ngân sách, dẫn về trang sản phẩm và tra cứu thông tin theo hồ sơ có nguồn. |

## Phạm vi kiểm chứng

Ảnh cửa hàng và trợ lý được chụp trên bản Zeta ngày 18/11/2026. Ảnh vận hành được chụp từ bản chạy thử Next.js và Laravel với SQLite và dữ liệu giả lập. Bộ kiểm thử cục bộ đạt **72 ca, 769 phép xác nhận**. Phần trợ lý xác minh hành vi tra cứu và giao diện phản hồi.

## Mã nguồn và hướng dẫn chạy

| Phiên bản | Nội dung |
| --- | --- |
| [Next.js và Laravel](source/nextjs-laravel/) | Bản nguồn có khu vận hành, tích hợp thanh toán, giao nhận và hậu mãi. Kèm giao diện, API, migration, seed, CSV 500 sản phẩm, bộ kiểm thử và tài liệu. Xem [hướng dẫn chạy](source/nextjs-laravel/README.md). |
| [Nguyên mẫu Vercel và Neon](source/vercel-neon-prototype/) | Bản Next.js với API tích hợp, PostgreSQL và dữ liệu mẫu. Xem [hướng dẫn chạy](source/vercel-neon-prototype/README.md). |
| [Bản demo Sites](source/sites-demo/) | Biến thể demo với giao diện, API, seed, cấu hình D1 và mã chạy trên Workers. Xem [hướng dẫn](source/sites-demo/README.md). |

Mỗi thư mục là một phiên bản độc lập trong workspace. Cài thư viện từ các tệp khóa đi kèm và dùng hướng dẫn cấu hình của đúng phiên bản. Các tích hợp bên ngoài cần cấu hình môi trường riêng. Mẫu cấu hình có thể dùng để tạo tệp `.env` cục bộ.

## Ảnh minh chứng

**Hồ sơ công khai của một máy Dell.** Bảng tình trạng ghi riêng thông số theo nguồn và những mục đang chờ cập nhật.

![Bảng hồ sơ PASS-BD85798B](images/device-passport.png)

**Trợ lý ReLoop.** Câu hỏi theo ngân sách trả về các máy đang bán, tình trạng và liên kết chi tiết.

![Trợ lý gợi ý điện thoại theo ngân sách](images/assistant.png)
