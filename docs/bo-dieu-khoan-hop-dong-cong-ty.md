# Bộ điều khoản hợp đồng lao động — PeopleOS

> **Trạng thái:** bản nháp để duyệt. Chưa phải văn bản pháp lý có hiệu lực.
> Trước khi dùng với nhân viên thật, cần người phụ trách pháp lý đối chiếu với văn bản gốc của Bộ luật Lao động (BLLĐ) 2019 và các nghị định hướng dẫn hiện hành.
> Các điều được viện dẫn dưới đây lấy từ BLLĐ 2019 và chưa được đối chiếu lại với văn bản gốc trong bản nháp này.

## Phần 0. Quy ước và phạm vi

- **Bên A (Người sử dụng lao động):** [Tên công ty], mã số thuế [...], địa chỉ [...], đại diện bởi [...].
- **Bên B (Người lao động):** theo thông tin trong hợp đồng.
- Bộ điều khoản này áp dụng cho hai loại văn bản trong hệ thống:
  1. **Hợp đồng thử việc** (Phần A): ký khi nhận việc, tạo tài khoản với trạng thái "Thử việc".
  2. **Hợp đồng lao động chính thức** (Phần B): ký sau khi hết thời gian thử việc và được xét ĐẠT.
- Hình thức: hợp đồng lập bằng văn bản, mỗi bên giữ một bản (BLLĐ 2019, Điều 13).

---

## Phần A. Điều khoản hợp đồng thử việc

**A1. Thời gian thử việc** (BLLĐ 2019, Điều 25)

Thời gian thử việc không quá:
| Chức danh | Thời gian thử việc tối đa |
|---|---|
| Quản lý doanh nghiệp; chuyên môn kỹ thuật bậc cao | 180 ngày |
| Chuyên môn từ cao đẳng trở lên | 60 ngày |
| Trung cấp, công nhân kỹ thuật | 30 ngày |
| Công việc khác | 6 ngày |

Công ty áp dụng **60 ngày** cho các vị trí cao đẳng trở lên (ví dụ: Backend Developer, Nhân viên kinh doanh) trừ khi chức danh thuộc nhóm có thời gian dài hơn. Thời gian ghi trong hợp đồng phải đúng với nhóm chức danh.

**A2. Công việc và địa điểm thử việc**
- Chức danh, phòng ban, chi nhánh làm việc ghi rõ trong hợp đồng.
- Mục tiêu công việc trong thời gian thử việc do trưởng bộ phận thống nhất với nhân viên bằng văn bản (không bắt buộc, nên có).

**A3. Tiền lương thử việc** (BLLĐ 2019, Điều 26)
- Tiền lương thử việc **không thấp hơn 85%** mức lương của công việc đó khi chính thức.
- Phụ cấp (ăn trưa, đi lại, điện thoại, khác) được ghi riêng; không tính vào mức 85% nếu không được thỏa thuận.
- Kỳ trả lương: ít nhất một lần mỗi tháng (BLLĐ 2019, Điều 94).

**A4. Bảo hiểm xã hội trong thời gian thử việc**
- Đóng BHXH theo mức lương đóng đã ghi trong hợp đồng theo quy định hiện hành.
- Không đóng BHXH cho tháng mà người lao động không được trả lương từ 14 ngày làm việc trở lên, trừ khi hai bên có thỏa thuận tiếp tục đóng (Luật BHXH 2024, khoản 5 Điều 33). Hệ thống PeopleOS đã áp dụng quy tắc này trong tính lương.

**A5. Chấm dứt thử việc**
- Mỗi bên có quyền chấm dứt thử việc mà không cần lý do và không phải bồi thường, nhưng phải báo trước. Thời gian báo trước tối thiểu theo BLLĐ 2019 (Điều 37 cho người lao động; Điều 35 cho người sử dụng lao động): **3 ngày làm việc** với thử việc, cần đối chiếu.
- Việc chấm dứt phải thể hiện bằng văn bản.

