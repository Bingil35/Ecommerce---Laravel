# Kịch bản demo Kala (SCRUM-47)

Kịch bản đi theo 4 vai trò: khách vãng lai, khách hàng, quản trị viên, chủ shop. Mỗi bước ghi rõ **làm gì** và **kết quả mong đợi** để người demo kiểm tra trước buổi bảo vệ.

Trạng thái: 26/12/2026. Giỏ hàng (PR #19) đã vào `main`. Checkout, theo dõi đơn của khách và xử lý đơn tại shop nằm trong PR #20; đánh giá sản phẩm nằm trong PR #24. Cần merge hai PR này trước khi demo trên `main`.

## 1. Chuẩn bị (khoảng 5 phút)

```bash
php artisan migrate:fresh --seed            # xóa sạch dữ liệu, tạo vai trò và tài khoản test
php artisan db:seed --class=DemoSeeder      # dữ liệu demo đầy đủ (chạy lại không bị trùng)
php artisan storage:link                    # một lần, để hiện ảnh demo và ảnh shop
composer run dev                            # web + queue + vite (hoặc: npm run build && php artisan serve)
```

Trước khi build, đặt `APP_NAME=Kala` trong `.env` để tiêu đề trang và sidebar hiện "Kala" thay vì "Laravel".

Mở `http://127.0.0.1:8000`. Nên mở thêm một cửa sổ ẩn danh để đăng nhập hai vai trò cùng lúc (ví dụ khách hàng và chủ shop).

### Tài khoản demo

Mọi tài khoản dùng mật khẩu `password` và đã xác minh email.

| Vai trò        | Email                                                                                   | Dùng để                                                              |
| -------------- | --------------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| Quản trị viên  | `admin@kala.local`                                                                      | Duyệt shop, duyệt sản phẩm, danh mục, tài khoản                      |
| Chủ shop       | `shop-vai@kala.local`                                                                   | Shop "Xưởng Vải Hà Nội": biến thể, tồn kho, voucher, đơn và đánh giá |
| Chủ shop       | `shop-demo@kala.local`                                                                  | Shop "Kala Store": 6 sản phẩm trang chủ, 11 đánh giá                 |
| Khách hàng     | `khach@kala.local`                                                                      | Giỏ hàng có sẵn, 5 đơn ở đủ trạng thái, 1 đánh giá                   |
| Khách đánh giá | `minh-anh@kala.local`, `thu-ha@kala.local`, `gia-bao@kala.local`, `ngoc-lan@kala.local` | Mỗi người một đơn đã giao và đã đánh giá các sản phẩm trong đơn      |
| Người mở shop  | `ung-vien@kala.local`                                                                   | Hồ sơ "Tiệm Gốm Bát Tràng" đang chờ duyệt                            |

### Dữ liệu có sẵn

- Danh mục: Học tập, Mỹ phẩm, Điện tử, Thời trang (có danh mục con); banner trang chủ.
- Xưởng Vải Hà Nội: **Áo thun cotton Kala** (Màu Trắng/Đen × Size M/L, mỗi màu một ảnh, Đen-L còn 3 với ngưỡng cảnh báo 5), **Khăn lụa tơ tằm**, **Áo khoác gió hai lớp** (chờ admin duyệt).
- Voucher Kala Store: `GIAM10` (10%, tối đa 30.000₫), `DON500K` (50.000₫ cho đơn từ 500.000₫), `HETHAN` (đã hết hạn). Voucher Xưởng Vải: `VAI20K` (20.000₫, đã dùng 1/100).
- Khách `khach@kala.local`: giỏ có Kem chống nắng SPF50 × 2 (Kala Store) và Áo thun Trắng-L × 1 (Xưởng Vải); đơn **đã giao** (Samsung và Áo thun Trắng-M, áo đã đánh giá 5 sao), **đã hủy**, **đang giao** (Khăn lụa), **đã xác nhận** (Son môi), **chờ xác nhận**.
- Đánh giá: 16 đánh giá thật cho mọi sản phẩm đang bán, nên số sao ở trang chủ và trang sản phẩm khớp với mục đánh giá. Ví dụ Samsung Galaxy A56 5G: 4.5 (2 đánh giá), đánh giá của "L\*\*\*h" có 3 lượt hữu ích. Kala Store đã trả lời đánh giá 3 sao của Son môi; Xưởng Vải đã trả lời đánh giá 2 sao của Áo thun Trắng-L và còn 4 đánh giá chưa trả lời.
- Các bước shop xác nhận và bàn giao đơn được tạo bằng đúng chức năng của trang "Đơn hàng của shop", nên lịch sử đơn và thông báo cho khách đầy đủ.

## 2. Khách vãng lai (chưa đăng nhập)

| Bước | Làm gì                                                      | Kết quả mong đợi                                                                                                                            |
| ---- | ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| 2.1  | Mở trang chủ                                                | Banner, danh mục, thương hiệu, shop nổi bật, sản phẩm gợi ý và sản phẩm mới, kèm số sao thật                                                |
| 2.2  | Gõ "thun" ở ô tìm kiếm; sau đó bấm danh mục **Thời trang**  | Tìm kiếm ra "Áo thun cotton Kala"; danh mục Thời trang có Áo thun và Khăn lụa, **không** có "Áo khoác gió hai lớp" vì chưa được duyệt       |
| 2.3  | Mở "Áo thun cotton Kala"                                    | Đường dẫn danh mục, giá 149.000₫ có giá gốc gạch ngang và nhãn -25%, SKU, tồn kho, thuộc tính Màu/Size, mô tả, shop, sản phẩm cùng danh mục |
| 2.4  | Chọn màu **Đen**                                            | Ảnh lớn đổi sang màu đen, giá thành 159.000₫, SKU đổi theo                                                                                  |
| 2.5  | Chọn Size **L**                                             | Báo "Còn 3 sản phẩm"                                                                                                                        |
| 2.6  | Mở "Samsung Galaxy A56 5G", bấm "(2 đánh giá)" cạnh số sao  | Cuộn xuống mục "Đánh giá sản phẩm": 4.5/5, biểu đồ 5 sao 1 và 4 sao 1; tên người đánh giá được che (H\*\*\*o, L\*\*\*h)                     |
| 2.7  | Đổi "Sắp xếp" sang **Hữu ích nhất**; sau đó bấm thanh 5 sao | Đánh giá "Hữu ích (3)" của L\*\*\*h lên đầu; lọc 5 sao chỉ còn đánh giá đó                                                                  |
| 2.8  | Bấm "Hữu ích" ở một đánh giá                                | Chuyển sang trang đăng nhập (chỉ khách hàng đã đăng nhập mới bình chọn được)                                                                |
| 2.9  | Quay lại trang sản phẩm, bấm "Đăng nhập để mua hàng"        | Chuyển sang trang đăng nhập                                                                                                                 |

## 3. Khách hàng (`khach@kala.local`)

| Bước | Làm gì                                                                               | Kết quả mong đợi                                                                            |
| ---- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------- |
| 3.1  | Đăng nhập, bấm biểu tượng giỏ hàng                                                   | Giỏ chia theo 2 shop; tạm tính 469.000₫ (320.000₫ + 149.000₫)                               |
| 3.2  | Ở Kala Store nhập mã `HETHAN`                                                        | Báo voucher không khả dụng (đã hết hạn)                                                     |
| 3.3  | Nhập `DON500K`                                                                       | Báo "Mua thêm 180.000₫ để dùng mã này."                                                     |
| 3.4  | Bấm "Xem voucher của shop", chọn `GIAM10`                                            | Giảm 30.000₫ (10% của 320.000₫ là 32.000₫, bị giới hạn tối đa 30.000₫)                      |
| 3.5  | Ở Xưởng Vải nhập `vai20k` (chữ thường)                                               | Nhận mã, giảm 20.000₫; tổng cộng 419.000₫                                                   |
| 3.6  | Tăng Kem chống nắng lên 3                                                            | Tạm tính tăng, voucher được kiểm tra lại tự động                                            |
| 3.7  | Bấm "Mua hàng"                                                                       | Trang thanh toán: địa chỉ mặc định đã chọn, từng shop kèm voucher, thanh toán COD           |
| 3.8  | Bấm "Đặt hàng"                                                                       | Trang "Đặt hàng thành công" có mã đơn `DH…`; giỏ hàng trống                                 |
| 3.9  | Vào menu tài khoản → "Đơn hàng của tôi"                                              | Đơn mới ở đầu danh sách; các tab theo trạng thái: Chờ xác nhận, Đã xác nhận, Đang giao, ... |
| 3.10 | Mở đơn "chờ xác nhận" có Serum và Áo Đen-M, hủy phần Kala Store với lý do chọn nhanh | Phần đó chuyển "Đã hủy", tổng đơn giảm, lịch sử ghi lý do; phần Xưởng Vải vẫn chờ xác nhận  |
| 3.11 | Mở đơn "đã xác nhận" (Son môi)                                                       | Lịch sử có bước shop xác nhận; không còn nút "Hủy đơn" vì shop đã xác nhận                  |
| 3.12 | Mở đơn "đang giao" (Khăn lụa)                                                        | Lịch sử có hai bước của shop: xác nhận và bàn giao vận chuyển                               |
| 3.13 | Bấm "Đã nhận được hàng"                                                              | Chuyển "Đã giao", thanh toán thành "Đã thanh toán"                                          |
| 3.14 | Mở đơn "đã hủy"                                                                      | Lịch sử có lý do hủy; voucher ghi "đã hoàn lượt"                                            |
| 3.15 | Mở đơn "đã giao" có Samsung và Áo thun Trắng-M                                       | Áo thun ghi "Đã đánh giá 5★"; Samsung có nút "Đánh giá"                                     |
| 3.16 | Bấm "Đánh giá" ở Samsung, chọn 5 sao, viết vài dòng, gửi                             | Báo "Cảm ơn bạn đã đánh giá sản phẩm."; dòng hàng thành "Đã đánh giá 5★"                    |
| 3.17 | Mở trang Samsung Galaxy A56 5G                                                       | Đầu trang thành 4.7 (3 đánh giá); đánh giá mới ở đầu khi xếp "Mới nhất"                     |
| 3.18 | Bấm "Hữu ích" ở đánh giá của H\*\*\*o, bấm lại lần nữa                               | Thành "Hữu ích (1)" rồi về "Hữu ích"; tải lại trang vẫn giữ đúng trạng thái                 |
| 3.19 | Mở "Áo thun cotton Kala", bấm "Hữu ích" ở đánh giá của chính mình (T\*\*\*g)         | Báo "Bạn không thể thích đánh giá của chính mình."                                          |

## 4. Người mở shop và quản trị viên

| Bước | Làm gì                                                                                | Kết quả mong đợi                                                                        |
| ---- | ------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| 4.1  | Đăng nhập `ung-vien@kala.local`, vào "Đăng ký bán hàng"                               | Báo hồ sơ "Tiệm Gốm Bát Tràng" đang chờ duyệt                                           |
| 4.2  | Đăng nhập `admin@kala.local`, vào **Quản lý cửa hàng** (`/admin/shops`)               | Có "Tiệm Gốm Bát Tràng" ở trạng thái Chờ duyệt                                          |
| 4.3  | "Chi tiết và xét duyệt" → duyệt                                                       | Shop thành Đang hoạt động; tài khoản ứng viên được cấp quyền chủ shop và nhận thông báo |
| 4.4  | Ứng viên tải lại trang                                                                | Sidebar có "Cửa hàng của tôi", vào được hồ sơ shop                                      |
| 4.5  | Admin vào **Duyệt sản phẩm** (`/admin/product-reviews`), duyệt "Áo khoác gió hai lớp" | Sản phẩm hiện trên storefront và trong kết quả tìm kiếm                                 |
| 4.6  | Admin vào **Danh mục** (`/admin/catalog`) và **Tài khoản** (`/admin/users`)           | Quản lý danh mục/thương hiệu/banner/nhãn; khóa tài khoản thì người đó bị đăng xuất      |

## 5. Chủ shop (`shop-vai@kala.local`)

| Bước | Làm gì                                                                        | Kết quả mong đợi                                                                                                                                 |
| ---- | ----------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| 5.1  | Vào "Cửa hàng của tôi"                                                        | Hồ sơ shop; đổi logo/ảnh bìa được ngay, ảnh không hợp lệ bị từ chối                                                                              |
| 5.2  | Vào **Danh mục sản phẩm**, mở "Áo thun cotton Kala"                           | Trình sửa sản phẩm với thuộc tính, biến thể, giá, ảnh                                                                                            |
| 5.3  | Ở trang Danh mục sản phẩm, mở thẻ **Quản lý tồn kho**                         | Đen-L gắn nhãn "Tồn thấp"; cột "Đang giữ" khớp các đơn chưa giao                                                                                 |
| 5.4  | Bấm "Lịch sử" ở Áo Trắng-M                                                    | Thấy các mốc: tồn đầu kỳ, giữ hàng khi khách đặt, bán hàng (đã giao)                                                                             |
| 5.5  | Vào **Đơn hàng của shop**                                                     | Danh sách đơn có lọc trạng thái và tìm mã đơn; tab Chờ xác nhận có đơn 159.000₫ (Áo Đen-M của khách), và đơn 129.000₫ nếu đã đặt hàng ở bước 3.8 |
| 5.6  | Mở đơn 159.000₫, bấm "Xác nhận đơn" rồi "Bàn giao vận chuyển"                 | Trạng thái thành "Đã xác nhận" rồi "Đang giao", lịch sử ghi tên chủ shop                                                                         |
| 5.7  | Ở cửa sổ của khách, tải lại đơn đó                                            | Phần Xưởng Vải không còn nút "Hủy đơn", có nút "Đã nhận được hàng"                                                                               |
| 5.8  | Vào **Đánh giá sản phẩm**                                                     | Hộp "Đánh giá mới" liệt kê các đánh giá gần nhất; điểm trung bình 4.4, 5 đánh giá, 4 chưa trả lời; đánh giá 2 sao của Áo Trắng-L đã có phản hồi  |
| 5.9  | Tab "Chưa trả lời", trả lời đánh giá Khăn lụa của P\*\*\*à, bấm "Gửi trả lời" | Báo "Đã gửi trả lời đánh giá."; còn 3 chưa trả lời; trang Khăn lụa hiện "Phản hồi của Xưởng Vải Hà Nội"                                          |
| 5.10 | Đăng nhập `thu-ha@kala.local` ở cửa sổ khác, vào "Đơn hàng của tôi"           | Hộp "Phản hồi đánh giá": "Xưởng Vải Hà Nội đã trả lời đánh giá của bạn"; bấm vào thì mở mục đánh giá của Khăn lụa                                |
| 5.11 | Vào **Voucher của shop**                                                      | `VAI20K` đã dùng 1/100 (2/100 nếu đã đặt hàng ở bước 3.8); tạo được voucher mới                                                                  |
| 5.12 | Ở trang Danh mục sản phẩm, xem các thẻ tệp mẫu, xuất và **Nhập sản phẩm**     | Tải được file mẫu CSV/Excel, xuất danh sách hiện tại, nhập sản phẩm từ file                                                                      |

## 6. Phần kỹ thuật (nếu được hỏi)

- `composer ci:check`: chạy lint, kiểm tra kiểu TypeScript, PHPStan, test frontend và toàn bộ test PHP (hơn 900 test), giống CI trên GitHub.
- Giỏ hàng và checkout tính lại giá ở backend; đặt hàng giữ tồn kho và trừ lượt voucher trong một transaction; bấm đặt hai lần chỉ ra một đơn.
- Đánh giá chỉ được gửi cho sản phẩm trong đơn đã giao của chính khách, mỗi sản phẩm trong mỗi đơn một lần; số sao của sản phẩm và shop được tính lại ngay trong cùng transaction.
- Dữ liệu demo được tạo bằng chính các service của ứng dụng (giỏ hàng, checkout, xử lý đơn, đánh giá), nên tồn kho, voucher, lịch sử, thông báo và số sao luôn khớp; test `DemoSeederTest` kiểm tra điều này.
- Chi tiết cấu hình và giới hạn: xem `VAN-HANH-MVP.md`.

## 7. Chưa có trong bản demo

Chuông và trung tâm thông báo chung (SCRUM-102; hiện thông báo đơn hàng và phản hồi đánh giá xem ở "Đơn hàng của tôi", đánh giá mới xem ở trang "Đánh giá sản phẩm" của shop), sửa/xóa đánh giá và ảnh đánh giá, yêu thích, dashboard thống kê, voucher toàn sàn, thanh toán online, hạng thành viên và Kala Xu, Flash Sale.
