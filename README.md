<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Online Booking Storage

Ảnh phòng và ảnh sự cố dùng vùng lưu trữ công khai. Tạo liên kết cho các ảnh này:

```bash
php artisan storage:link
```

CCCD và chữ ký được lưu trên disk `private`, không đi qua liên kết `public/storage`.

Khi cập nhật từ phiên bản cũ, chạy trước khi mở web trở lại:

```bash
php artisan migrate --force
php artisan documents:privatize
php artisan optimize:clear
```

Lệnh chuyển hồ sơ giữ nguyên đường dẫn tương đối, kiểm tra nội dung rồi mới xóa bản công khai. Nếu có file riêng khác nội dung, lệnh dừng để tránh ghi đè.

### Cấu trúc thư mục lưu trữ

Các file upload trong luồng booking được lưu tại:

- `storage/app/private/tenants/cccd/{tenant_id}/...` — ảnh CCCD mặt trước/sau của khách thuê.
- `storage/app/private/contracts/signatures/{contract_id}/signature.png` — chữ ký PNG của khách thuê.

Laravel tạo thư mục riêng khi upload; nội dung `storage/app/private` được Git bỏ qua.

### Yêu cầu bảo mật

- File CCCD và chữ ký chỉ được trả qua route `rental-documents.*` cho chính khách thuê hoặc admin, với header không lưu cache.
- Không commit file upload thực vào git — `.gitignore` trong các thư mục con đã loại trừ tất cả file ngoại trừ `.gitkeep`/`.gitignore`.


---

## Online Booking — Đặt thuê phòng trọ Online

### Luồng nghiệp vụ

1. Khách truy cập `/` → xem phòng trống → bấm **Đăng ký** trên navbar.
2. Đăng ký tài khoản (`/register`) — role mặc định là `customer`.
3. Đăng nhập sẽ tự redirect tới `/booking/my-requests`.
4. Vào trang chi tiết phòng `/phong/{id}` → bấm **Yêu cầu đặt thuê** → điền form CCCD + ngày chuyển vào + số người → submit.
5. Admin vào `/admin/booking-requests` → duyệt hoặc từ chối. Khi duyệt: hệ thống tự tạo Tenant + Contract draft, đổi role User thành `tenant`, đổi Room sang `reserved`.
6. Customer hoàn tất 3 bước: Upload CCCD → Ký điện tử → Thanh toán cọc qua PayOS.
7. Sau khi PayOS xác nhận thanh toán → Contract `active`, Room `rented`.

### Tài khoản demo

| Role     | Email                | Mật khẩu  |
|----------|----------------------|-----------|
| Admin    | admin@demo.com       | password  |
| Tenant   | tenant@demo.com      | password  |
| Customer | customer@demo.com    | password  |

### Lệnh tiện ích

```bash
# Migrate + seed
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder

# Tạo symlink storage (nếu chưa có)
php artisan storage:link

# Quét yêu cầu hết hạn giữ chỗ (tự động chạy mỗi giờ qua scheduler)
php artisan bookings:expire-overdue
```

### Cấu hình PayOS

Trong `.env`:

```
PAYOS_CLIENT_ID=...
PAYOS_API_KEY=...
PAYOS_CHECKSUM_KEY=...
```

Checkout gửi đúng số dư hóa đơn và lưu mã đơn duy nhất trong `payment_orders`. Chỉ webhook có chữ ký hợp lệ mới ghi nhận tiền; URL quay về không thay đổi công nợ. Cấu hình webhook PayOS về `POST /payment/payos_transfer_handler`.

Các link PayOS cũ chỉ lưu mã trong `notes` cần được tạo lại sau khi nâng cấp. Giao dịch đến muộn hoặc trả thừa vẫn có phiếu thu và được đánh dấu cần đối soát, không tự kích hoạt hợp đồng đã hủy.

## Quản lý vận hành và tài chính

Chạy `php artisan migrate --force` khi nâng cấp để tạo các bảng đối soát, quyết toán, chi phí và lịch sử xử lý sự cố.

