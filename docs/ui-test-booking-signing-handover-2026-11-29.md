# Kiểm thử giao diện đặt phòng, ký hợp đồng, bàn giao và gia hạn

Ngày thực hiện: 29/11/2026.

## Cách kiểm thử

Thao tác trực tiếp trên trình duyệt: bấm liên kết, nhập form, chọn ngày, đổi tài
khoản, mở hộp chọn tệp, vẽ và xóa chữ ký trên canvas, xác nhận và tải PDF.
Các bước chính được thực hiện qua giao diện khách thuê và admin, không thay thế
bằng việc gọi trực tiếp API hoặc chỉ chạy PHPUnit.

Bản chạy thử dùng cùng mã nguồn tại cổng 8002, database
`quanliphongtronew_ui_test_20261129_1f229a`, cookie đăng nhập và thư mục lưu giấy
tờ riêng. Khách thử được đăng ký qua giao diện với email `ui-booking@demo.test`.
Hợp đồng, biên bản và yêu cầu gia hạn số 1 trong báo cáo thuộc môi trường này.

Riêng nhà cung cấp PayOS được giả lập bằng bộ chạy thử trong `storage/app/qa`.
Nút đặt cọc, hóa đơn, tiếp nhận kết quả, kích hoạt hợp đồng và các màn hình còn
lại dùng controller/service thực của ứng dụng. Không có giao dịch tiền thật.
Ảnh hồ sơ và chữ ký đều là dữ liệu tổng hợp để kiểm thử.

## Kết quả thao tác

| Bước | Kết quả quan sát trên giao diện |
| --- | --- |
| Đăng ký khách mới | Đăng ký thành công, chuyển tới danh sách yêu cầu thuê của chính tài khoản. |
| Chọn phòng | Mở phòng P103 từ danh sách, xem giá 2.500.000 đ/tháng và bấm yêu cầu đặt thuê. |
| Nhập sai CCCD | Chuỗi `123` bị trình duyệt chặn theo định dạng, form giữ lại dữ liệu để sửa. |
| Gửi yêu cầu hợp lệ | Yêu cầu xuất hiện với phòng P103, ngày chuyển vào 01/12/2026 và trạng thái “Chờ duyệt”. |
| Admin duyệt | Duyệt với cọc 2.000.000 đ và thời hạn 01/12/2026–01/12/2027; giao diện hiển thị “Đã duyệt” và lưu lịch sử. |
| Đăng nhập lại phía khách | Dashboard hiển thị các bước còn thiếu và liên kết bổ sung hồ sơ đúng yêu cầu vừa duyệt. |
| Tải giấy tờ | Chọn hai tệp ảnh tổng hợp bằng hộp chọn tệp, lưu thành công và chuyển sang trang ký. |
| Vẽ và xóa chữ ký | Nét vẽ hiển thị trên canvas; nút Xóa làm trống vùng ký; vẽ lại và ký được. |
| Ký hợp đồng | Sau khi tích đồng ý và bấm xác nhận ký, chuyển tới trang đặt cọc với đúng số tiền. |
| Cọc giả lập | Nút thanh toán tạo phiên thử; sau khi hoàn tất, trang kết quả báo đã xác nhận và hợp đồng có hiệu lực. |
| Hợp đồng hai phía | Cả admin và khách thấy P103, cọc 2.000.000 đ, giá 2.500.000 đ/tháng và các bước thủ tục đã hoàn tất. |
| Lập nháp bàn giao | Chọn được ngày nhận phòng 01/12/2026; nhập điện 125, nước 22, ghi chú thiết bị và tải một ảnh tổng hợp. |
| Admin xác nhận bàn giao | Bấm ô xác nhận và gửi thành công trước ngày nhận dự kiến; trạng thái đổi sang “Chờ người thuê xác nhận”. |
| Mở biên bản từ thông báo | Người thuê mở chuông thông báo, bấm lời mời và tới đúng biên bản, đúng phòng và chỉ số. |
| Người thuê xác nhận | Trạng thái đổi thành “Hai bên đã xác nhận”, hiển thị tên và thời điểm của hai tài khoản riêng. |
| Tải PDF | Bấm Xuất PDF tải được `bien-ban-ban-giao-1.pdf`; tệp bắt đầu bằng chữ ký định dạng `%PDF-`. |
| Yêu cầu gia hạn | Từ chi tiết hợp đồng, khách gửi yêu cầu đến 30/06/2028; giao diện hiển thị “Chờ quản lý duyệt”. |
| Admin gửi điều khoản | Gửi giá 2.800.000 đ/tháng từ 01/01/2028; trạng thái chờ người thuê; hợp đồng vẫn giữ hạn cũ khi khách chưa đồng ý. |
| Người thuê đồng ý gia hạn | Mở đúng thông báo điều khoản, tích đồng ý và xác nhận; trạng thái thành “Đã gia hạn”, hạn hợp đồng cập nhật 30/06/2028. |
| Giá hiện tại sau gia hạn | Hợp đồng vẫn hiển thị 2.500.000 đ/tháng tại thời điểm kiểm thử; lịch sử ghi rõ giá mới và kỳ áp dụng trong tương lai. |
| Nhánh từ chối đặt phòng | Dùng thêm yêu cầu mẫu số 2 để kiểm tra form admin; nhập lý do, xác nhận hộp thoại, giao diện hiển thị “Đã từ chối” và đúng lý do. |
| Kiểm tra lại nhãn sau sửa | Dashboard, lịch sử hợp đồng và chi tiết hóa đơn hiển thị “Tiền đặt cọc”; tên phòng hiển thị P103; bấm nhãn ngày bắt đầu đưa con trỏ vào đúng ô ngày. |

