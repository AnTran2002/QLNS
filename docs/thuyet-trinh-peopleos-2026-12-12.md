# PeopleOS (QLNS): thuyết trình tổng quan hệ thống

Ngày cập nhật: 2026-12-12
Thời lượng: khoảng 10 phút, còn lại để hỏi đáp.
Căn cứ: SRS.md phiên bản 1.1 và mã nguồn hiện tại. Bản này thay thế bản thuyết trình 7 phút ngày 2026-12-03.

---

## Phân bổ thời gian

| Phần | Thời gian | Nội dung chính | Màn hình demo |
| --- | --- | --- | --- |
| 1. Mở đầu | 0:00–0:45 | Bài toán nhân sự và lương ở doanh nghiệp vừa và nhỏ | Không cần |
| 2. Hồ sơ, hợp đồng và tuyển dụng | 0:45–2:45 | Ứng viên đến hợp đồng, tài khoản nhân viên | Ứng viên, hồ sơ hợp đồng |
| 3. Chấm công và làm thêm | 2:45–4:30 | Khuôn mặt, OTP, giờ ra thực tế, phiếu OT | Cổng chấm công, phiếu làm thêm |
| 4. Nghỉ phép và làm từ xa | 4:30–5:30 | Quỹ phép, tự từ chối đơn quá hạn, làm từ xa | Đơn nghỉ phép |
| 5. Tính lương và phiếu lương | 5:30–7:00 | Công thức, bảo hiểm (kể cả nghỉ không lương), thuế, kỳ lương | Tổng quan, phiếu lương |
| 6. Poly AI | 7:00–8:00 | Hỏi đáp cá nhân và chính sách, soạn nháp đơn nghỉ | Khung chat Poly AI |
| 7. Bảo mật, kiểm thử | 8:00–9:00 | Dữ liệu cá nhân, số liệu kiểm thử | Không cần |
| 8. Hạn chế và kết | 9:00–10:00 | Nói thẳng điều chưa làm | Không cần |

---

## 1. Mở đầu (0:00–0:45)

**Nói:** Mỗi tháng, phòng nhân sự và kế toán của một doanh nghiệp vừa và nhỏ phải làm nhiều việc rời rạc: nhận hồ sơ ứng viên qua email, soạn hợp đồng, chấm công, duyệt nghỉ phép, tính lương. Dữ liệu nằm ở nhiều nơi, và một sai sót nhỏ ở đầu vào sẽ đi thẳng vào phiếu lương.

**Ý chính:**
- PeopleOS là một hệ thống duy nhất cho toàn bộ vòng đời nhân sự, từ ứng viên đến khi nghỉ việc.
- Mọi tài khoản đều là nhân viên và có cổng cá nhân. HR và kế toán là quyền bổ sung, không phải tài khoản quản trị toàn quyền.

**Câu kết:** Một dòng dữ liệu, từ ứng viên đến phiếu lương, và mỗi bước có quy tắc được kiểm tra trên máy chủ.

---

## 2. Hồ sơ, hợp đồng và tuyển dụng (0:45–2:45)

**Nói:** Hợp đồng là điểm xuất phát của lương. Ứng viên được theo dõi từ lúc phỏng vấn, và tài khoản nhân viên chỉ được tạo khi HR duyệt một hồ sơ hợp đồng đầy đủ.

**Demo:** tải lên một hợp đồng có mức lương thử việc dưới 85%, hệ thống từ chối và nêu điều luật.

**Luồng ứng viên:**
- Trạng thái đi theo thứ tự: đang phỏng vấn, đạt phỏng vấn, đã gửi thư thông báo, đã tạo hợp đồng nháp, đã ký, đã có tài khoản. Không tiếp nhận đứng riêng.
- HR chuyển tay các bước đầu. Hệ thống tự chuyển các bước sau khi tạo nháp, khi tải bản scan và khi duyệt.
- Có thư mời phỏng vấn gửi tới ứng viên. Mỗi lần gửi cần một lần HR xác nhận.

**Hồ sơ hợp đồng:**
- Hợp đồng tải lên là file .docx theo mẫu của hệ thống, được đọc và kiểm tra pháp lý trước khi lưu. Vi phạm bị từ chối kèm danh sách nội dung cần sửa.
- Đọc CCCD bằng OCR chạy trên máy chủ, không gửi ảnh ra ngoài. Trường có độ tin cậy thấp được đánh dấu để HR đối chiếu. Hệ thống không tự ghi.
- Có thể tạo nháp hợp đồng trực tiếp từ ứng viên đã đạt phỏng vấn. Sau khi in, ký và tải bản scan, HR duyệt để cấp tài khoản.
- Tài khoản mới có mật khẩu ban đầu và bị buộc đổi ở lần đăng nhập đầu.

