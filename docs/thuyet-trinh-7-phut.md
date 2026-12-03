# PeopleOS (QLNS): thuyết trình 7 phút về chấm công và tính lương

Ngày cập nhật: 2026-12-03
Viết cho: Ban giám khảo và người đánh giá sản phẩm (không cần biết kỹ thuật).
Phạm vi: chấm công, ngày công và tính lương. Các module khác chỉ giới thiệu ở phần cuối, khi còn thời gian.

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

**Nói:** Doanh nghiệp vừa và nhỏ mỗi tháng làm hai việc chính: chấm công và tính lương. Nhiều nơi vẫn dùng sổ, Excel và tính tay. Mỗi kỳ lương, kế toán đối chiếu hàng trăm dòng, và một sai số nhỏ về ngày công hay OT cũng làm sai cả phiếu lương.

**Ý chính:**
- Dữ liệu nằm rải rác: hợp đồng, bảng công, bảng OT ở ba nơi khác nhau.
- Sai sót về lương khó truy vết về nguồn.

**Câu kết:** PeopleOS nối hợp đồng, chấm công và kỳ lương thành một dòng chảy. Mỗi số trên phiếu lương đều truy được về dữ liệu gốc.

---

## 2. Lương cơ sở từ hợp đồng (0:40–1:20)

**Nói:** Lương tính trên phiếu bắt đầu từ hợp đồng. Khi HR nhập hợp đồng, hệ thống đọc file và kiểm tra luật trước khi cho lưu.

**Demo:** HR tải lên hợp đồng có lương dưới mức tối thiểu vùng.

**Ý chính:**
- Cảnh báo ô còn thiếu.
- Từ chối nội dung trái luật, kèm điều luật viện dẫn:
  - Lương dưới mức tối thiểu vùng.
  - Lương thử việc dưới 85% lương chính thức.
  - Thử việc quá thời hạn theo loại công việc.
- Tài khoản nhân viên chỉ tạo sau khi HR duyệt hợp đồng đủ thông tin và có bản scan có chữ ký.

**Câu kết:** Hệ thống chặn điều khoản vi phạm luật ngay từ lúc nhập, nên lương trên phiếu có nguồn chính thức.

---

## 3. Chấm công (1:20–2:30)

**Nói:** Chấm công tại văn phòng dùng nhận diện khuôn mặt, nhưng chỉ khi máy nằm trong dải IP văn phòng do HR khai báo.

**Demo:** NV011 chấm vào tại cổng chấm công.

**Ý chính:**
- Trình duyệt chỉ tính 128 số đặc trưng từ camera. Hệ thống không gửi hay lưu ảnh.
- Mỗi khuôn mặt chỉ đăng ký cho một tài khoản (trùng thì báo lỗi 409).
- Ca làm 08:30–17:30. Chấm vào sau 08:30 ghi đi muộn. Giờ làm tối đa 8 giờ sau khi trừ 1 giờ nghỉ trưa. Quá 09:30 thì ngày đó không tính công.

**Chấm từ xa và công tác bằng OTP (demo nhanh):**
- Chỉ áp dụng cho ngày đã được HR duyệt.
- Mã 6 số gửi qua email. Hết hạn lúc 09:30 của ngày làm việc. Nhập sai tối đa 5 lần, gửi lại sau 60 giây.
- Chấm ra không cần OTP.
- Demo dùng Mailpit tại localhost để xem email.

**Câu kết:** Không ai chấm hộ được, trừ khi qua được khuôn mặt hoặc mã OTP.

---

## 4. Từ chấm công đến ngày công (2:30–3:20)

**Nói:** Mỗi ngày làm việc có một trạng thái: có mặt, đi muộn, vắng không phép, nghỉ có phép, từ xa hoặc công tác. Ngày có đơn nghỉ phép được duyệt không bị coi là vắng. Ngày không có cả giờ vào lẫn giờ ra là vắng không phép.

**Demo:** màn chấm công của HR, cho thấy các trạng thái ngày.

