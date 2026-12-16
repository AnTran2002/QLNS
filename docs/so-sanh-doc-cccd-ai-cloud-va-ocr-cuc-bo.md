# So sánh: đọc CCCD / giấy tờ nhân viên bằng AI cloud (vision) hay OCR chạy cục bộ

> Written for: người ra quyết định của PeopleOS (HR/kế toán/quản lý kỹ thuật) để chọn phương án trước khi triển khai.

Tài liệu này so sánh hai phương án để tự điền thông tin hợp đồng từ ảnh CCCD hoặc giấy tờ của người lao động:

- **Phương án A — AI vision qua cloud:** gửi ảnh tới model đọc ảnh qua OpenRouter, ví dụ `anthropic/claude-haiku-5.5` (model đang cấu hình trong `Back-End/configs/env.php`).
- **Phương án B — OCR chạy cục bộ:** xử lý ảnh trên máy chủ của công ty bằng phần mềm OCR mã nguồn mở, ví dụ Tesseract (có gói tiếng Việt) hoặc VietOCR.

Trạng thái hiện tại của code: `OpenRouterClient` chỉ gửi văn bản; `ContractIntake` chỉ lưu file scan, không đọc nội dung. Cả hai phương án đều cần viết thêm.

---

## 1. Căn cứ pháp lý (kiểm tra ngày 11/12/2026)