**Câu kết:** Không có tài khoản nào được tạo từ một file chưa kiểm tra và chưa có bản scan đối chiếu.

---

## 3. Chấm công và làm thêm (2:45–4:30)

**Nói:** Chấm công tại văn phòng dùng nhận diện khuôn mặt, nhưng chỉ khi máy nằm trong dải IP văn phòng do HR khai báo. Ngày làm từ xa hoặc công tác dùng mã OTP gửi qua email.

**Demo:** nhân viên chấm vào tại cổng chấm công; sau đó một ngày làm từ xa chấm vào bằng OTP.

**Ý chính:**
- Trình duyệt chỉ tính 128 số đặc trưng từ camera. Không gửi và không lưu ảnh. Mỗi khuôn mặt chỉ thuộc một tài khoản.
- Ca 08:30–17:30. Vào sau 08:30 ghi đi muộn. Vào sau 09:30 thì ngày đó không tính công.
- **Đi muộn không bị trừ lương.** Đây là thay đổi so với bản trước: BLLĐ 2019 Điều 127 khoản 2 không cho cắt lương thay cho xử lý kỷ luật. Đi muộn vẫn được ghi nhận trong chấm công.
- OTP: mã 6 số, chỉ dùng để chấm vào, hết hạn lúc 09:30 của ngày làm việc, nhập sai tối đa 5 lần, gửi lại sau 60 giây. Chấm ra không cần OTP.

**Làm thêm (OT):**
- Chấm công không tự sinh giờ OT. Giờ OT chỉ đến từ phiếu làm thêm đã được HR duyệt.
- Giờ OT tính theo giờ ra thực tế, không bỏ phút nào. Phiếu chỉ tạo được sau khi đã làm xong khung giờ, và chỉ cho ngày làm tại văn phòng.
- Nhân viên có 7 ngày để tạo phiếu (quy định nội bộ, cần công ty xác nhận). Quá hạn thì HR mở phiếu ngoại lệ, và người tạo không được tự duyệt.
- Giới hạn 40 giờ mỗi tháng và 300 giờ mỗi năm (BLLĐ 2019 Điều 107).

**Câu kết:** Không ai chấm hộ được, trừ khi qua khuôn mặt hoặc mã OTP. Và OT không thể nhập tay.

---

## 4. Nghỉ phép và làm từ xa (4:30–5:30)

**Demo:** nhân viên gửi đơn nghỉ phép; sau đó HR duyệt.

**Nghỉ phép:**
- Quỹ phép năm cơ bản 12 ngày, cộng thêm theo thâm niên. Đơn trùng ngày hoặc vượt quỹ bị chặn. Mỗi đơn tối đa 30 ngày làm việc.
- Đơn được duyệt ghi trạng thái nghỉ vào lịch chấm công, nên ngày đó không bị tính là vắng.
- **Mới:** đơn còn chờ duyệt mà ngày kết thúc đã qua sẽ được hệ thống tự từ chối mỗi sáng, kèm lý do và thông báo cho nhân viên. Nhân viên nếu vẫn cần nghỉ thì tạo đơn mới.
- Trong chat, nhân viên có thể nói "xin nghỉ phép thứ hai tuần sau". Hệ thống tạo một thẻ nháp, kiểm tra quỹ phép, nhưng không tự gửi đơn.

**Làm từ xa và công tác:**
- Làm từ xa tối đa 4 ngày mỗi tháng. Công tác tối đa 31 ngày làm việc mỗi phiếu. HR duyệt; người tạo không tự duyệt.
- Tuần có ngày làm từ xa đã duyệt thì phải nộp báo cáo công việc (50–2000 ký tự). HR xem danh sách thiếu báo cáo.

**Câu kết:** Ngày làm từ xa và công tác chỉ được tính công khi HR đã duyệt phiếu. Ngày nghỉ có lương phải có đơn được duyệt phía sau.

---

## 5. Tính lương và phiếu lương (5:30–7:00)

**Demo:** NV001 mở trang Tổng quan, rồi mở một phiếu lương đã chốt.

**Công thức:**
- Lương theo công = lương chính ÷ số ngày công chuẩn × số ngày đi làm.
- Lương giờ = lương chính ÷ số ngày công chuẩn ÷ 8.
- OT nhân hệ số: 150% ngày thường, 200% ngày nghỉ hằng tuần, 300% ngày lễ, Tết (BLLĐ 2019 Điều 98).
- Làm việc ngày lễ được trả tổng 300% lương giờ cho số giờ đã làm, không cộng thêm lương ngày công.

