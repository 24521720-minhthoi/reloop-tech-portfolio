<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><title>Thông tin đơn hàng ReLoop</title></head>
<body style="margin:0;background:#fffaf6;color:#18110e;font:16px/1.7 Arial,sans-serif;padding:24px">
<div style="max-width:640px;margin:auto;background:#fff;border:1px solid #ead3c2;padding:28px">
    <h1 style="color:#c43c0b">RELOOP TECH</h1>
    <h2>{{ $paid ? 'ReLoop đã nhận thanh toán' : 'Cảm ơn bạn đã đặt hàng' }}</h2>
    <p>Xin chào {{ $order->shipping_address['name'] ?? 'bạn' }},</p>
    <p>Mã đơn hàng: <strong>{{ $order->order_id }}</strong></p>
    @if(!$paid)
    <p>{{ $order->payment_method === 'COD' ? 'Đơn COD đã được ghi nhận. Bạn thanh toán khi nhận hàng.' : 'Đơn đang chờ thanh toán. Vui lòng mở chi tiết đơn để xem QR và thời hạn thanh toán.' }}</p>
    @endif
    @if($order->payment_method === 'SANDBOX')<p><strong>ĐƠN THỬ NGHIỆM — không chuyển tiền thật.</strong></p>@endif
    <table style="width:100%;border-collapse:collapse"><tbody>
    @foreach($order->items as $item)
        <tr><td style="padding:12px 0;border-bottom:1px solid #ead3c2">{{ $item->product_name }}</td><td style="text-align:right">{{ number_format($item->price_at_purchase, 0, ',', '.') }}₫</td></tr>
    @endforeach
    @if($order->shipping_discount)<tr><td>Voucher giao hàng</td><td style="text-align:right">−{{ number_format($order->shipping_discount, 0, ',', '.') }}₫</td></tr>@endif
    @if($order->wallet_applied)<tr><td>Đã dùng Ví ReLoop</td><td style="text-align:right">−{{ number_format($order->wallet_applied, 0, ',', '.') }}₫</td></tr>@endif
    <tr><td>Phí vận chuyển</td><td style="text-align:right">{{ number_format($order->shipping_fee, 0, ',', '.') }}₫</td></tr>
    @if($order->shipping_discount)<tr><td>Voucher giao hàng</td><td style="text-align:right">-{{ number_format($order->shipping_discount, 0, ',', '.') }}₫</td></tr>@endif
    <tr><td><strong>Tổng thanh toán</strong></td><td style="text-align:right"><strong>{{ number_format($order->total_amount, 0, ',', '.') }}₫</strong></td></tr>
    </tbody></table>
    <h3>Thông tin nhận hàng</h3>
    <p>{{ $order->shipping_address['name'] ?? '' }} · {{ $order->shipping_address['phone'] ?? '' }}<br>
    {{ $order->shipping_address['address'] ?? '' }}, {{ $order->shipping_address['ward'] ?? '' }}, {{ $order->shipping_address['province'] ?? '' }}</p>
    @if($order->payment_expires_at && !$paid)<p>Hạn thanh toán: {{ $order->payment_expires_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }} (giờ Việt Nam).</p>@endif
    <p><a href="{{ $orderUrl }}" style="display:inline-block;background:#c43c0b;color:white;padding:12px 20px;text-decoration:none">Xem đơn hàng{{ !$paid && $order->payment_method !== 'COD' ? ' & thanh toán' : '' }}</a></p>
    <p style="font-size:14px">Bạn cần đăng nhập đúng tài khoản để xem đơn. Không cung cấp mật khẩu hoặc mã OTP cho bất kỳ ai.</p>
</div></body></html>