Yêu cầu mẫu số 2 được chuẩn bị riêng làm dữ liệu cho kiểm tra form duyệt/từ chối.
Chuỗi chính của yêu cầu số 1, từ đăng ký đến gia hạn, được thao tác trên giao diện.

## Lỗi hiển thị đã sửa và xem lại

- Hóa đơn cọc không có tháng/năm bị hiển thị thành “Tháng /” trong dashboard và
  lịch sử hợp đồng; sửa theo loại hóa đơn. Tiêu đề chi tiết hóa đơn cọc cũng được sửa.
- Tên phòng đã có chữ P bị thêm tiền tố thành `P.P103`; sửa trong dashboard,
  danh sách và chi tiết hóa đơn phía người thuê.
- Các nhãn của form admin duyệt/từ chối chưa liên kết với ô nhập; bổ sung `for`
  và `id` cho tiền cọc, ngày bắt đầu/kết thúc, ghi chú và lý do từ chối.

Đã tải lại các màn hình chịu ảnh hưởng và thao tác lại trên trình duyệt sau sửa.

## Bằng chứng

- [Admin duyệt yêu cầu](C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/ui-booking-approved.jpg)
- [Vùng ký tên đã có nét vẽ](C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/ui-contract-signature.jpg)
- [Thanh toán giả lập đã xác nhận](C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/ui-deposit-confirmed.jpg)
- [Bàn giao được hai bên xác nhận](C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/ui-handover-completed.jpg)
- [Gia hạn thành công](C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/ui-renewal-approved.jpg)
- [Hóa đơn cọc sau khi sửa nhãn](C:/Users/Phanh/.codex/visualizations/2026/10/26/01a17638-4376-75d1-aae2-fb1ba21a7822/ui-invoice-labels-fixed.jpg)
- [Đối chiếu dữ liệu sau các thao tác](C:/laragon/www/quanliphongtronew/storage/app/qa/ui-booking-verification.json)

## Phạm vi kết luận

Luồng chính và các màn hình liệt kê ở trên đã đi hết bằng thao tác trên trình
duyệt. PayOS thật, giao dịch ngân hàng thật và ma trận đầy đủ các thiết bị/trình
duyệt chưa nằm trong lần kiểm thử này.

Quan sát thêm: các thời điểm xác nhận trong giao diện hiện hiển thị theo UTC
(cấu hình ứng dụng), lệch 7 giờ so với giờ Việt Nam. Đây là việc cần chuẩn hóa
riêng cho toàn hệ thống để bảo toàn cách đọc các thời điểm đã lưu.
