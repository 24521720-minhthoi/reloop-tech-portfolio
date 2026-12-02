<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><title>Chi trả thu mua ReLoop</title></head>
<body style="margin:0;padding:28px;background:#fff;color:#142d3e;font:16px/1.8 Arial,sans-serif"><div style="max-width:640px;margin:auto;border:1px solid #c8dce7;padding:28px">
<h1>ReLoop Tech</h1><h2>{{ $paid ? 'Đã đối soát chi trả thu mua' : 'Đã ghi nhận xác nhận bán thiết bị' }}</h2>
<p>Thiết bị: {{ $trade->productModel?->model_name }}</p><p>Mã hồ sơ: {{ $trade->tracking_code ?: $trade->request_id }}</p>
<p>Số tiền theo báo giá đã xác nhận: <strong>{{ number_format($payout->amount,0,',','.') }}đ</strong></p>
@if($bankSummary)<p>Tài khoản nhận: {{ $bankSummary }}</p>@endif
@if($paid)<p>ReLoop đã ghi nhận chuyển khoản thành công theo đối soát của nhân viên.</p><p>Mã giao dịch: {{ $payout->payment_reference }}</p>
@else<p>{{ $bankSummary ? 'Khoản chi đang chờ thực hiện. Việc đồng ý bán chưa đồng nghĩa ngân hàng đã chuyển tiền.' : 'Hãy mở hồ sơ để bổ sung ngân hàng, số tài khoản và tên người nhận trước khi ReLoop thực hiện chi trả.' }}</p>@endif
<p><a href="{{ $requestUrl }}">Mở hồ sơ thu mua và theo dõi chi trả</a></p><p>Bạn cần đăng nhập đúng tài khoản. ReLoop không yêu cầu mật khẩu ngân hàng, OTP hoặc phí mở khóa để nhận tiền thu mua.</p>
</div></body></html>
