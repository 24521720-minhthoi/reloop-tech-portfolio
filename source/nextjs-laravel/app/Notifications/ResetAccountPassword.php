<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetAccountPassword extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('checkout.frontend_url'), '/').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)
            ->subject('Đặt lại mật khẩu tài khoản ReLoop')
            ->greeting('Xin chào '.$notifiable->full_name.',')
            ->line('ReLoop nhận được yêu cầu đặt lại mật khẩu cho tài khoản của bạn.')
            ->action('Đặt lại mật khẩu', $url)
            ->line('Liên kết chỉ sử dụng một lần và hết hạn sau '.config('auth.passwords.users.expire').' phút.')
            ->line('Nếu bạn không gửi yêu cầu này, bạn có thể bỏ qua email. Mật khẩu hiện tại vẫn được giữ nguyên.')
            ->salutation('ReLoop Tech');
    }
}