| Văn bản | Vai trò với tài liệu này | Ghi chú |
|---|---|---|
| Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15 | Căn cứ chính | Thông qua 26/06/2025, có hiệu lực từ **01/01/2026** ([Thư viện Pháp luật](https://thuvienphapluat.vn/van-ban/Bo-may-hanh-chinh/Luat-Bao-ve-du-lieu-ca-nhan-2025-so-91-2025-QH15-625628.aspx); [KPMG](https://kpmg.com/vn/vi/home/phan-tich-chuyen-sau/2025/06/vietnam-new-personal-data-protection-law.html)) |
| Nghị định 356/2025/NĐ-CP | Hướng dẫn chi tiết luật mới | Có hiệu lực từ 01/01/2026 và được nguồn LuatVietnam nêu là thay thế Nghị định 13/2023 ([LuatVietnam](https://luatvietnam.vn/dan-su/nghi-dinh-356-2025-nd-cp-quy-dinh-chi-tiet-luat-bao-ve-du-lieu-ca-nhan-422896-d1.html)) |
| Nghị định 13/2023/NĐ-CP | Đã bị thay thế | Không dùng làm căn cứ chính nữa; vẫn có thể tham khảo lịch sử |

Điểm đã xác nhận từ nguồn:
- Dữ liệu sinh trắc học thuộc nhóm dữ liệu nhạy cảm, chịu biện pháp bảo vệ cao hơn ([VCCI](https://www.vcci.com.vn/en/news/luat-bao-ve-du-lieu-ca-nhan-luu-y-ve-hanh-lang-phap-ly-moi-cho-doanh-nghiep)).
- Việc chuyển dữ liệu cá nhân ra nước ngoài bị kiểm soát; cơ quan chức năng có thể yêu cầu ngừng chuyển khi phát hiện sử dụng sai mục đích (VCCI, nêu tại Điều 20).
- Mức phạt chuyển dữ liệu ra nước ngoài trái quy định được một bản tóm tắt dựa trên dự thảo nêu tới 5% doanh thu; con số này chưa được đối chiếu với văn bản thông qua ([EY](https://www.ey.com/content/dam/ey-unified-site/ey-com/vi-vn/technical/tax/documents/legal-alert-july-2025-personal-data-protection-law-vn.pdf)).

Chưa xác nhận, cần đối chiếu văn bản gốc trước khi quyết định:
- CCCD có được xếp vào nhóm dữ liệu cá nhân nhạy cảm theo Luật 91/2025 và NĐ 356/2025 hay không. Các nguồn tìm được không nêu rõ.
- Thủ tục hồ sơ đánh giá tác động xử lý dữ liệu và hồ sơ đánh giá chuyển dữ liệu ra nước ngoài áp dụng cụ thể ra sao. Nghị định 13/2023 yêu cầu hồ sơ đánh giá tác động, nhưng cần xác định lại theo văn bản mới.
- Yêu cầu về sự đồng ý khi thu thập CCCD của nhân viên (có cần đồng ý riêng khi quét ảnh hay không).

---

## 2. Bảng so sánh

| Tiêu chí | A. AI vision qua cloud (Haiku 5.5 / OpenRouter) | B. OCR cục bộ (Tesseract / VietOCR) |
|---|---|---|
| **Dữ liệu rời khỏi máy chủ** | Có. Ảnh CCCD gửi tới nhà cung cấp model, qua OpenRouter, nhiều khả năng ở nước ngoài | Không. Ảnh chỉ xử lý trên máy chủ công ty |
| **Rủi ro chuyển dữ liệu ra nước ngoài** | Cao. Cần đánh giá chuyển dữ liệu, cơ sở pháp lý và thông báo | Thấp, không phát sinh chuyển dữ liệu |
| **Cần đồng ý của nhân viên** | Gần như bắt buộc, nên có văn bản đồng ý riêng | Vẫn nên có thông báo mục đích; mức yêu cầu thấp hơn |
| **Lưu log và bản sao** | Phải cấu hình để không log ảnh/nội dung; nhà cung cấp có thể lưu theo điều khoản của họ, cần kiểm tra | Kiểm soát hoàn toàn, dễ đặt thời gian xóa |
| **Độ chính xác trên CCCD tiếng Việt** | Thường cao, hiểu bố cục và dấu tiếng Việt tốt; nhưng vẫn có thể "đoán" trường bị mờ | Phụ thuộc chất lượng ảnh; gói tiếng Việt cho CCCD cần thử nghiệm; ảnh mờ, nghiêng, lóa thường lỗi |
| **Phát hiện trường thiếu/không chắc** | Có thể yêu cầu model đánh dấu độ tin cậy, nhưng độ tin cậy do model tự báo, không đo được | Có độ tin cậy từng ký tự/từng vùng, đo và đặt ngưỡng được |
| **Chi phí** | Trả theo token/ảnh; mỗi hồ sơ tốn phí nhỏ nhưng phát sinh | Không có phí bản quyền; tốn công cấu hình và tiền máy chủ |
| **Tốc độ** | Vài giây mỗi ảnh, phụ thuộc mạng và nhà cung cấp | Nhanh nếu máy đủ mạnh; có thể chậm với ảnh lớn |
| **Công sức triển khai** | Vừa: thêm nội dung ảnh vào `OpenRouterClient`, schema JSON, giao diện HR xác nhận | Cao hơn: cài Tesseract/VietOCR, tiền xử lý ảnh (xoay, tăng tương phản), đánh giá độ chính xác |
| **Phụ thuộc bên thứ ba** | Có: khi nhà cung cấp lỗi, quota, hoặc đổi giá thì ảnh hưởng | Không |
| **Bảo trì** | Cập nhật model khi nhà cung cấp đổi | Tự cập nhật gói OCR và mô hình |
| **Phù hợp với yêu cầu "tối thiểu hóa dữ liệu"** | Kém: gửi nguyên ảnh | Tốt: có thể chỉ trích xuất các trường cần thiết, không cần gửi đi đâu |
| **Dự phòng khi lỗi** | Luôn có thể nhập tay | Luôn có thể nhập tay |

---

## 3. Đánh giá theo bộ luật hiện hành

- **Phương án A** cần đủ bốn việc trước khi đưa vào sử dụng: đồng ý của nhân viên; đánh giá tác động xử lý dữ liệu; đánh giá việc chuyển dữ liệu ra nước ngoài qua OpenRouter và nhà cung cấp model; và điều khoản lưu trữ của nhà cung cấp. Thiếu một trong các bước này là rủi ro pháp lý.
- **Phương án B** không phát sinh chuyển dữ liệu ra nước ngoài nên gọn hơn về pháp lý. Vẫn phải có thông báo mục đích, giới hạn thời gian lưu ảnh và phân quyền truy cập.
- Cả hai phương án đều cần giữ bước **HR đối chiếu với giấy tờ gốc trước khi lưu**. Đây là biện pháp kiểm soát chất lượng, không chỉ là yêu cầu pháp lý.

---

## 4. Đề xuất

1. **Nếu ưu tiên an toàn pháp lý và kiểm soát dữ liệu:** chọn **B (OCR cục bộ)** làm mặc định. Chỉ trích xuất các trường cần cho hợp đồng.
2. **Nếu ưu tiên độ chính xác và tốc độ triển khai:** chọn **A**, nhưng chỉ bật sau khi có đồng ý của nhân viên, đánh giá tác động và đánh giá chuyển dữ liệu ra nước ngoài đã hoàn tất.
3. **Phương án kết hợp:** chạy B trước; khi B không đọc được (ảnh mờ, độ tin cậy thấp) thì mới hỏi người dùng có đồng ý gửi ảnh cho A không. Cách này giảm lượng ảnh gửi ra ngoài.

Trước khi chọn, nên thử nghiệm với khoảng 20–30 ảnh giấy tờ mẫu (dùng giấy tờ giả hoặc đã được che thông tin) để đo tỷ lệ đúng từng trường trên cả hai phương án. Không nên dùng CCCD thật của nhân viên để thử nghiệm khi chưa có đồng ý.

---

## 5. Việc cần làm tiếp (không thực hiện trong tài liệu này)

- Đối chiếu Luật 91/2025/QH15 và NĐ 356/2025/NĐ-CP trên Thư viện Pháp luật để xác nhận phân loại CCCD và thủ tục đánh giá.
- Quyết định phương án, sau đó mới viết mã.
- Nếu chọn A: kiểm tra điều khoản lưu dữ liệu của OpenRouter và nhà cung cấp model; cấu hình không lưu log nội dung ảnh.
- Nếu chọn B: chọn gói OCR và thử nghiệm độ chính xác trên bộ ảnh mẫu.

*Tài liệu này không phải tư vấn pháp lý. Cần người phụ trách pháp chế hoặc luật sư xác nhận trước khi triển khai.*
