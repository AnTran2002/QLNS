# Kịch bản thuyết trình 7 phút: Chấm công và tính lương (PeopleOS)

Written for: ban giám khảo, không cần kiến thức kỹ thuật.
Cách dùng: đọc tự nhiên. Chữ nghiêng là chỉ dẫn cho người thuyết trình, không đọc to. Mốc thời gian để canh nhịp.
Phạm vi: chỉ chấm công, ngày công và tính lương. Các module khác nằm ở phần cuối, chỉ nói khi còn thời gian.

---

## Phân bổ thời gian

| Phần | Thời gian | Nội dung chính | Màn hình demo |
| --- | --- | --- | --- |
| 1. Mở đầu | 0:00–0:40 | Vấn đề chấm công và lương bằng tay | Không cần |
| 2. Lương cơ sở từ hợp đồng | 0:40–1:20 | Hợp đồng sai luật bị chặn ngay khi nhập | Hồ sơ hợp đồng |
| 3. Chấm công | 1:20–2:30 | Khuôn mặt, giờ vào ra, OTP ngày từ xa | Cổng chấm công |
| 4. Từ chấm công đến ngày công | 2:30–3:20 | Trạng thái ngày, OT chỉ tính từ phiếu duyệt, nhập Excel | Bảng chấm công của HR |
| 5. Tính lương và phiếu lương | 3:20–4:30 | Công thức, bảo hiểm, thuế, thực nhận | Tổng quan, phiếu lương |
| 6. Chốt kỳ và điều chỉnh | 4:30–5:20 | Chạy lương, khoá kỳ, thưởng, tạm ứng, thu hồi | Kỳ lương của kế toán |
| 7. Poly AI về lương | 5:20–5:50 | Câu hỏi lương không rời hệ thống | Khung chat Poly AI |
| 8. Bảo mật, kiểm thử, kết | 5:50–7:00 | Hạn chế nói thẳng, số liệu kiểm thử | Slide |

---

## 1. Mở đầu (0:00–0:40)

*Slide: tên sản phẩm, tên đội.*

Xin chào Ban giám khảo. Chúng tôi là đội [tên đội], và sản phẩm là PeopleOS. Chúng tôi tập trung vào hai việc mà doanh nghiệp vừa và nhỏ làm mỗi tháng: chấm công và tính lương.

Nhiều nơi vẫn chấm công bằng sổ, nhận bảng công bằng Excel, và tính lương bằng tay. Mỗi kỳ lương, kế toán đối chiếu hàng trăm dòng, và một sai số nhỏ về ngày công hay giờ OT cũng làm sai cả phiếu lương.

PeopleOS nối ba bước thành một dòng chảy: hợp đồng cho mức lương, chấm công cho ngày công, và kỳ lương cho phiếu lương. Mỗi số trên phiếu lương đều truy được về dữ liệu gốc.

---

## 2. Lương cơ sở từ hợp đồng (0:40–1:20)

*Demo: HR tải lên hợp đồng có lương dưới mức tối thiểu vùng.*

Lương tính trên phiếu bắt đầu từ hợp đồng. Khi HR nhập hợp đồng, hệ thống đọc file và kiểm tra luật trước khi cho lưu.

Ở đây, lương dưới mức tối thiểu vùng bị từ chối, kèm điều luật liên quan. Hệ thống cũng chặn lương thử việc dưới 85 phần trăm lương chính thức, và thử việc quá thời hạn theo loại công việc.

Tài khoản nhân viên chỉ được tạo sau khi HR duyệt hợp đồng đủ thông tin và có bản scan có chữ ký. Nhờ vậy, lương trên phiếu luôn có một nguồn chính thức.

---

## 3. Chấm công (1:20–2:30)

*Demo: NV011 chấm vào tại cổng chấm công.*

Chấm công tại văn phòng cần hai điều kiện. Máy phải nằm trong dải IP văn phòng do HR khai báo, và khuôn mặt phải khớp hồ sơ. Trình duyệt chỉ gửi 128 số đặc trưng từ camera, không gửi và không lưu ảnh. Một khuôn mặt chỉ đăng ký được cho một tài khoản.

Ca làm từ 08:30 đến 17:30. Chấm vào sau 08:30 ghi là đi muộn. Giờ làm tối đa 8 tiếng, sau khi trừ 1 tiếng nghỉ trưa. Quá 09:30 thì ngày đó không được tính công.

