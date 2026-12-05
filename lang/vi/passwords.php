<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Thông báo đặt lại mật khẩu
    |--------------------------------------------------------------------------
    |
    | "sent" được trả về cho MỌI yêu cầu quên mật khẩu hợp lệ về định dạng,
    | dù email có tồn tại hay không (xem PasswordResetLinkRequestedResponse).
    |
    */

    'reset' => 'Mật khẩu của bạn đã được đặt lại. Vui lòng đăng nhập lại.',
    'sent' => 'Nếu email này đã được đăng ký, chúng tôi đã gửi liên kết đặt lại mật khẩu. Vui lòng kiểm tra hộp thư.',
    'throttled' => 'Vui lòng chờ trước khi thử lại.',
    'token' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.',
    'user' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.',

];
