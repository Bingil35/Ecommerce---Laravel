# Kala: sàn thương mại điện tử (Laravel + React)

Đồ án môn Phần mềm nguồn mở nâng cao. Laravel 13, Inertia React, Fortify (đăng nhập bằng phiên), MySQL.

- **Khách hàng:** xem và tìm sản phẩm, chọn biến thể, giỏ hàng chia theo shop, voucher shop, đặt hàng COD, theo dõi, hủy và xác nhận đã nhận đơn, đánh giá sản phẩm đã mua và bình chọn đánh giá hữu ích, sổ địa chỉ, hồ sơ.
- **Chủ shop:** đăng ký shop, hồ sơ shop, sản phẩm nhiều biến thể và media, nhập/xuất CSV/Excel, tồn kho và cảnh báo tồn thấp, voucher, xác nhận và bàn giao đơn, trả lời đánh giá.
- **Quản trị:** duyệt shop và sản phẩm, quản lý tài khoản, danh mục, thương hiệu, banner, nhãn.

## Bắt đầu nhanh

```bash
composer setup                              # cài đặt, .env, migrate, build
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder      # dữ liệu demo, mật khẩu mọi tài khoản: password
composer run dev                            # http://localhost:8000
```

Tài khoản demo: `admin@kala.local`, `shop-vai@kala.local`, `shop-demo@kala.local`, `khach@kala.local` (xem đủ trong kịch bản demo).

## Tài liệu

- [HUONG-DAN-DEMO.md](HUONG-DAN-DEMO.md): kịch bản demo từng vai trò, kèm kết quả mong đợi.
- [VAN-HANH-MVP.md](VAN-HANH-MVP.md): yêu cầu hệ thống, cấu hình `.env`, cách chạy, quy tắc nghiệp vụ, giới hạn và backlog.

## Quy trình nhóm

Tạo nhánh từ `main` (tên ngắn, không ghi mã Jira) → commit → push → mở pull request → Bình duyệt và merge. Trước khi mở PR, chạy `composer ci:check`.