*Demo nhanh: nhân viên làm từ xa đã được duyệt, nhập mã OTP.*

Ngày làm từ xa hoặc công tác đã được HR duyệt thì nhân viên chấm bằng mã 6 số gửi qua email. Mã hết hạn lúc 09:30, nhập sai tối đa 5 lần. Khi ra về không cần OTP.

---

## 4. Từ chấm công đến ngày công (2:30–3:20)

*Demo: màn chấm công của HR, cho thấy các trạng thái ngày.*

Mỗi ngày làm việc có một trạng thái: có mặt, đi muộn, vắng không phép, nghỉ có phép, từ xa hoặc công tác. Ngày có đơn nghỉ phép được duyệt không bị coi là vắng. Ngày không có cả giờ vào lẫn giờ ra bị coi là vắng không phép.

Giờ làm thêm có một quy tắc quan trọng. Chấm công không tự sinh ra giờ OT. Giờ OT chỉ được tính khi nhân viên tạo phiếu, và quản lý đã duyệt. Nhân viên có 7 ngày để tạo phiếu. Giới hạn là 40 giờ mỗi tháng và 300 giờ mỗi năm, theo Bộ luật Lao động 2019.

Doanh nghiệp đang có bảng công bằng Excel vẫn có thể nhập vào hệ thống, nên không phải bỏ cách làm cũ ngay lập tức.

---

## 5. Tính lương và phiếu lương (3:20–4:30)

*Demo: nhân viên NV001 mở trang Tổng quan, rồi mở một phiếu lương đã chốt.*

Lương tạm tính đến hôm nay, cùng dự kiến cuối tháng, hiện ngay trên trang Tổng quan của nhân viên.

Cách tính rất rõ. Lương theo ngày công bằng lương chính chia cho số ngày công chuẩn, rồi nhân với số ngày đi làm. Ngày lễ và ngày nghỉ phép có lương được trả thêm. Lương giờ bằng lương chính chia cho số ngày công chuẩn rồi chia cho 8 giờ. OT được nhân với hệ số: 150 phần trăm ngày thường, 200 phần trăm ngày nghỉ, 300 phần trăm ngày lễ.

Bảo hiểm của nhân viên là 10,5 phần trăm, gồm BHXH 8, BHYT 1,5 và BHTN 1. Phần công ty đóng cao hơn, và mức lương đóng bảo hiểm có trần 20 lần lương cơ sở. Thuế thu nhập cá nhân tính theo biểu lũy tiến, sau giảm trừ bản thân và người phụ thuộc.

Phiếu lương có bảng chi tiết từng dòng. Mỗi dòng đều có công thức, và nút xem công thức cho thấy số liệu đã dùng.

---

## 6. Chốt kỳ và điều chỉnh (4:30–5:20)

*Demo: kế toán mở kỳ lương mẫu, thêm một khoản thưởng.*

Kỳ lương đi qua các bước rõ ràng. Kế toán chạy lương khi kỳ còn nháp, rồi khoá kỳ, rồi chi lương. Sau khi khoá, số liệu không sửa được nữa.

Muốn sửa kỳ đã chi, hệ thống không sửa trực tiếp. Có ba loại điều chỉnh. Khoản chênh lệch của kỳ trước được cộng hoặc trừ vào kỳ này. Thưởng chịu thuế và cộng vào thu nhập. Tạm ứng và khấu trừ khác chỉ trừ vào thực nhận, và không vượt số tiền thực nhận còn lại.

Trường hợp chi sai phải thu hồi, mức thu hồi tối đa là 30 phần trăm thực nhận, theo Điều 102 Bộ luật Lao động 2019.

---

## 7. Poly AI về lương (5:20–5:50)

*Demo: hỏi "Lương tháng này của tôi là bao nhiêu?", rồi hỏi "OT được tính thế nào?".*

Poly AI trả lời được hai loại câu hỏi, và chúng được tách riêng.

Câu hỏi về dữ liệu của chính mình, như ngày công, OT hay phiếu lương, được trả lời từ dữ liệu của tài khoản đang đăng nhập. Dữ liệu này không gửi ra dịch vụ AI bên ngoài.

Câu hỏi về cách tính, như công thức OT hay bảo hiểm, được trả lời từ tài liệu chính sách công khai của dự án.

---

## 8. Bảo mật, kiểm thử, kết và hạn chế (5:50–7:00)

