<?php
return [
    'daily_budget' => 500000, 'minimum_order' => 500000,
    'prizes' => [
        ['kind' => 'SHIPPING', 'amount' => 5000, 'weight' => 50, 'label' => 'Voucher giao hàng 5.000đ'],
        ['kind' => 'SHIPPING', 'amount' => 10000, 'weight' => 30, 'label' => 'Voucher giao hàng 10.000đ'],
        ['kind' => 'WALLET', 'amount' => 10000, 'weight' => 15, 'label' => 'Ví ReLoop 10.000đ'],
        ['kind' => 'WALLET', 'amount' => 20000, 'weight' => 5, 'label' => 'Ví ReLoop 20.000đ'],
    ],
    'questions' => [
        ['id'=>'activation','question'=>'iPhone vẫn bị khóa với tài khoản của chủ cũ. Bạn nên làm gì?', 'options'=>['Mua ngay vì giá rẻ','Yêu cầu chủ cũ gỡ Khóa kích hoạt trước khi mua','Đăng xuất tài khoản của mình'], 'answer'=>1,'explanation'=>'Không nên mua thiết bị còn Khóa kích hoạt; cần chủ sở hữu hợp lệ gỡ khóa.','source'=>'https://support.apple.com/vi-vn/108794'],
        ['id'=>'battery','question'=>'Một chiếc máy có vỏ rất đẹp có chắc pin còn tốt không?', 'options'=>['Có, vỏ đẹp là pin mới','Không, cần xem kết quả kiểm định pin riêng','Chỉ cần xem màu máy'], 'answer'=>1,'explanation'=>'Ngoại hình và tình trạng pin là hai thông tin khác nhau. Hãy đọc hồ sơ của đúng chiếc máy.','source'=>'/advice/doc-ho-so-may-cu'],
        ['id'=>'backup','question'=>'Trước khi gửi bán thiết bị, việc nào cần làm?', 'options'=>['Gửi kèm mật khẩu tài khoản','Chỉ tháo ốp lưng','Sao lưu và xóa dữ liệu theo hướng dẫn của hãng'], 'answer'=>2,'explanation'=>'Sao lưu trước, đăng xuất và xóa thiết bị đúng quy trình; không cung cấp mật khẩu cho người mua.','source'=>'https://support.apple.com/vi-vn/109511'],
        ['id'=>'passport','question'=>'Khi so sánh hai máy cùng model, nên ưu tiên kiểm tra gì?', 'options'=>['Chỉ xem ảnh quảng cáo','Giá, bộ nhớ và hồ sơ tình trạng của từng máy','Chỉ chọn tên gọi mới nhất'], 'answer'=>1,'explanation'=>'Máy cùng model có thể khác bộ nhớ, pin, lịch sử linh kiện, lỗi và giá.','source'=>'/advice/doc-ho-so-may-cu'],
        ['id'=>'estimate','question'=>'Báo giá thu mua sơ bộ có phải giá chốt cuối cùng không?', 'options'=>['Luôn là giá cuối cùng','Không; còn phụ thuộc kiểm định thực tế và xác nhận báo giá','Chat đồng ý là tự động bán máy'], 'answer'=>1,'explanation'=>'Chỉ chốt sau kiểm định và thao tác chấp nhận báo giá chính thức của khách.','source'=>'/advice/gia-thu-mua-duoc-tinh-the-nao'],
        ['id'=>'circular','question'=>'Cách nào giúp kéo dài vòng đời thiết bị?', 'options'=>['Bỏ máy còn hoạt động','Dùng, bảo dưỡng và chuyển nhượng có thông tin rõ ràng','Thay máy mỗi tuần'], 'answer'=>1,'explanation'=>'Sử dụng lâu hơn và chuyển nhượng minh bạch giúp thiết bị tiếp tục phục vụ người dùng mới.','source'=>'/advice/chon-dien-thoai-theo-nhu-cau'],
        ['id'=>'receipt','question'=>'Khi nhận máy, việc nào giúp xử lý sự cố rõ ràng hơn?', 'options'=>['Đối chiếu mã máy và lưu bằng chứng tình trạng khi mở kiện','Bỏ ngay toàn bộ giấy tờ','Chỉ kiểm tra vỏ hộp'], 'answer'=>0,'explanation'=>'Đối chiếu thiết bị với đơn/hồ sơ và lưu bằng chứng để hỗ trợ trao đổi khi phát sinh sai lệch.','source'=>'/advice/doc-ho-so-may-cu'],
    ],
];