**Bảo hiểm:**
- Người lao động đóng 10,5%. Công ty đóng 21,5%.
- Hệ thống chưa tính trần đóng BHXH theo mức lương cơ sở. Cần bổ sung trước khi triển khai thật (SRS mục 10.1).
- **Mới:** nếu người lao động không được hưởng lương từ 14 ngày làm việc trở lên trong tháng, tháng đó không đóng BHXH, BHYT, BHTN (Luật BHXH 2024, khoản 5 Điều 33). Chỉ đếm các ngày đã qua, nên kỳ đang mở không bị tính sai. Ngày ốm được BHXH trợ cấp không tính vào số ngày này. Quy định này dựa trên tóm tắt nguồn báo chí và cần đối chiếu văn bản gốc.
- Trợ cấp ốm đau 75% mức lương đóng BHXH theo ngày, do quỹ BHXH chi, không chịu thuế, cộng vào thực nhận.

**Thuế:**
- Thuế TNCN theo biểu lũy tiến, sau giảm trừ bản thân và người phụ thuộc. Từ 2026: 15.500.000 đồng cho bản thân và 6.200.000 đồng cho mỗi người phụ thuộc mỗi tháng.

**Ý chính:**
- Lương tạm tính đến hôm nay trên trang Tổng quan, ghi rõ là tạm tính.
- Phiếu lương có bảng chi tiết từng dòng, mỗi dòng có công thức.

**Câu kết:** Số trên phiếu lương truy được về hợp đồng, ngày công và phiếu OT đã duyệt.

---

## 6. Poly AI (7:00–8:00)

**Demo:** hỏi "tháng này tôi làm được bao nhiêu tiền?", rồi "OT được tính thế nào?".

**Ý chính:**
- Câu hỏi về dữ liệu của chính người hỏi (ngày công, nghỉ phép, phiếu lương, OT, làm từ xa) được trả lời từ dữ liệu của tài khoản đang đăng nhập bằng mẫu nội bộ. Không gửi ra dịch vụ AI bên ngoài.
- Câu hỏi chính sách dùng SRS, README và các quy tắc sinh từ mã nguồn. Tài liệu này không chứa dữ liệu của nhân viên nào.
- Trợ lý nhớ ngữ cảnh trong đoạn chat, lưu lịch sử theo người dùng, có thể xoá đoạn chat và có nút 👍/👎 để HR xem phản hồi.
- HR hỏi được số liệu tổng hợp (số người đi muộn hôm nay, số đơn chờ duyệt). Số liệu chỉ đếm, không có tên.

**Câu kết:** Trợ lý trả lời được câu hỏi về lương và chính sách mà không để dữ liệu của ai đi ra ngoài hệ thống.

---

## 7. Bảo mật và kiểm thử (8:00–9:00)

**Bảo mật:**
- Phân quyền kiểm tra ở máy chủ cho từng API. Front-End chỉ ẩn giao diện, không phải lớp bảo vệ.
- Tài khoản chỉ được tạo khi duyệt hồ sơ hợp đồng. Mật khẩu tạm bắt buộc đổi trước khi vào bất kỳ khu vực nào.
- Không lưu ảnh khuôn mặt. Không lưu email gốc của ứng viên; chỉ lưu CV đã che thông tin nhạy cảm.
- CV được che trước khi gửi cho AI chấm. AI chỉ gợi ý, HR quyết định.
- Dữ liệu ứng tuyển có hạn: nhật ký email 30 ngày; CV ứng viên bị từ chối bị xoá sau 6 tháng, chỉ giữ dòng thống kê không có thông tin cá nhân.
- Khoá cấu hình (khoá API Gemini, thông tin email, mật khẩu ứng dụng Gmail) nằm trong file không đưa lên git.

**Kiểm thử (đo ngày 2026-12-12):**
- Máy chủ: 313/313 kiểm thử đạt.
- Giao diện: 110/110 kiểm thử đạt, 12 tệp kiểm thử.
- Chưa có kiểm thử tự động cho: chuyển trạng thái ứng viên, chấm CV, nhận email, lưu trữ, OTP chấm công, hồ sơ hợp đồng và chat. Các phần này đang kiểm thử bằng tay.

**Câu kết:** Số liệu kiểm thử là của những phần đã có kiểm thử tự động. Phần còn lại được nói rõ là kiểm thử thủ công.

---

## 8. Hạn chế và kết (9:00–10:00)