**Làm thêm giờ (OT):**
- Chấm công không tự sinh giờ OT. OT chỉ tính khi nhân viên tạo phiếu và quản lý duyệt.
- Nhân viên có 7 ngày để tạo phiếu. Quá hạn thì HR mở phiếu ngoại lệ, và người tạo không được tự duyệt.
- Giới hạn 40 giờ mỗi tháng và 300 giờ mỗi năm (BLLĐ 2019, Điều 107).

**Nhập Excel:** bảng công của HR có thể nhập vào hệ thống, nên không cần bỏ cách làm cũ ngay.

---

## 5. Tính lương và phiếu lương (3:20–4:30)

**Demo:** NV001 mở trang Tổng quan, rồi mở một phiếu lương đã chốt.

**Công thức:**
- Lương theo ngày công = lương chính ÷ số ngày công chuẩn × số ngày đi làm.
- Ngày lễ và ngày nghỉ phép có lương được trả thêm.
- Lương giờ = lương chính ÷ số ngày công chuẩn ÷ 8.
- OT nhân hệ số: 150% ngày thường, 200% ngày nghỉ hằng tuần, 300% ngày lễ, Tết (BLLĐ 2019, Điều 98).

**Bảo hiểm và thuế:**
- Nhân viên đóng 10,5%: BHXH 8%, BHYT 1,5%, BHTN 1%.
- Công ty đóng 21,5%: BHXH 17,5%, BHYT 3%, BHTN 1%.
- Mức lương đóng bảo hiểm có trần 20 lần lương cơ sở.
- Thuế TNCN theo biểu lũy tiến, sau giảm trừ bản thân và người phụ thuộc.

**Ý chính:**
- Lương tạm tính đến hôm nay trên trang Tổng quan, kèm dự kiến cuối tháng.
- Phiếu lương có bảng chi tiết từng dòng, mỗi dòng có công thức và nút xem công thức.

---

## 6. Chốt kỳ và điều chỉnh (4:30–5:20)

**Demo:** kế toán mở kỳ lương mẫu, thêm một khoản thưởng.

**Quy trình kỳ lương:** DRAFT → chạy lương → khoá kỳ (LOCKED) → chi lương. Chỉ chạy lương khi kỳ đang ở trạng thái DRAFT. Sau khi khoá, số liệu không sửa trực tiếp.

**Điều chỉnh sau khi chốt:**
- Chênh lệch kỳ trước: cộng hoặc trừ vào kỳ này.
- Thưởng: chịu thuế, cộng vào thu nhập (Gross).
- Tạm ứng và khấu trừ khác: chỉ trừ vào thực nhận, không vượt thực nhận còn lại.
- Thu hồi tiền chi sai: tối đa 30% thực nhận sau bảo hiểm và thuế (BLLĐ 2019, Điều 102).

**Câu kết:** Kỳ đã chi không bị sửa âm thầm. Mọi thay đổi đi qua một khoản điều chỉnh riêng, có thể truy lại.

---

## 7. Poly AI về lương (5:20–5:50)

**Demo:** hỏi "Lương tháng này của tôi là bao nhiêu?", rồi hỏi "OT được tính thế nào?".

**Ý chính:**
- Câu hỏi về dữ liệu của chính người hỏi (ngày công, OT, phiếu lương) được trả lời từ dữ liệu của tài khoản đang đăng nhập. Dữ liệu này không gửi ra dịch vụ AI bên ngoài.
- Câu hỏi về cách tính (công thức OT, bảo hiểm, thuế) dùng tài liệu chính sách công khai: SRS, README và các quy tắc sinh từ mã nguồn. Tài liệu này không chứa dữ liệu của nhân viên nào.
- Trợ lý nhớ ngữ cảnh trong đoạn chat, lưu lịch sử theo người dùng, và có thể xoá đoạn chat.

**Câu kết:** Trợ lý trả lời được câu hỏi về lương mà không để dữ liệu lương của ai đi ra ngoài hệ thống.

---

## 8. Bảo mật, kiểm thử, kết và hạn chế (5:50–7:00)

