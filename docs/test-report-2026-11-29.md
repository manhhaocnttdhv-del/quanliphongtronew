# Kết quả chạy và kiểm thử ngày 29/11/2026

Mã nguồn kiểm tra: `main`, commit `c4f850f`.

## Chạy ứng dụng

- Ứng dụng chính đang chạy tại `http://127.0.0.1:8001/`.
- Cổng 8000 đang thuộc dự án `quanlivanchuyen`, được giữ nguyên.
- `composer install --prefer-dist --no-interaction --optimize-autoloader`: thành công.
- `npm ci --no-audit --no-fund` và `npm run build`: thành công.
- Đã áp dụng 6 migration mới, chạy `documents:privatize` và xóa cache cũ.
- Biên dịch Blade và tạo route cache đều thành công; đã xóa route cache sau kiểm tra.

## Dữ liệu

Database chính: `quanliphongtronew`.

Đã sao lưu SQL và tài liệu thuê trước khi nâng cấp tại:
`C:/Users/Phanh/.codex/backups/quanliphongtronew/2026-11-29-023940`.

Số bản ghi trước và sau kiểm tra:

| Bảng | Trước | Sau |
| --- | ---: | ---: |
| users | 12 | 12 |
| houses | 2 | 2 |
| rooms | 14 | 14 |
| tenants | 10 | 10 |
| contracts | 10 | 10 |
| invoices | 30 | 30 |
| payments | 20 | 20 |
| booking_requests | 0 | 0 |

Không còn migration chờ chạy. Không chạy seed dữ liệu mẫu vào database chính.

Toàn bộ test và thao tác thêm/sửa trên trình duyệt sử dụng database riêng
`quanliphongtronew_test_20261129_5dff8f`.
Server kiểm thử cổng 8002 đã dừng sau khi kiểm tra.

## Test tự động

`php artisan test --log-junit storage/app/qa/phpunit-results.xml`:
**227 bài đạt, 1.171 assertions, không lỗi, không bỏ qua**.

| Nhóm test | Số bài | Assertions | Kết quả |
| --- | ---: | ---: | --- |
| Thiết bị, bàn giao, người ở cùng, gia hạn | 37 | 217 | Đạt |
| Vận hành, quyết toán, chi phí, báo cáo | 42 | 261 | Đạt |
| Hồi quy đặt thuê, thanh toán, chuyển phòng, bảo vệ dữ liệu | 57 | 266 | Đạt |
| Xác nhận thanh toán cọc | 18 | 111 | Đạt |
| Thông báo và báo sự cố của người thuê | 28 | 162 | Đạt |
| Cập nhật dữ liệu mẫu và thống kê admin | 10 | 45 | Đạt |
| Đăng nhập, tài khoản, hồ sơ, catalog và các test còn lại | 35 | 109 | Đạt |

`node --test tests/js/number-inputs.test.mjs`: **6 bài đạt**.

Các test PHP dùng `RefreshDatabase`; khi chạy lại cần đặt `DB_DATABASE`
trỏ vào database kiểm thử, không dùng database chính:

```powershell
$env:DB_DATABASE = 'quanliphongtronew_test_20261129_5dff8f'
$env:APP_ENV = 'testing'
php artisan test
node --test tests/js/number-inputs.test.mjs
```

Log chi tiết ở `storage/app/qa/phpunit-output.txt` và
`storage/app/qa/phpunit-results.xml` (không đưa vào Git).

## Thao tác kiểm tra trực tiếp trên trình duyệt

| Chức năng | Thao tác và kết quả |
| --- | --- |
| Chạy với database hiện tại | Trang chủ, đăng nhập admin, tổng quan, danh sách/form thiết bị, bàn giao và gia hạn mở được sau nâng cấp |
| Thiết bị | Tạo thiết bị mẫu ở P101, đổi tình trạng sang “Đang sửa”; thông báo thành công và lịch sử trước/sau hiển thị đúng |
| Bàn giao | Cập nhật bản nháp để có thiết bị vừa thêm, lưu kiểm kê, quản lý xác nhận gửi; người thuê thấy và xác nhận; trạng thái chuyển thành “Hai bên đã xác nhận” |
| PDF bàn giao | Tải được `bien-ban-ban-giao-18.pdf`, dung lượng 879.538 byte; nội dung snapshot và phân quyền PDF có test tự động |
| Gia hạn | Admin gửi giá đề xuất 2.800.000 đ; người thuê đồng ý; thời hạn đổi từ 01/05/2027 sang 01/11/2027, giá mới từ 01/06/2027; giá hiện tại vẫn 2.500.000 đ trước kỳ mới |
| Người ở cùng | Lưu ghi chú và lịch sử thành công; thử thêm người thứ ba vào phòng sức chứa hai người bị từ chối, biểu mẫu giữ lại dữ liệu đã nhập |
| Mobile | Kiểm tra ở 390 × 844; bảng cuộn bên trong, trang không tràn ngang; mở menu và điều hướng sang gia hạn thành công |
| JavaScript | Không ghi nhận lỗi console trong các thao tác đã kiểm tra |

Ảnh kiểm tra lưu tại:

- `C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/renewal-qa-2026-11-29.jpg`
- `C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/handover-qa-2026-11-29.jpg`

## Phạm vi xác nhận

Thanh toán PayOS được kiểm tra bằng giả lập gateway và webhook có chữ ký trong
test tự động. Chưa thực hiện giao dịch tiền thật hoặc xác nhận kết nối tài khoản
PayOS thực tế. Không chạy gửi email, SMS hay chuyển tiền thật.

Không cần sửa mã nghiệp vụ sau lần chạy này. File báo cáo này ghi lại bằng chứng
kiểm tra; kết quả đạt phản ánh các trường hợp đã kiểm tra, không thay thế kiểm
thử trên môi trường triển khai thực tế.