**Hạn chế nói thẳng với ban giám khảo:**
- Chưa có kiểm tra người thật (liveness). Ảnh tĩnh có thể qua bước khuôn mặt. Đây là rủi ro cần xử lý trước khi triển khai thật.
- Chấm công văn phòng đang mô phỏng bằng localhost. Các dòng này phải xoá trước khi triển khai.
- Email OTP đang dùng Mailpit cho demo. Hộp thư ứng tuyển là Gmail dùng chung, cần cấu hình hộp thư thật của công ty trước khi nhận hồ sơ thật.
- Chấm CV bằng AI cần khoá Gemini. Khoá đã dùng trong quá trình phát triển nên cần xoay khoá sau buổi demo.
- Quy định nội bộ (7 ngày tạo phiếu OT, lương tối thiểu vùng, cách áp dụng BHXH khi nghỉ không lương) là giả định cần công ty và cố vấn pháp lý xác nhận.
- Số năm đóng BHXH trong cơ sở dữ liệu là dữ liệu demo.
- Hạn 30 ngày ốm đau mỗi năm chưa kiểm xuyên kỳ.
- Chưa có quên mật khẩu, xác thực hai yếu tố, xuất phiếu lương PDF, quyết toán thuế năm.
- Phần ứng tuyển và hồ sơ hợp đồng chưa có kiểm thử tự động.

**Hướng phát triển:**
- Bổ sung kiểm tra người thật trước khi chấm khuôn mặt.
- Viết kiểm thử tự động cho ứng tuyển, OTP và hồ sơ hợp đồng.
- Xác nhận các quy định nội bộ và văn bản luật gốc trước khi dùng thật.

---

## Phần mở rộng (chỉ nói khi còn thời gian)

- **Phụ lục hợp đồng và gia hạn:** thay đổi chức danh, phòng ban, số giờ, phép năm qua phụ lục có lý do. Gia hạn hợp đồng xác định thời hạn theo Điều 20 BLLĐ 2019. Chấm dứt hợp đồng cần biên bản đã có chữ ký hai bên.
- **Thưởng, tạm ứng, khấu trừ, thu hồi:** kế toán thêm khoản vào kỳ đang nháp. Sai sót kỳ đã khoá sửa bằng khoản điều chỉnh, không mở lại kỳ.
- **Mạng văn phòng và chấm công:** HR quản lý dải IP văn phòng và đặt lại khuôn mặt khi cần.

---

## Câu hỏi có thể gặp

1. **Dữ liệu lương có gửi cho AI bên ngoài không?**
   Không. Câu hỏi về dữ liệu cá nhân được trả lời bằng mẫu nội bộ. Dịch vụ AI chỉ nhận câu hỏi và tài liệu chính sách công khai.

2. **Ứng viên có tự nộp hồ sơ trên trang công khai không?**
   Không. Trang ứng tuyển công khai cũ đã bị gỡ. Hồ sơ đến qua email tuyển dụng hoặc HR nhập tay.

3. **Đi muộn có bị trừ lương không?**
   Không. Đi muộn được ghi nhận trong chấm công và không ảnh hưởng số tiền lương, theo BLLĐ 2019 Điều 127 khoản 2.

4. **Nếu nhân viên nghỉ không lương hơn 14 ngày thì BHXH tính thế nào?**
   Tháng đó không đóng BHXH, BHYT, BHTN, cả phần người lao động và công ty. Hệ thống chưa có tùy chọn để hai bên thỏa thuận đóng tiếp. Quy định cần đối chiếu văn bản luật gốc.

5. **Vì sao lương tạm tính khác phiếu lương cuối kỳ?**
   Lương tạm tính dựa trên ngày công đã chấm đến hôm nay. Phiếu lương chốt khi kế toán khóa kỳ, có thể khác do OT đã duyệt, thưởng hoặc điều chỉnh.

6. **AI chấm CV có tự loại ứng viên không?**
   Không. AI chỉ gợi ý. Kết quả được tính lại theo yêu cầu bắt buộc, và HR là người quyết định mời phỏng vấn.

---

## Nguồn

- SRS.md: FR-03.4, FR-07 (chấm công, OT), FR-09.1a (BHXH nghỉ không lương), FR-15.20 (tự từ chối đơn), FR-20 (OTP), FR-21 (Poly AI), FR-22 (ứng tuyển), FR-23 (hồ sơ hợp đồng).
- Mã nguồn: Back-End/services/PayrollEngine.php, CandidateStatus.php, CvScreener.php, EmailIntake.php, ContractIntake.php, LeavePolicy.php, RetentionPolicy.php.
- Số liệu kiểm thử: `php test-backend.php` và `npx vitest run` trong Front-End, chạy ngày 2026-12-12.