*Slide: bảng số liệu kiểm thử và ba cột "đã làm", "còn thiếu", "tiếp theo".*

Quyền được kiểm tra ngay ở máy chủ cho từng chức năng. Nhân viên gọi thẳng vào API của chức năng dành cho HR hay kế toán cũng bị từ chối. Tài khoản chỉ cấp sau khi hợp đồng được duyệt, và mật khẩu tạm bắt buộc đổi.

Kiểm thử lần chạy gần nhất: máy chủ đạt 216 trên 216, giao diện đạt 95 trên 95. Riêng chấm công khuôn mặt có 32 kiểm thử, và OTP có 23.

Chúng tôi cũng nói thẳng những điều còn thiếu. Chưa có kiểm tra người thật, nên ảnh tĩnh có thể qua bước khuôn mặt. Chấm công văn phòng đang mô phỏng bằng localhost. Một số quy định nội bộ, như hạn tạo phiếu OT 7 ngày và mức lương tối thiểu vùng, là giả định cần công ty xác nhận trước khi dùng thật. Đây là các việc cần làm trước khi triển khai.

Cảm ơn Ban giám khảo. Chúng tôi sẵn sàng trả lời câu hỏi.

---

## Phần mở rộng (chỉ nói khi còn thời gian)

Không nằm trong 7 phút. Chỉ giới thiệu bằng một hoặc hai câu, không demo.

- Nghỉ phép: 12 ngày phép năm, cộng thêm theo thâm niên. Đơn trùng ngày hoặc vượt quỹ bị chặn. Đơn được duyệt tự hiện trên lịch chấm công và tính là ngày công có lương.
- Làm từ xa: tối đa 4 ngày mỗi tháng, tuần có ngày từ xa phải nộp báo cáo công việc.
- Hồ sơ và hợp đồng: quản lý hồ sơ, phụ lục hợp đồng, điều chỉnh lương theo hợp đồng.
- Poly AI về chính sách chung: trả lời câu hỏi về quy định, không chỉ về lương.

Nếu hỏi thêm về các phần này, mở tài liệu SRS.md để trả lời.

---

## Dự phòng

- Còn dưới 30 giây: bỏ demo OTP, nói thẳng rằng OTP hết hạn lúc 09:30, rồi chuyển sang phần 8.
- Demo lỗi: chuyển sang ảnh chụp màn hình đã chuẩn bị, không sửa lỗi trên sân khấu.
- Chưa kịp demo kỳ lương: mở phiếu lương đã chốt có sẵn, nói rõ đây là dữ liệu mẫu.

---

## Câu hỏi có thể gặp

1. **Dữ liệu lương có gửi cho dịch vụ AI bên ngoài không?**
   Không. Câu hỏi về dữ liệu cá nhân được trả lời từ dữ liệu của chính người hỏi. Dịch vụ AI bên ngoài chỉ nhận câu hỏi và tài liệu chính sách công khai.

2. **Có ai chấm công hộ được không?**
   Chấm tại văn phòng cần đúng IP và khuôn mặt khớp. Chấm từ xa cần mã OTP gửi đúng email. Hiện chưa có kiểm tra người thật, nên ảnh tĩnh là rủi ro đã nêu.

3. **Vì sao lương tạm tính khác phiếu lương cuối kỳ?**
   Lương tạm tính dựa trên ngày công đã chấm đến hôm nay. Phiếu lương chốt sau khi kế toán khoá kỳ, có thể khác do OT đã duyệt, thưởng hoặc điều chỉnh.

4. **Các con số bảo hiểm và thuế có đúng luật không?**
   Mức bảo hiểm, trần đóng và biểu thuế được mã hoá theo quy định hiện hành và có kiểm thử. Lương tối thiểu vùng và hạn OT nội bộ cần công ty xác nhận.

---

## Nguồn

- Mã nguồn: Back-End/services/PayrollEngine.php, PayrollConfig.php, AttendancePunchPolicy.php, AttendanceDayPolicy.php, OvertimePolicy.php, PayrollRunService.php.
- SRS.md: FR-05 (hợp đồng), FR-07 (OT), FR-20 (OTP chấm công), và các mục về chấm công khuôn mặt và tính lương.
- Số liệu kiểm thử lấy từ lần chạy gần nhất. Cần chạy lại trước buổi thuyết trình.