**A6. Kết thúc thử việc và chuyển chính thức**
- Khi hết thời gian thử việc, công ty xét kết quả (ĐẠT / KHÔNG ĐẠT) trước khi ký hợp đồng lao động chính thức.
- Nếu ĐẠT: các bên ký hợp đồng lao động chính thức theo Phần B. Hợp đồng thử việc chấm dứt khi hợp đồng chính thức có hiệu lực.
- Nếu KHÔNG ĐẠT: hợp đồng thử việc chấm dứt theo A5, công ty thông báo bằng văn bản.
- Nếu hết thời gian thử việc mà chưa ký hợp đồng chính thức và vẫn tiếp tục làm việc, quan hệ lao động được xác lập theo quy định về hợp đồng lao động (cần đối chiếu Điều 24 BLLĐ 2019).

---

## Phần B. Điều khoản hợp đồng lao động chính thức

**B1. Loại hợp đồng và thời hạn** (BLLĐ 2019, Điều 20)
- **Không xác định thời hạn** hoặc **xác định thời hạn từ 12 đến 36 tháng**.
- Hợp đồng xác định thời hạn tối đa 36 tháng. Hết hạn mà vẫn làm việc, cần ký lại theo quy định về số lần gia hạn tại Điều 20.
- Hệ thống ghi nhận loại hợp đồng qua mã `INDEFINITE` (không xác định thời hạn) hoặc `FIXED_TERM` (xác định thời hạn, bắt buộc có ngày kết thúc).

**B2. Công việc, địa điểm, thời giờ làm việc** (BLLĐ 2019, Điều 21, 105, 107)
- Công việc, chức danh, bộ phận, chi nhánh làm việc.
- Thời giờ làm việc tối đa **8 giờ mỗi ngày** và **48 giờ mỗi tuần** (Điều 105).
- Làm thêm giờ: tối đa 12 giờ mỗi ngày, 40 giờ mỗi tháng và 200 giờ mỗi năm; chỉ làm khi có sự đồng ý của người lao động (Điều 107).
- Ngày nghỉ hằng tuần, nghỉ lễ, Tết theo Điều 111 và 112.

**B3. Tiền lương, phụ cấp, khấu trừ**
- Mức lương chính không thấp hơn mức lương tối thiểu vùng tại nơi làm việc (BLLĐ 2019, Điều 91).
- Lương làm thêm giờ: ít nhất 150% vào ngày thường, 200% vào ngày nghỉ hằng tuần, 300% vào ngày lễ, Tết, không tính ngày nghỉ được hưởng lương (Điều 98).
- Phụ cấp (ăn trưa, đi lại, điện thoại, khác) ghi riêng từng khoản.
- Kỳ trả lương ít nhất một lần mỗi tháng (Điều 94).
- **Không trừ lương để kỷ luật lao động.** Việc đi muộn, về sớm không dẫn đến cắt lương ngoài quy định về khấu trừ tiền lương (BLLĐ 2019, Điều 127 khoản 2).
- Khấu trừ tiền lương chỉ theo quy định của pháp luật và sự đồng ý bằng văn bản của người lao động (cần đối chiếu Điều 101–102).

**B4. Nghỉ phép và nghỉ việc riêng**
- Nghỉ phép năm tối thiểu **12 ngày** mỗi năm, tăng theo thâm niên theo Điều 113.
- Nghỉ việc riêng có lương theo Điều 115 (kết hôn, tang, con kết hôn...).

**B5. Bảo hiểm xã hội, y tế, thất nghiệp**
- Đóng BHXH, BHYT, BHTN theo quy định hiện hành.
- Lương đóng BHXH không thấp hơn mức lương chính ghi trong hợp đồng.
- Quy tắc không đóng BHXH khi không được trả lương từ 14 ngày trở lên áp dụng như Phần A4.

**B6. Đào tạo và cam kết làm việc** (BLLĐ 2019, Điều 62)
- Nếu công ty chi trả chi phí đào tạo nghề, người lao động phải làm việc đủ thời gian cam kết. Mức bồi thường không vượt quá chi phí đào tạo thực tế; không ghi phạt vi phạm quá mức.
- Hệ thống hiện cảnh báo nếu hợp đồng có thỏa thuận phạt vượt quy định.

**B7. Chấm dứt hợp đồng** (BLLĐ 2019, Điều 35–37)
- Báo trước khi người sử dụng lao động đơn phương chấm dứt: theo loại hợp đồng và căn cứ quy định tại Điều 35.
- Báo trước khi người lao động đơn phương chấm dứt: theo loại hợp đồng quy định tại Điều 37 (ví dụ: 45 ngày với hợp đồng không xác định thời hạn, 30 ngày với hợp đồng xác định thời hạn 12–36 tháng; cần đối chiếu).
- Khi chấm dứt, công ty thanh toán lương và các khoản liên quan trong thời hạn theo Điều 47.
- Biên bản thanh lý hợp đồng cần có chữ ký của cả hai bên (hệ thống đã hỗ trợ theo migration 029).