- **Lập hóa đơn tháng** (`/admin/billing/bulk`): lọc chi nhánh và tháng, nhập chỉ số điện nước, chọn phòng rồi xem trước. Máy chủ tính tiền theo giá hợp đồng và dịch vụ đang bật, kiểm tra chỉ số kỳ trước, chống lập trùng. Bản xem trước có hiệu lực 20 phút; nếu biểu phí hoặc dữ liệu thay đổi phải xem trước lại. Tiền phòng trong luồng hàng tháng dùng giá trọn tháng.
- **Báo cáo sự cố**: người thuê có hợp đồng hiệu lực gửi lỗi hư hỏng trong phòng, mức độ ưu tiên và ảnh. Admin nhận thông báo, cập nhật tiến độ sửa chữa và phản hồi; người thuê nhận thông báo và xem lịch sử xử lý.
- **Thông báo quản lý**: bản tin đã đăng được hiển thị trong cổng người thuê và gửi vào chuông thông báo theo toàn hệ thống hoặc chi nhánh. Bản nháp chỉ admin xem; lưu lại không gửi trùng. Có thể thu hồi bản tin về nháp.
- **Đối soát & hoàn tiền** (`/admin/payment-reviews`): xem khoản thu cần kiểm tra, giữ lại có lý do hoặc ghi nhận số đã hoàn. Hoàn tiền yêu cầu mã tham chiếu và chứng từ riêng tư, không tự chuyển tiền ngân hàng. Số hoàn không vượt tiền thừa hoặc tiền cọc của hợp đồng đã hủy. Không xóa phiếu thu gốc.
- **Quyết toán trả phòng**: mở từ chi tiết hợp đồng đang hoạt động. Chốt chỉ số, hư hỏng, phụ phí, cọc thực tế đang giữ và biên bản. Tiền phòng chưa lập của tháng cuối tính theo số ngày ở / số ngày trong tháng; nếu đã có hóa đơn tháng thì không lập lại tiền phòng và phí cố định. Cọc bù các khoản nợ trước, phần còn lại tạo nghĩa vụ hoàn; chỉ ghi đã hoàn khi có chứng từ. Chốt quyết toán trả phòng về trống, khóa số phí đã chốt và không cho kích hoạt lại hợp đồng. Người thuê vẫn xem và trả công nợ còn lại, đồng thời xem biên bản trong hợp đồng.
- **Chi phí** (`/admin/expenses`): ghi khoản chi theo chi nhánh hoặc chi phí chung, ngày, danh mục, mã phiếu và chứng từ. Điều chỉnh bằng hủy có lý do, giữ nguyên lịch sử.
- **Báo cáo thu chi** (`/admin/reports/finance`): tổng hợp theo ngày thực thu/chi trong tháng, lọc chi nhánh và xuất `.xlsx`. Lợi nhuận vận hành trên cơ sở tiền thu gồm tiền thuê thực thu và cọc đã bù công nợ, trừ hoàn tiền thuê và chi phí; tiền nhận cọc và hoàn cọc theo dõi riêng. Lọc một chi nhánh không phân bổ chi phí chung. Đây không phải báo cáo thuế hay sổ kế toán dồn tích.

Với hợp đồng cũ không có hóa đơn cọc, quản lý phải xác nhận lại cọc thực tế đang giữ khi quyết toán; không mặc định tiền cọc danh nghĩa là chứng từ đã thu. Các hóa đơn kỳ sau ngày trả phòng và khoản thu chưa đối soát phải xử lý trước khi chốt. Các khoản thu lịch sử chưa có phiếu thu không thể tự suy ra ngày thu trong báo cáo tiền thực tế.

Chuyển phòng tạo hóa đơn cọc riêng và hóa đơn phụ phí riêng; cọc thực nhận chuyển nội bộ không tính thêm tiền vào hay doanh thu. Số cọc chưa thu ở hợp đồng cũ không được coi là đã chuyển. Hợp đồng nguồn bị khóa kích hoạt lại và hoàn cọc thủ công để tránh dùng cùng tiền cọc hai lần. Nếu muốn giảm cọc xuống dưới số đang giữ, cần quyết toán và hoàn có chứng từ rồi lập hợp đồng mới. Với hợp đồng cũ không có hóa đơn cọc, cần xác minh cọc danh nghĩa trước khi dùng luồng chuyển phòng.