**Bảo mật:**
- Phân quyền kiểm tra ở máy chủ cho từng API.
- Hợp đồng được duyệt mới cấp tài khoản. Mật khẩu tạm bắt buộc đổi.
- Không lưu ảnh khuôn mặt, chỉ lưu 128 số đặc trưng và có đồng ý của nhân viên.
- Khoá cấu hình (khoá API Gemini, thông tin email) nằm trong file không đưa lên git.

**Kiểm thử (số liệu lần chạy gần nhất, cần chạy lại trước buổi thuyết trình):**
- Máy chủ: 216/216 kiểm thử đạt.
- Giao diện: 95/95 kiểm thử đạt.
- Chấm công khuôn mặt: 32 kiểm thử. OTP: 23 kiểm thử.

**Đã làm được:**
- Một dòng chảy từ hợp đồng, qua chấm công, đến phiếu lương.
- Quy tắc luật lao động được kiểm tra tự động ở từng bước.
- Chấm công khuôn mặt, OTP cho ngày từ xa và công tác.

**Hạn chế nói thẳng với ban giám khảo:**
- Chưa có kiểm tra người thật (liveness). Ảnh tĩnh có thể qua bước khuôn mặt. Đây là rủi ro cần xử lý trước khi triển khai thật.
- Chấm công văn phòng đang mô phỏng bằng localhost. Dòng này phải được xoá trước khi triển khai.
- Email OTP đang dùng Mailpit cho demo.
- Khoá API Gemini đã dùng trong quá trình phát triển, nên cần xoay khoá sau buổi demo.
- Một số quy định nội bộ (hạn tạo phiếu OT 7 ngày, lương tối thiểu vùng) là giả định cần công ty xác nhận.

**Hướng phát triển:** bổ sung kiểm tra người thật trước khi chấm khuôn mặt, và xác nhận các quy định nội bộ còn là giả định.

---

## Phần mở rộng (chỉ nói khi còn thời gian)

Không nằm trong 7 phút. Giới thiệu bằng một hoặc hai câu, không demo.

- **Nghỉ phép:** 12 ngày phép năm, cộng thêm theo thâm niên. Đơn trùng ngày hoặc vượt quỹ bị chặn. Đơn được duyệt hiện trên lịch chấm công và tính là ngày công có lương.
- **Làm từ xa:** tối đa 4 ngày mỗi tháng, do HR duyệt. Tuần có ngày từ xa phải nộp báo cáo công việc.
- **Hồ sơ và hợp đồng:** quản lý hồ sơ, phụ lục hợp đồng, điều chỉnh lương theo hợp đồng.
- **Poly AI về chính sách chung:** trả lời câu hỏi quy định, không chỉ về lương.

---

## Câu hỏi có thể gặp

1. **Dữ liệu lương có gửi cho Gemini không?**
   Không. Câu hỏi về dữ liệu cá nhân được trả lời từ dữ liệu của chính người hỏi. Gemini chỉ nhận câu hỏi và tài liệu chính sách công khai.

2. **Nếu ai đó dùng ảnh để chấm công thì sao?**
   Hiện chưa có liveness, nên đây là hạn chế đã nêu. Bước tiếp theo là kiểm tra người thật trước khi cho chấm.

3. **Vì sao lương tạm tính khác phiếu lương cuối kỳ?**
   Lương tạm tính dựa trên ngày công đã chấm đến hôm nay. Phiếu lương chốt sau khi kế toán khoá kỳ, có thể khác do OT đã duyệt, thưởng hoặc điều chỉnh.

4. **Các con số bảo hiểm và thuế có đúng luật không?**
   Mức bảo hiểm, trần đóng và biểu thuế được mã hoá và kiểm thử. Lương tối thiểu vùng và hạn OT nội bộ cần công ty xác nhận trước khi dùng thật.

---

## Nguồn

- Mã nguồn: Back-End/services/PayrollEngine.php, PayrollConfig.php, PayrollRunService.php, AttendancePunchPolicy.php, AttendanceDayPolicy.php, OvertimePolicy.php.
- SRS.md: FR-05 (hợp đồng), FR-07 (OT), FR-20 (OTP chấm công).
- Số liệu kiểm thử lấy từ lần chạy gần nhất của bộ kiểm thử máy chủ và giao diện.