**B8. Kỷ luật lao động**
- Hình thức kỷ luật, trình tự và thời hiệu áp dụng theo Chương XIV BLLĐ 2019 (Điều 124–127).
- Không áp dụng hình thức phạt bằng tiền hoặc cắt lương để kỷ luật (Điều 127 khoản 2).

**B9. Bảo mật và dữ liệu cá nhân**
- Người lao động cam kết bảo mật thông tin công ty trong và sau thời gian làm việc, trong phạm vi pháp luật cho phép.
- Công ty thu thập, lưu trữ, sử dụng dữ liệu cá nhân đúng mục đích tuyển dụng và quản lý lao động, theo Luật Bảo vệ dữ liệu cá nhân (Luật số 91/2025/QH15, nguyên tắc hạn chế lưu trữ).
- Hồ sơ ứng viên không được tuyển dụng được lưu tối đa 6 tháng kể từ ngày có kết quả, sau đó xóa.

**B10. Các điều khoản khác**
- Quyền sở hữu trí tuệ đối với sản phẩm làm trong công việc thuộc công ty, trừ khi có thỏa thuận khác bằng văn bản.
- Giải quyết tranh chấp: thương lượng, sau đó đưa ra cơ quan có thẩm quyền theo pháp luật.
- Hiệu lực: từ ngày [...]; có hai bản bằng tiếng Việt, mỗi bên giữ một bản.

---

## Phần C. Quy trình nội bộ gắn với hệ thống

| Bước | Thao tác trên hệ thống | Căn cứ |
|---|---|---|
| 1 | Nhận hồ sơ (email hoặc nhập tay), AI chấm CV, HR xem kết quả | Mục 1 luồng tuyển dụng |
| 2 | HR gửi thư mời phỏng vấn (thời gian, địa điểm) | Thư mời phỏng vấn |
| 3 | HR đánh giá sau phỏng vấn: thư báo đạt, hoặc thư cảm ơn | Thư đạt và thư cảm ơn |
| 4 | Thư trúng tuyển, mời ký hợp đồng thử việc | Thư trúng tuyển |
| 5 | Tạo hợp đồng thử việc (Phần A), ký, tải bản scan, duyệt → tạo tài khoản trạng thái "Thử việc" | Phần A |
| 6 | Hết thời gian thử việc: HR xét ĐẠT / KHÔNG ĐẠT | Mục A6 |
| 7 | ĐẠT: tạo hợp đồng chính thức (Phần B), ký, duyệt → chuyển sang "Nhân viên chính thức" | Phần B |

---

## Phần D. Thông tin công ty cần bổ sung

- Tên pháp lý, mã số thuế, địa chỉ trụ sở, người đại diện, chức vụ.
- Mức lương tối thiểu vùng áp dụng cho từng chi nhánh (Hà Nội, TP.HCM, Đà Nẵng, Hải Phòng, Cần Thơ).
- Mức phụ cấp chuẩn cho từng chức danh (nếu có).
- Chính sách làm thêm giờ, nghỉ lễ, nghỉ phép thâm niên.
- Thời gian báo trước khi nghỉ việc đối với từng nhóm chức danh.
- Chính sách đào tạo và cam kết làm việc (nếu có).

---

## Phần E. Ghi chú cho người duyệt

1. Các điều khoản pháp lý trong bản này được soạn dựa trên BLLĐ 2019 và Luật BHXH 2024, **chưa đối chiếu lại** với văn bản hợp nhất hiện hành.
2. Mức lương tối thiểu vùng, mức đóng BHXH và các mốc thời hạn có thể thay đổi theo nghị định mới; cần cập nhật trước mỗi kỳ ký hợp đồng.
3. Hệ thống PeopleOS đã mã hóa một số quy tắc này trong code (thời gian thử việc, lương thử việc tối thiểu 85%, không cắt lương kỷ luật, không đóng BHXH khi nghỉ không lương từ 14 ngày, lưu hồ sơ ứng viên 6 tháng). Khi sửa điều khoản, cần sửa đồng thời code và tài liệu này.