Scheduler cần được hệ điều hành gọi mỗi phút. Trên Windows, cấu hình Task Scheduler chạy `php artisan schedule:run` tại thư mục dự án mỗi phút để quét yêu cầu quá hạn giữ phòng và cập nhật hóa đơn quá hạn. Chức năng Nhắc hạn đã được gỡ khỏi giao diện, route và scheduler; lệnh cũ `php artisan rentals:send-reminders` chỉ báo đã ngừng, không gửi thông báo. Lịch sử gửi cũ được giữ nguyên.

Chứng từ tài chính nằm trong `storage/app/private/finance`, chỉ admin tải được qua route có xác thực. Bảo đảm vùng lưu trữ riêng có trong sao lưu.

## Dữ liệu mẫu tháng hiện tại

Sau khi sao lưu database preview/demo, chạy `php artisan demo:refresh-data` để bổ sung hóa đơn, chỉ số điện nước, phiếu thu, chi phí và dữ liệu vận hành của tháng hiện tại. Lệnh chỉ chạy trong môi trường `local` hoặc `testing`, với tên database có thành phần `preview`, `demo` hoặc `test`. Hợp đồng được chọn phải còn hoạt động và thuộc tài khoản `@demo.com`.

Lệnh giữ nguyên hóa đơn và phiếu thu đã có, không tạo trùng khi chạy lại trong cùng tháng. Các hóa đơn mẫu còn nợ và quá ngày đóng tiền được cập nhật nhãn quá hạn. Khoản thu được tạo là dữ liệu minh họa, không gọi PayOS hay tạo giao dịch ngân hàng thật. Không dùng lệnh này để nhập tiền thực tế hoặc cập nhật database vận hành.

Trang tổng quan admin cho chọn kỳ tháng/năm; số đã thu và biểu đồ tính theo ngày nhận trên phiếu thu, không gồm tiền cọc. Danh sách hóa đơn có bộ lọc riêng cho tháng và năm.

## Thiết bị, bàn giao, người ở cùng và gia hạn

Sau khi sao lưu database, chạy `php artisan migrate --force`. Các bảng mới được thêm vào, dữ liệu thuê cũ được giữ nguyên. Giữ thư mục `storage/app/private/handovers` trong bản sao lưu cùng database.

