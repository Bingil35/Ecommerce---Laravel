# Hướng dẫn vận hành và giới hạn MVP Kala (SCRUM-48)

Tài liệu ghi lại cách cài đặt, cấu hình, các quy tắc nghiệp vụ đang chạy và những phần còn để ở backlog sau 4 tuần làm dự án.

Trạng thái: 23/12/2026. Chi tiết sản phẩm (PR #18) và giỏ hàng (PR #19) đã vào `main`. Checkout, đơn hàng của khách và xử lý đơn tại shop nằm trong PR #20; đánh giá sản phẩm trong PR #24. Hai PR này chưa merge.

## 1. Yêu cầu hệ thống

| Thành phần | Phiên bản     | Ghi chú                                                                            |
| ---------- | ------------- | ---------------------------------------------------------------------------------- |
| PHP        | 8.4           | Cần `pdo_mysql` (hoặc `pdo_sqlite`), `fileinfo`, `zlib`. Không cần GD.             |
| Composer   | 2.x           |                                                                                    |
| Node.js    | 22.19 trở lên | Bản thấp hơn vẫn build được nhưng `npm run test:frontend` lỗi (thư viện `undici`). |
| MySQL      | 8.x           | Database `ecommerce_db`. SQLite dùng được để thử nhanh và chạy test.               |

Giới hạn tải lên của PHP (`php.ini`): `upload_max_filesize` từ **5M** và `post_max_size` từ **8M**. Ảnh shop và media sản phẩm tối đa 5 MB, ảnh đại diện tối đa 2 MB. PHP để mặc định 2M thì ảnh lớn hơn bị từ chối kèm thông báo rõ ràng.

## 2. Cài đặt lần đầu

```bash
composer setup          # cài thư viện, tạo .env, APP_KEY, migrate, storage:link, build frontend
```

Sau đó sửa `.env` theo mục 3 rồi chạy:

```bash
php artisan migrate --seed                  # bảng, vai trò, tài khoản test@example.com
php artisan db:seed --class=DemoSeeder      # dữ liệu demo đầy đủ, xem HUONG-DAN-DEMO.md
```

## 3. Cấu hình `.env`

| Biến                                                         | Giá trị gợi ý                  | Vì sao                                                                                                                               |
| ------------------------------------------------------------ | ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| `APP_NAME`                                                   | `Kala`                         | Tên trên tiêu đề trang, sidebar và email. Đổi xong phải build lại giao diện (`npm run build`)                                        |
| `APP_URL`                                                    | `http://localhost:8000`        | Đường dẫn trong email xác minh và đặt lại mật khẩu                                                                                   |
| `APP_LOCALE`                                                 | `vi`                           | Thông báo lỗi tiếng Việt                                                                                                             |
| `DB_CONNECTION`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `mysql`, `ecommerce_db`, ...   | Mật khẩu database chỉ đặt trong `.env` của từng máy                                                                                  |
| `SESSION_DRIVER`                                             | `database`                     | Đăng nhập bằng phiên và CSRF cùng domain; khóa tài khoản thì hủy được mọi phiên                                                      |
| `CACHE_STORE`                                                | `database`                     | Lựa chọn dòng hàng khi mở thanh toán lưu ở cache theo tài khoản (24 giờ, tối đa 10 lựa chọn); không dùng `array` ngoài lúc chạy test |
| `QUEUE_CONNECTION`                                           | `database`                     | Email xác minh và đặt lại mật khẩu gửi qua hàng đợi, **phải chạy queue worker**                                                      |
| `MAIL_MAILER`                                                | `log` (máy dev), `smtp` (thật) | Với `log`, link xác minh nằm trong `storage/logs/laravel.log`                                                                        |
| `AUTH_VERIFICATION_EXPIRE`, `AUTH_PASSWORD_RESET_EXPIRE`     | `60`                           | Số phút hiệu lực của link                                                                                                            |

Không bao giờ commit `.env`. Mỗi người tự điền mật khẩu database và khóa bí mật trên máy mình.

### Đăng nhập Google (chưa có trên `main`)

Story Google OAuth (SCRUM-6, các thẻ con SCRUM-11, 28 đến 31) đã gộp vào phạm vi lõi nhưng chưa có người nhận và chưa có mã nguồn. Khi làm, cấu hình đặt qua `.env`, không ghi vào code:

```env
GOOGLE_CLIENT_ID=...
GOOGLE_CLIENT_SECRET=...
GOOGLE_REDIRECT_URI=${APP_URL}/auth/google/callback
```

Đăng ký đúng `GOOGLE_REDIRECT_URI` trong Google Cloud Console cho từng môi trường. Theo tài liệu chức năng, đăng nhập Google không được tự cấp quyền chủ shop hay quản trị.

## 4. Chạy ứng dụng

| Mục đích                               | Lệnh                                                                                  |
| -------------------------------------- | ------------------------------------------------------------------------------------- |
| Phát triển (web, queue, vite cùng lúc) | `composer run dev`                                                                    |
| Chạy riêng từng phần                   | `npm run build`, `php artisan serve`, `php artisan queue:work --tries=3 --timeout=60` |
| Ảnh shop và ảnh demo hiển thị          | `php artisan storage:link` (một lần)                                                  |

Ảnh shop nằm trên disk `public` (`/storage/...`). Ảnh và video sản phẩm nằm trên disk `local` (riêng tư) và chỉ phát qua `/product-media/{id}`, có kiểm tra sản phẩm còn được bán.

## 5. Kiểm tra trước khi merge

```bash
composer ci:check       # lint + định dạng, kiểu TypeScript, PHPStan, test frontend, toàn bộ test PHP
```

CI trên GitHub chạy đúng lệnh này cho mỗi PR. Máy ít bộ nhớ có thể bị lint dừng giữa chừng (`memory allocation failed`); khi đó chạy `npx vp lint --threads 1`.

### Chạy test trên MySQL

CI chạy test trên SQLite, còn ứng dụng chạy MySQL. Khi sửa migration, khóa dòng hoặc câu SQL viết tay thì nên chạy thêm trên MySQL. Tạo hai database **chỉ dùng cho test**, vì mỗi lần chạy đều xóa hết bảng trong đó:

```sql
CREATE DATABASE kala_test;
CREATE DATABASE kala_test_concurrency;
```

Trong PowerShell (host, tài khoản và mật khẩu của `kala_test` lấy từ `.env`):

```powershell
$env:DB_CONNECTION = 'mysql'
$env:DB_DATABASE = 'kala_test'
$env:TEST_MYSQL_DATABASE = 'kala_test_concurrency'
$env:TEST_MYSQL_PASSWORD = '...'
php vendor/bin/phpunit tests/Feature/Database
```

`TEST_MYSQL_DATABASE` bật các test hai tiến trình và test rollback migration; thiếu biến này thì chúng tự bỏ qua. Có thể đặt thêm `TEST_MYSQL_HOST`, `TEST_MYSQL_PORT`, `TEST_MYSQL_USERNAME`. Chạy xong thì đóng cửa sổ PowerShell đó để các biến không ảnh hưởng lệnh khác.

Còn 7 test chưa qua trên MySQL vì viết theo cách SQLite trả kết quả, không phải lỗi ứng dụng: `PublicShopApiTest`, `PublicProductSearchRulesTest`, `AccountShopManagementTest`, `InventoryTest`, `CatalogImportTest` (mỗi file 1 test) và `AccountSecuritySessionTest` (2 test).

## 6. Quy tắc nghiệp vụ đang chạy

- **Vai trò:** khách hàng (CUSTOMER), chủ shop (SHOP_OWNER), quản trị (ADMIN). Quyền kiểm tra ở backend bằng middleware `role:`; admin đi qua mọi khu vực. Tài khoản bị khóa hoặc chưa xác minh email không dùng được chức năng cần đăng nhập.
- **Shop:** mỗi tài khoản một shop. Shop mới ở trạng thái chờ duyệt; admin duyệt thì shop hoạt động và chủ shop mới được cấp quyền SHOP_OWNER.
- **Sản phẩm được bán công khai** khi: sản phẩm đang bán, shop mở bán, danh mục (cả nhánh cha) và thương hiệu đang bật, còn ít nhất một biến thể đang bán có giá. Chỉ những sản phẩm này hiện ở trang chủ, tìm kiếm, chi tiết và được thêm vào giỏ.
- **Tồn kho:** tồn khả dụng = tồn − đang giữ. Đặt hàng chỉ **giữ** hàng; khách hủy thì **trả** phần giữ; khách xác nhận đã nhận thì **trừ hẳn** tồn và cộng số đã bán. Shop đổi trạng thái đơn không đụng tồn kho. Mọi thay đổi ghi vào lịch sử kho.
- **Giỏ hàng:** tối đa 999 mỗi dòng, không vượt tồn khả dụng, không mua hàng của shop mình. Giá, tồn và việc còn bán luôn đọc lại từ catalog. Khi đặt hàng, khách chọn các dòng muốn mua (tối đa 200 dòng mỗi lần, mặc định chọn sẵn); dòng chưa chọn ở lại giỏ. Mỗi lần bấm "Mua hàng" lưu lựa chọn theo một mã riêng, nên mở thanh toán ở nhiều tab hoặc bấm cùng lúc không làm mất lựa chọn nào. Danh sách voucher của shop tải lại mỗi khi tạm tính của shop đổi.
- **Voucher shop:** kiểm tra trạng thái, thời hạn, đơn tối thiểu, mức giảm tối đa và hạn mức. Xem thử không trừ lượt; lượt chỉ bị trừ khi đặt hàng và được hoàn khi khách hủy phần đơn đó.
- **Đặt hàng COD:** tính lại toàn bộ ở backend trong một transaction; tổng tiền đổi so với lúc khách xem thì từ chối để khách xem lại. Tiền giảm chia xuống từng dòng theo tỷ lệ, khớp đến từng xu.
- **Trạng thái đơn con:** chờ xác nhận → đã xác nhận → đang giao → đã giao, hoặc đã hủy. Chủ shop chuyển từng bước một ở trang "Đơn hàng của shop" (xác nhận, rồi bàn giao vận chuyển), mỗi bước ghi lịch sử và gửi thông báo cho khách; khách bấm "Đã nhận được hàng" để chuyển sang đã giao. Khách chỉ tự hủy khi còn chờ xác nhận và phải nêu lý do; mỗi lần hủy ghi hồ sơ kiểm toán có điểm rủi ro (theo số lần hủy trong 7/30 ngày và tốc độ hủy). Đơn COD thành "đã thanh toán" khi mọi phần chưa hủy đã giao, dù khách nhận hàng trước rồi hủy phần còn lại hay ngược lại.
- **Đánh giá sản phẩm:** chỉ khách hàng đánh giá được, chỉ sản phẩm trong đơn con đã giao của chính mình, mỗi biến thể trong mỗi đơn một lần; 1 đến 5 sao, nhận xét không bắt buộc (tối đa 1000 ký tự). Số sao trung bình và số lượt của sản phẩm và shop được tính lại ngay. Tên người đánh giá được che (ví dụ "L\*\*\*h"), phân loại hiển thị lấy từ lúc đặt hàng. Mỗi khách thích một đánh giá một lần, không tự thích đánh giá của mình. Chủ shop trả lời mỗi đánh giá một lần. Chủ shop nhận thông báo khi có đánh giá mới, khách nhận thông báo khi shop trả lời. Đánh giá cho cùng một shop được ghi lần lượt (khóa dòng shop), nên điểm trung bình không sai khi nhiều khách đánh giá cùng lúc.

## 7. Chính sách chưa triển khai: hạng thành viên, Kala Xu, Flash Sale

Các phần này là **tùy chọn** và chưa có trong mã nguồn (epic SCRUM-5 và SCRUM-7, đều To Do). Định hướng theo Jira khi làm tiếp:

- **Hạng thành viên** (SCRUM-12): xét theo số đơn thành công và tổng chi tiêu trong 12 tháng gần nhất, tính lại khi đơn hoàn tất hoặc hoàn tiền; ngưỡng hạng đặt trong dữ liệu cấu hình.
- **Kala Xu** (SCRUM-13): cộng xu khi đơn hoàn tất và khi đánh giá được duyệt, có sổ giao dịch chống cộng lặp; đổi xu lấy voucher có hạn mức; hoàn xu khi đơn bị hủy.
- **Flash Sale** (SCRUM-14, 15): chiến dịch theo khung giờ, giá và quota riêng cho từng biến thể, giới hạn mỗi khách; checkout kiểm tra thời gian, giá và quota trong transaction để không bán vượt; hoàn quota khi đơn hủy.

## 8. Giới hạn hiện tại của MVP

- Thanh toán chỉ có COD; chưa có cổng thanh toán online và phí vận chuyển.
- Shop chưa hủy hay từ chối được đơn; khách cũng chưa yêu cầu trả hàng hoặc hoàn tiền.
- Chưa có chuông và trung tâm thông báo chung (SCRUM-102 đang làm). Thông báo vẫn ghi vào bảng `notifications`; khách xem cập nhật đơn hàng và phản hồi đánh giá ở "Đơn hàng của tôi", chủ shop xem đánh giá mới ở trang "Đánh giá sản phẩm".
- Đánh giá chưa sửa/xóa được, chưa đính kèm ảnh, admin chưa ẩn được đánh giá vi phạm. Sản phẩm ngừng bán thì mục đánh giá ẩn theo sản phẩm; biến thể đã bị xóa thì không đánh giá được nữa.
- Yêu thích, đã xem gần đây và theo dõi shop mới có API trên `main`, chưa có giao diện (SCRUM-86, PR #30 đang mở cho trang yêu thích). Chưa có dashboard shop và admin (SCRUM-134 đang làm, SCRUM-150), voucher toàn sàn (SCRUM-146), hộp thư khách hàng tại shop (SCRUM-130).
- Voucher đã chọn ở giỏ chỉ là tính thử, mất khi tải lại trang; trang thanh toán tính lại.
- Gợi ý tỉnh/xã trong hồ sơ shop lấy từ dịch vụ ngoài (tinhthanhpho.com); dịch vụ lỗi thì người dùng vẫn tự gõ được.
- Tìm kiếm trên SQLite không phân biệt hoa thường với chữ có dấu (ví dụ "áo" không khớp "Áo"); MySQL không bị.
- Bảng `couponredemtions` chưa có khóa ngoại sang `orders`/`suborders` (giữ tương thích test của SCRUM-122); dữ liệu vẫn khớp vì ghi trong cùng transaction.

## 9. Backlog sau 4 tuần

Theo Jira ngày 23/12/2026.

| Nhóm             | Story                                                                                          | Người phụ trách | Trạng thái                              |
| ---------------- | ---------------------------------------------------------------------------------------------- | --------------- | --------------------------------------- |
| Chờ merge        | SCRUM-90 Giỏ hàng, voucher và checkout COD                                                     | Quân            | In Review (giỏ hàng đã merge, còn #20)  |
|                  | SCRUM-94 Theo dõi và xử lý vòng đời đơn hàng                                                   | Quân            | In Review (trong #20)                   |
|                  | SCRUM-126 Xử lý đơn hàng tại shop                                                              | Bình            | Done (trong #20)                        |
|                  | SCRUM-98 Đánh giá, thích và phản hồi sản phẩm                                                  | Quân            | Chờ review (PR #24)                     |
| Lõi còn đang làm | SCRUM-86 Yêu thích, đã xem, shop theo dõi                                                      | Việt            | In Review (API đã merge, còn giao diện) |
|                  | SCRUM-102 Trung tâm thông báo của khách hàng                                                   | Việt            | In Progress                             |
|                  | SCRUM-134 Dashboard chủ shop                                                                   | Bình            | In Progress                             |
|                  | SCRUM-130 Quản lý đánh giá và hộp thư khách hàng tại shop                                      | Huy             | To Do                                   |
|                  | SCRUM-146 Voucher toàn sàn                                                                     | Huy             | To Do                                   |
|                  | SCRUM-150 Dashboard quản trị                                                                   | Việt            | To Do                                   |
|                  | SCRUM-16 Kiểm thử tích hợp, ổn định và chuẩn bị demo (SCRUM-46, 47, 48)                        | Quân            | Đang làm (47, 48 trong PR #29)          |
| Tùy chọn         | SCRUM-5 Hạng thành viên và Kala Xu                                                             | Tùng            | To Do                                   |
|                  | SCRUM-6 Đăng nhập Google (đã gộp vào lõi)                                                      |                 | To Do                                   |
|                  | SCRUM-7 Flash Sale                                                                             |                 | To Do                                   |
|                  | SCRUM-8 Thanh toán online và giao nhận (đã gộp vào lõi)                                        |                 | To Do                                   |
|                  | SCRUM-9 CMS và SEO storefront (ngoài lõi)                                                      |                 | To Do                                   |
|                  | Combo sản phẩm, gợi ý cá nhân hóa, thông báo realtime, nhật ký kiểm toán admin, Playwright E2E |                 | To Do                                   |