Khi cập nhật mã nguồn từ GitHub trên máy triển khai, chạy các lệnh sau tại thư mục dự án:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize:clear
```

Thư mục `public/build` được tạo bằng lệnh build trên máy triển khai và không nằm trong Git.

- **Thiết bị phòng**: admin thêm thiết bị theo phòng, mã duy nhất, số lượng, tình trạng, ngày mua và bảo hành. Mỗi lần thay đổi lưu lịch sử; thiết bị loại bỏ chuyển sang “Ngừng sử dụng”. Người thuê chỉ xem thiết bị của phòng đang thuê và có thể báo hỏng thiết bị đó. Sự cố và tiến độ sửa được liên kết vào lịch sử thiết bị.
- **Bàn giao phòng**: từ chi tiết hợp đồng, admin lập biên bản nhận/trả phòng, kiểm kê đủ thiết bị, chốt chỉ số và tải ảnh (tối đa 10 ảnh, mỗi ảnh 5 MB). Lưu nháp rồi xác nhận gửi. Người thuê kiểm tra và xác nhận hoặc yêu cầu điều chỉnh. Nội dung đã gửi giữ nguyên; khi cần sửa, lập biên bản thay thế và giữ bản cũ. PDF hiển thị trạng thái và thời điểm xác nhận từng bên. Ảnh nằm trong vùng riêng tư, chỉ chủ hợp đồng và admin được truy cập. Xác nhận trên hệ thống bằng tài khoản đăng nhập, không phải chữ ký số có chứng thư.
- **Ngày bàn giao**: có thể lập nháp và xác nhận gửi biên bản nhận phòng trước ngày chuyển vào, chọn ngày trong khoảng bắt đầu đến kết thúc hợp đồng. Ngày mặc định không trước ngày bắt đầu thuê. Ngày nhận phòng dự kiến và thời điểm mỗi bên xác nhận được lưu riêng; biên bản chỉ hoàn tất khi người thuê xác nhận. Biên bản trả phòng chỉ nhận ngày đã đến; nếu hợp đồng chưa bắt đầu, form giải thích lý do chưa thể lập.
- **Người ở cùng**: từ chi tiết hợp đồng, admin hoặc chủ hợp đồng ghi tên, liên hệ, quan hệ, ngày sinh và ngày vào/ra. Sức chứa tính cả người đứng tên và các khoảng thời gian ở chồng nhau. Ngày ra là ngày không còn lưu trú. Chuyển phòng chuyển các lượt đang ở sang hợp đồng mới; quyết toán đóng lượt đang ở, lịch sử vẫn giữ.
- **Gia hạn**: người thuê yêu cầu ngày kết thúc mới; admin gửi thời hạn và giá; người thuê đồng ý thì hợp đồng mới được cập nhật. Giá mới áp dụng từ ngày đầu tháng đầu tiên vào hoặc sau ngày liền kề hết hạn cũ (ví dụ hết hạn 15/12 thì giá mới từ 01/01). Trước đó vẫn dùng giá cũ. Hóa đơn hàng tháng, màn hình gợi ý tiền thuê và quyết toán dùng giá theo kỳ. Hóa đơn đã lập giữ nguyên; nếu đã có hóa đơn từ kỳ giá mới, cần xử lý hóa đơn trước khi gia hạn. Bản PDF hợp đồng gốc giữ thời hạn và giá ban đầu; lịch sử gia hạn nằm trong chi tiết hợp đồng. Yêu cầu đang chờ được đóng khi kết thúc hoặc chuyển phòng.

Quyết toán có thể liên kết biên bản **trả phòng đã được hai bên xác nhận**. Khi liên kết, ngày trả và chỉ số điện nước phải trùng với biên bản. Hợp đồng cũ vẫn có thể quyết toán theo luồng nhập ghi chú hiện có.

Trong database preview/demo/test ở môi trường local/testing, chạy `php artisan db:seed --class=RentalFeaturesDemoSeeder` để thêm dữ liệu minh họa cho các hợp đồng thuộc tài khoản `@demo.com`. Lệnh chạy lại không tạo trùng và không tự xác nhận bàn giao hay chấp nhận gia hạn thay người dùng.

### Bổ sung thiết bị mẫu cho phòng

Trong môi trường `local` hoặc `testing`, chạy riêng:

```bash
php artisan db:seed --class=RoomEquipmentSeeder
```

Seeder thêm điều hòa, quạt, khóa cửa, đèn LED, bình nóng lạnh và rèm cửa cho các
phòng thuộc chi nhánh đang hoạt động, gồm cả phòng trống và phòng bảo trì.
Phòng có giá từ 4 triệu/tháng được bổ sung giường, tủ quần áo, tủ lạnh và bàn làm việc.
Thiết bị có ngày mua, bảo hành phù hợp và lịch sử tạo để thử luồng kiểm kê.
Quạt của phòng đang bảo trì có tình trạng “Đang sửa”.

Chạy lại không tạo trùng hoặc ghi đè thiết bị đã sửa/ngừng sử dụng; thiết bị nhập
tay có cùng tên trong phòng cũng được giữ nguyên. Seeder không tạo hợp đồng,
biên bản bàn giao hoặc yêu cầu gia hạn. `DatabaseSeeder` đã gọi seeder này khi
khởi tạo dữ liệu mẫu đầy đủ; để bổ sung vào dữ liệu hiện có, chỉ chạy lệnh riêng ở trên.
