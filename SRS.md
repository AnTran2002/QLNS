# TÀI LIỆU ĐẶC TẢ YÊU CẦU PHẦN MỀM (SRS)

## Hệ thống Quản lý Nhân sự – QLNS (PeopleOS)

| Thông tin | Nội dung |
|---|---|
| Phiên bản tài liệu | 1.1 |
| Phiên bản ứng dụng | Front-End 2.0.0 |
| Ngày lập | 23/11/2026 |
| Ngày cập nhật | 12/12/2026 |
| Trạng thái | Đang triển khai / tài liệu hóa hệ thống hiện hành |
| Kiến trúc | React 19 + Vite + PHP thuần + MySQL |
| Tài liệu tham chiếu | README.md, HUONG_DAN_KET_NOI_API.md, TAI_KHOAN_DANG_NHAP.md, Front-End/DESIGN.md |

---

## 1. Giới thiệu

### 1.1 Mục đích

Tài liệu này mô tả đầy đủ phạm vi, vai trò, yêu cầu chức năng, yêu cầu phi chức năng, dữ liệu, API, giao diện, ràng buộc và tiêu chuẩn kiểm thử của hệ thống QLNS. Tài liệu dùng làm căn cứ cho phát triển, triển khai, bảo trì và bàn giao dự án.

### 1.2 Phạm vi dự án

QLNS là ứng dụng web quản lý nhân sự và tiền lương bằng tiếng Việt. Mọi tài khoản đều là nhân viên và có cổng tự phục vụ; người dùng có thể được cấp thêm quyền nghiệp vụ HR hoặc Kế toán.

- Khu vực Nhân sự dành cho nhân viên được cấp quyền HR.
- Khu vực Tiền lương dành cho nhân viên được cấp quyền ACCOUNTANT.
- Cổng Cá nhân dành cho mọi nhân viên, bao gồm cả HR và Kế toán.

Phạm vi hiện hành gồm:

- Đăng nhập, xác thực phiên và phân quyền RBAC.
- Quản lý nhân viên và phòng ban.
- Quản lý hợp đồng lao động.
- Điều chỉnh lương theo thời điểm hiệu lực.
- Quản lý kỳ lương, ngày công, OT và tính lương.
- Nhập dữ liệu chấm công từ Excel.
- Khóa sổ kỳ lương và xuất danh sách chuyển khoản.
- Xem và tải phiếu lương.
- Chấm công theo ngày và xem lịch tháng.
- Quản lý đơn nghỉ phép.
- Cập nhật ảnh đại diện.
- Chấm công khuôn mặt tại văn phòng; chấm công bằng OTP qua email cho ngày làm từ xa hoặc công tác.
- Làm thêm giờ theo phiếu được HR duyệt, làm từ xa, công tác và báo cáo công việc hằng tuần.
- Trợ lý Poly AI: hỏi đáp cá nhân và chính sách, soạn nháp đơn nghỉ phép.
- Hồ sơ hợp đồng: tải file .docx, kiểm tra pháp lý, đọc CCCD bằng OCR cục bộ, tạo nháp từ ứng viên, duyệt để cấp tài khoản.
- Ứng tuyển: theo dõi ứng viên, AI gợi ý chấm CV theo mô tả công việc, nhận hồ sơ từ hộp thư, thư mời phỏng vấn, chính sách lưu trữ dữ liệu ứng tuyển.
- Giao diện sáng/tối, responsive và kiểm thử tự động.

### 1.3 Mục tiêu

- Quản lý hồ sơ nhân viên tập trung.
- Giảm thao tác thủ công trong tính lương.
- Đảm bảo dữ liệu lương và kỳ lương được xử lý nhất quán.
- Cho phép nhân viên tra cứu lương, hợp đồng, chấm công và nghỉ phép.
- Áp dụng các quy tắc cơ bản về pháp lý lao động và thuế thu nhập cá nhân tại Việt Nam.

### 1.4 Đối tượng và vai trò

| Vai trò | Mô tả |
|---|---|
| EMPLOYEE | Quyền cơ sở của mọi tài khoản: quản lý hồ sơ cá nhân, xem lương, chấm công, đồng nghiệp và gửi/huỷ đơn nghỉ phép. |
| HR | Quyền bổ sung để quản lý nhân viên, phòng ban, hợp đồng, hồ sơ và duyệt nghỉ phép. |
| ACCOUNTANT | Quyền bổ sung để nhập ngày công/OT, chạy và phát hành lương, quản lý dữ liệu thanh toán. |

### 1.5 Thuật ngữ

| Thuật ngữ | Định nghĩa |
|---|---|
| Gross | Tổng thu nhập trước bảo hiểm và thuế. |
| Net | Lương thực nhận sau trích bảo hiểm và thuế TNCN. |
| OT | Giờ làm thêm ngoài giờ. |
| DRAFT | Kỳ lương đang nhập và tính toán. |
| LOCKED | Kỳ lương đã khóa sổ, không thể sửa dữ liệu công/OT. |
| PAID | Kỳ lương đã được đánh dấu đã thanh toán. |
| PENDING | Đơn nghỉ phép đang chờ duyệt. |
| APPROVED | Đơn nghỉ phép đã được duyệt. |
| REJECTED | Đơn nghỉ phép bị từ chối. |
| CANCELLED | Nhân viên đã huỷ đơn đang chờ duyệt. |

---

## 2. Tổng quan hệ thống

### 2.1 Kiến trúc

```text
Trình duyệt
  React 19 + React Router + TanStack Query
          |
          | HTTP/JSON, PHPSESSID
          v
Proxy Vite / CORS
          |
          v
PHP 8 router (?action=... hoặc RESTful)
          |
          v
Controllers -> Services / Models -> MySQL (PDO)
```

### 2.2 Thành phần

#### 2.2.1 Front-End

- React 19 và Vite 8.
- React Router để phân trang và phân quyền giao diện.
- TanStack Query để tải, cache và làm mới dữ liệu.
- Axios làm lớp truy cập API.
- Tailwind CSS v4, shadcn/ui, Radix, Motion.
- Recharts để vẽ biểu đồ.
- Lucide React cho biểu tượng.
- Sonner để hiển thị thông báo.
- Vitest, jsdom và Testing Library để kiểm thử.

#### 2.2.2 Back-End

- PHP 8 thuần, không framework.
- Router query parameter và một số route RESTful.
- PDO, prepared statement.
- Phiên PHP `PHPSESSID`.
- Tầng Controller, Model, Service và migration.
- Các thành phần tính toán nghiệp vụ:
  - PayrollEngine.
  - PayrollPeriodPolicy.
  - PayrollRunService.
  - PayrollPeriodService.
  - AttendanceService.
  - LeavePolicy.
  - ContractSalaryAdjustmentPolicy.
  - XlsxAttendanceReader.
  - XlsxExportWriter.
  - PayslipRenderer.
  - OvertimePolicy, WorkLocationPolicy, AttendancePunchPolicy, OtpAttendanceController (chấm công).
  - ContractIntake, ContractValidator, CccdOcrService (hồ sơ hợp đồng).
  - CandidateStatus, CvIntake, CvScreener, PiiRedactor, EmailIntake, RetentionPolicy (ứng tuyển).

#### 2.2.3 Cơ sở dữ liệu

- MySQL 8.
- Database mặc định: `qlns`.
- Charset: `utf8mb4_unicode_ci`.
- InnoDB và khóa ngoại.

### 2.3 Người dùng liên quan

- Nhân viên và nhân sự.
- Quản trị viên/HR.
- Ban giám đốc xem tổng quan.
- Quản trị hệ thống triển khai cấu hình.

---

## 3. Yêu cầu chức năng

## FR-01: Đăng nhập và đăng xuất

### FR-01.1

Hệ thống cho phép người dùng đăng nhập bằng mã nhân viên hoặc email kết hợp mật khẩu.

### FR-01.2

Thông tin đăng nhập sai phải được từ chối bằng HTTP 401 và thông báo “Mã nhân viên hoặc mật khẩu không chính xác”.

### FR-01.3

Sau đăng nhập thành công, hệ thống tạo lại phiên PHP và lưu `user_id`, `token` trong session. Quyền HR/ACCOUNTANT được đọc từ bảng `user_roles`.

### FR-01.4

Hệ thống không trả mật khẩu hoặc tài khoản ngân hàng trong phản hồi đăng nhập.

### FR-01.5

Người dùng có thể đăng xuất; thao tác xoá dữ liệu session và cookie phiên.

### FR-01.6

Người chưa đăng nhập truy cập trang bảo vệ sẽ được chuyển về `/login`.

### FR-01.7 Đổi mật khẩu

- Mọi tài khoản đã đăng nhập đổi được mật khẩu của chính mình tại `/doi-mat-khau`, hoặc mục "Đổi mật khẩu" trong menu tài khoản.
- Phải nhập đúng mật khẩu hiện tại (HTTP 401 nếu sai). API `POST ?action=auth/change-password` nhận `current_password` và `new_password`.
- Mật khẩu mới tối thiểu 8 ký tự, gồm cả chữ và số, khác mật khẩu cũ, và không được là mật khẩu mặc định `123456` (HTTP 422 nếu vi phạm).
- Tài khoản đang dùng mật khẩu tạm do Nhân sự cấp phải đổi mật khẩu trước khi vào khu vực nào khác. Màn hình đổi mật khẩu bắt buộc khi đó chỉ có đổi mật khẩu hoặc đăng xuất.
- Chưa có chức năng quên mật khẩu và Nhân sự chưa đặt lại mật khẩu cho nhân viên.

---

## FR-02: Phân quyền truy cập

### FR-02.1

Hệ thống cấp quyền cơ sở `EMPLOYEE` cho mọi tài khoản và có thể gán thêm `HR`, `ACCOUNTANT` độc lập.

### FR-02.2

Người có quyền HR hoặc ACCOUNTANT chuyển giữa khu vực nghiệp vụ được cấp và cổng Cá nhân; việc chuyển khu vực không đổi tài khoản hay dữ liệu cá nhân.

### FR-02.3

API kiểm tra quyền trước khi truy cập dữ liệu nhạy cảm.

### FR-02.4

Mọi người dùng chỉ xem dữ liệu cá nhân của chính mình trong cổng Cá nhân. Quyền HR và ACCOUNTANT được kiểm tra độc lập ở từng API nghiệp vụ.

### FR-02.5

HR chỉ quản lý nghiệp vụ nhân sự; ACCOUNTANT chỉ quản lý nghiệp vụ tiền lương. Không có vai trò quản trị toàn quyền.

---

## FR-03: Quản lý nhân viên

### FR-03.1

HR xem danh sách nhân viên kèm phòng ban, chức danh, trạng thái và hợp đồng mới nhất.

### FR-03.2

HR xem chi tiết một nhân viên.

### FR-03.3

HR tạo nhân viên với tối thiểu các thông tin:

- Mã nhân viên.
- Họ tên.
- Email.
- Phòng ban.
- Chức danh.
- Trạng thái.
- Ngày gia nhập.
- Lương cơ bản.
- Lương đóng bảo hiểm.
- Phụ cấp.
- Số người phụ thuộc.

### FR-03.4

Mỗi tài khoản mới được tạo khi duyệt hợp đồng nhận mật khẩu ban đầu `123456` (hằng `PasswordPolicy::INITIAL_PASSWORD`). Tài khoản này bị buộc đổi mật khẩu ở lần đăng nhập đầu (xem FR-18.1). Mật khẩu ban đầu giống nhau cho mọi tài khoản mới nên phải đổi ngay.

### FR-03.5

HR cập nhật hồ sơ nhân viên nhưng không thay đổi quyền nghiệp vụ, hợp đồng hoặc trường dữ liệu quản trị trái phép.

### FR-03.6

Hệ thống không cho nhân viên tự xoá chính mình.

### FR-03.7

Hệ thống không cho xoá nhân viên có dữ liệu kỳ lương đã khóa sổ hoặc đã thanh toán.

### FR-03.8

Giao diện quản trị hỗ trợ tìm kiếm nhân viên và hiển thị theo phòng ban.

---

## FR-04: Quản lý phòng ban

### FR-04.1

Hệ thống hiển thị nhân viên theo phòng ban.

### FR-04.2

Các phòng ban trong dữ liệu hiện hành được lưu trên trường `users.department`.

### FR-04.3

Giao diện tổng quan phòng ban hỗ trợ thống kê nhân viên và quỹ lương theo phòng ban.

---

## FR-05: Quản lý hợp đồng

### FR-05.1

Mỗi nhân viên có thể liên kết với một hợp đồng chứa:

- Lương cơ bản.
- Lương đóng bảo hiểm.
- Số người phụ thuộc.
- Phụ cấp.
- Ngày tạo.

### FR-05.2

HR xem danh sách hợp đồng và chi tiết hợp đồng.

### FR-05.3

Hệ thống chặn sửa trực tiếp hợp đồng đã lưu.

### FR-05.4

Mọi thay đổi mức lương phải tạo bản ghi điều chỉnh hợp đồng.

### FR-05.5

Điều chỉnh hợp đồng yêu cầu:

- Lương cơ bản.
- Lương đóng bảo hiểm.
- Phụ cấp.
- Số người phụ thuộc.
- Lý do điều chỉnh từ 3–500 ký tự.

### FR-05.6

Điều chỉnh có hiệu lực từ tháng kế tiếp so với ngày tạo điều chỉnh.

### FR-05.7

Một hợp đồng chỉ có một điều chỉnh cho mỗi tháng hiệu lực.

### FR-05.8

Hệ thống lưu mức cũ, mức mới, người thay đổi, lý do và thời điểm tạo.

### FR-05.9

HR xem lịch sử điều chỉnh lương theo hợp đồng.

---

## FR-06: Quản lý kỳ lương

### FR-06.1

ACCOUNTANT tạo kỳ lương theo định dạng `YYYY-MM`.

### FR-06.2

Kỳ mới có trạng thái mặc định `DRAFT`.

### FR-06.3

Hệ thống không cho tạo kỳ lương cho tháng đã qua.

### FR-06.4

Số ngày công chuẩn mặc định là 22 ngày.

### FR-06.5

Kỳ lương không được trùng tháng.

### FR-06.6

Kỳ lương có thể ở ba trạng thái:

1. `DRAFT`.
2. `LOCKED`.
3. `PAID`.

### FR-06.7

Chỉ kỳ `DRAFT` cho phép nhập và sửa ngày công, OT.

### FR-06.8

Kỳ `LOCKED` không cho chỉnh sửa công, OT hoặc tính lại lương.

### FR-06.9

Phiếu lương chỉ hiển thị cho nhân viên ở kỳ `LOCKED` hoặc `PAID`.

---

## FR-07: Tổng hợp ngày công và nhập OT

### FR-07.1

ACCOUNTANT xem danh sách nhân viên cùng dữ liệu công/OT của một kỳ.

### FR-07.2

Ngày công được hệ thống tổng hợp từ các bản ghi chấm công theo ngày có trạng thái `PRESENT`, `LATE` hoặc `REMOTE` và đã hoàn thành đủ giờ vào và giờ ra (công tác tính đủ ngày công theo quy định 8 giờ). Nhắc chấm công tự động (`database/attendance_reminder.php`, chạy vào ngày làm việc): lúc 08:15 nhắc chấm vào cho nhân viên chưa có giờ vào và không nghỉ phép/công tác; lúc 17:15 nhắc chấm ra cho nhân viên đã chấm vào nhưng chưa chấm ra. Thông báo vào mục Thông báo, mỗi loại nhắc chỉ một lần mỗi ngày. Đi muộn (`LATE`, chấm vào từ 08:31 đến 09:30) được ghi nhận trong chấm công và vẫn tính 1 công, **không bị trừ lương** (BLLĐ 2019 Điều 127 khoản 2: không cắt lương thay cho xử lý kỷ luật). Hệ thống không còn tính khoản trừ đi muộn theo phút. ACCOUNTANT không nhập giờ OT thủ công, kể cả trên lưới hoặc qua file Excel. Giờ OT chỉ đến từ phiếu làm thêm đã được HR duyệt (FR-07.10); ngày công không thể chỉnh sửa thủ công.

### FR-07.3

Khi lưu hoặc chạy lại bảng lương, hệ thống tính lại ngày công từ dữ liệu chấm công thực tế theo tháng.

### FR-07.4

Giờ OT không được âm.

### FR-07.5

Mỗi nhân viên chỉ có tối đa một dòng công/OT trong một kỳ.

### FR-07.6

Việc lưu dữ liệu công/OT được tính lại lương trong cùng transaction.

### FR-07.7

Nếu có bất kỳ lỗi dữ liệu hoặc CSDL, hệ thống không lưu kết quả dở dang.

### FR-07.8

ACCOUNTANT có thể nhập toàn bộ bằng file `.xlsx`.

### FR-07.9

Mọi thao tác tạo/cập nhật dữ liệu OT hoặc tính lại lương phải có lý do riêng cho từng nhân viên, dài từ 10 đến 500 ký tự. Lý do được lưu cùng giá trị lương trước/sau, người thao tác và thời điểm; ACCOUNTANT có thể xem lịch sử theo nhân viên và kỳ lương.

---

## FR-08: Nhập OT từ Excel (đã bỏ)

Không còn dùng. Giờ OT chỉ đến từ phiếu làm thêm đã được HR duyệt (FR-07.10). File Excel có giờ OT lớn hơn 0 bị từ chối với HTTP 422. Các mục dưới đây giữ lại để tham chiếu lịch sử.

### FR-08.1

File Excel phải là `.xlsx` và kích thước tối đa 10 MB.

### FR-08.2

Worksheet đầu tiên phải có một trong các nhóm tiêu đề sau:

- `employee_code`, `ot_hours`, `reason`.
- `Mã nhân viên`, `Giờ OT`, `Lý do`.

### FR-08.3

Mỗi mã nhân viên chỉ xuất hiện một lần.

### FR-08.4

File tối đa 10.000 dòng.

### FR-08.5

Mã nhân viên phải tồn tại và có hợp đồng.

### FR-08.6

Backend kiểm tra toàn bộ file trước khi ghi.

### FR-08.7

Mọi dòng trong file được nhập nguyên tử; lỗi ở bất kỳ dòng nào làm rollback toàn bộ.

### FR-08.8

Để đọc và ghi `.xlsx`, môi trường PHP phải có PHP Zip extension.

---

## FR-09: Tính lương

### FR-09.1

Hệ thống tính lương theo công thức tỷ lệ ngày công:

```text
Lương theo công = Lương cơ bản / Số ngày công chuẩn × Số ngày công thực tế
OT = Số giờ OT × (Lương cơ bản / (Số ngày chuẩn × 8)) × Hệ số OT
Gross = Lương theo công + Phụ cấp + OT
BHXH = Lương đóng bảo hiểm × 10.5%   (xem FR-09.1a về kỳ nghỉ không lương từ 14 ngày)
Net = Gross - BHXH - Thuế TNCN
```

### FR-09.1a Không đóng BHXH khi nghỉ không lương từ 14 ngày

Theo Luật BHXH 2024 (khoản 5 Điều 33, hiệu lực từ 01/07/2025), người không được hưởng lương từ 14 ngày làm việc trở lên trong tháng thì không đóng BHXH tháng đó, và người sử dụng lao động cũng không đóng. Hệ thống (`PayrollEngine`, hằng `PayrollConfig::BHXH_UNPAID_DAYS_THRESHOLD = 14`) tính:

- Số ngày không lương = công chuẩn đến mốc tính − ngày công thực tế (kể cả ngày lễ đã trả) − ngày ốm được BHXH trợ cấp.
- Chỉ đếm các ngày đã qua. Kỳ đang mở chưa hết tháng không tính ngày chưa tới (`elapsed_standard_days`, lấy từ `PayrollInputs`).
- Nếu số ngày không lương ≥ 14 thì BHXH, BHYT, BHTN của người lao động và phần công ty đóng đều bằng 0. Ghi chú trong phiếu lương nêu lý do.

Hệ thống chưa có tùy chọn để hai bên thỏa thuận tiếp tục đóng BHXH trong tháng nghỉ không lương. Mức đóng trong trường hợp đó chưa được quy định trong hệ thống. Quy định này dựa trên tóm tắt các nguồn báo chí và cần đối chiếu với văn bản luật gốc trước khi áp dụng chính thức.

### FR-09.2

Hệ suất làm thêm mặc định là 1.5.

### FR-09.3

Hệ thống chỉ tính lại kỳ ở trạng thái `DRAFT`.

### FR-09.4

Mọi nhân viên trong kỳ phải có dữ liệu công/OT và hợp đồng.

### FR-09.5

Tính lương chạy trong transaction cho toàn kỳ.

### FR-09.6

Hệ thống lưu:

- Gross.
- BHXH.
- Giảm trừ gia cảnh.
- Thuế TNCN.
- Net.
- Ngày công.
- Giờ OT.

### FR-09.7

Từ năm 2026:

- Giảm trừ bản thân: 15.500.000 đồng/tháng.
- Giảm trừ mỗi người phụ thuộc: 6.200.000 đồng/tháng.
- Biểu thuế lũy tiến 5 bậc: 5%, 10%, 20%, 30%, 35%.

### FR-09.8

Trước năm 2026:

- Giảm trừ bản thân: 11.000.000 đồng/tháng.
- Giảm trừ mỗi người phụ thuộc: 4.400.000 đồng/tháng.
- Hệ thống vẫn giữ biểu thuế 7 bậc tương ứng trong engine.

### FR-09.9

Phần OT cao hơn tiền lương giờ bình thường được loại khỏi thu nhập tính thuế khi OT có hệ số lớn hơn 1.

### FR-09.10

Toàn bộ phụ cấp cố định hiện được xem là thu nhập chịu thuế do dữ liệu không phân loại khoản phụ cấp miễn thuế.

### FR-09.11

Thuế được tính theo giả định nhân viên là cá nhân cư trú làm việc theo hợp đồng lao động đủ điều kiện.

### FR-09.12

Hệ thống chưa xử lý quyết toán thuế năm, cá nhân không cư trú, hợp đồng ngắn hạn hoặc tổng hợp nhiều nguồn thu nhập.

### FR-09.13 Trợ cấp ốm đau BHXH

Ngày ốm (từ bảng nghỉ phép loại `SICK`) được trợ cấp 75% mức lương đóng BHXH theo ngày công chuẩn: `BHXH_base ÷ công chuẩn × số ngày ốm × 75%`. Khoản này do quỹ BHXH chi trả nên không cộng vào Gross, không chịu thuế TNCN, nhưng được cộng vào thực nhận. Giới hạn 30 ngày/năm theo số năm đóng BHXH chưa được kiểm tra xuyên kỳ; hiện chỉ kiểm soát trong từng kỳ.

### FR-09.14 Thưởng, tạm ứng, khấu trừ khác

ACCOUNTANT ghi khoản vào kỳ đang `DRAFT` (`payroll/extras`), mỗi khoản phải có lý do 10–500 ký tự:

- `BONUS`: thưởng, cộng vào Gross và chịu thuế TNCN.
- `ADVANCE`: tạm ứng, chỉ trừ vào thực nhận, không ảnh hưởng thuế hay bảo hiểm.
- `DEDUCTION`: khấu trừ khác, chỉ trừ vào thực nhận.

Sau khi thêm hoặc xoá khoản, phải chạy lại bảng lương để cập nhật thực nhận.

### FR-09.15 Miễn thuế phụ cấp theo khoản

Phụ cấp được tách theo khoản (ăn trưa, đi lại, điện thoại, khác). Mức miễn thuế cho từng khoản nằm trong `PayrollConfig::TAX_EXEMPT_ALLOWANCE_CAPS`. Mặc định mọi mức là 0, tức chưa miễn khoản nào. Kế toán phải xác nhận mức trước khi đặt số dương.

### FR-07.10 Giờ làm thêm theo giờ ra thực tế

Giờ OT của ngày trong tuần được tính từ giờ ra: `OT = giờ ra − giờ kết thúc ca`, không bỏ phút nào. Nếu làm tròn, chỉ làm tròn lên đến 0,01 giờ (`OvertimePolicy`), để không thiệt người lao động. Ngày nghỉ hằng tuần và ngày lễ không đối chiếu tự động. Giới hạn 40 giờ/tháng và 300 giờ/năm được kiểm tra (BLLĐ 2019 Điều 107).

Kế toán đối chiếu bằng `payroll/overtime-check` (chỉ đọc). Áp dụng bằng POST cùng endpoint, chỉ cho kỳ đang nháp, bắt buộc lý do 10–500 ký tự. Mỗi thay đổi được ghi vào `attendance_ot_corrections` (giá trị cũ, mới, lý do, người thực hiện). Áp dụng bị từ chối nếu làm vượt 40 giờ/tháng của bất kỳ nhân viên nào. Sau khi áp dụng phải chạy lại bảng lương.

### FR-09.17 Làm việc vào ngày lễ, tết

Ngày lễ có đi làm được trả TỔNG 300% lương giờ cho số giờ đã làm (3 lần lương giờ, không cộng thêm lương ngày công), theo Điều 98 BLLĐ 2019. Ngày đó không được tính là ngày công thường và không cộng vào giờ OT, nên không cần phiếu. Phần vượt lương giờ thường (2 lần lương giờ) được miễn thuế TNCN theo cách áp dụng cho làm thêm giờ.

### FR-09.18 Trần ngày hưởng ốm đau BHXH

Trợ cấp ốm đau (75% lương đóng BHXH) chỉ tính cho số ngày không vượt trần theo số năm đóng BHXH (`users.bhxh_years`): dưới 15 năm: 30 ngày/năm; từ 15 đến dưới 30 năm: 40 ngày/năm; từ 30 năm trở lên: 60 ngày/năm. Số ngày đã hưởng trước đó trong năm được cộng dồn từ các phiếu nghỉ ốm đã duyệt. Số năm đóng BHXH trong database hiện là dữ liệu DEMO.

### FR-09.16 Sửa sai kỳ đã khóa hoặc đã chi trả

Kỳ `LOCKED` và `PAID` không được mở lại. Sai sót được sửa bằng khoản điều chỉnh (`payroll/prior-adjustments`): kỳ gốc giữ nguyên, khoản chênh lệch (có thể âm, lý do 10–500 ký tự) được cộng vào kỳ đích đang `DRAFT` sau kỳ gốc.

---

## FR-10: Khóa sổ kỳ lương

### FR-10.1

ACCOUNTANT chỉ được khóa kỳ ở trạng thái `DRAFT`, và chỉ khi kỳ lương đã kết thúc: từ ngày 01 của tháng sau trở đi (HTTP 409). Trong tháng của kỳ không khóa được, dù đã tính lương.

### FR-10.2

Tất cả nhân viên phải có dữ liệu công/OT, hợp đồng và kết quả lương hợp lệ.

### FR-10.3

Nếu dữ liệu thay đổi sau lần tính, hệ thống yêu cầu tính lại toàn kỳ trước khi khóa.

### FR-10.4

Khóa sổ chạy nguyên tử.

### FR-10.5

Sau khi khóa:

- Không sửa công/OT.
- Không tính lại lương.
- Phiếu lương được công bố cho nhân viên.

---

## FR-11: Tài khoản nhận lương

### FR-11.1

Mỗi nhân viên có thể lưu:

- Tên ngân hàng.
- Chủ tài khoản.
- Số tài khoản.

### FR-11.2

ACCOUNTANT cập nhật tài khoản nhận lương.

### FR-11.3

Thông tin tài khoản không được trả trong phản hồi đăng nhập.

---

## FR-12: Xuất danh sách chuyển khoản

### FR-12.1

Hệ thống xuất file `.xlsx` chuyển khoản cho kỳ `LOCKED`.

### FR-12.2

File gồm:

- Mã nhân viên.
- Tên nhân viên.
- Ngân hàng.
- Chủ tài khoản.
- Số tài khoản.
- Số tiền Net.
- Nội dung chuyển khoản.

### FR-12.3

Hệ thống không tạo file nếu còn nhân viên thiếu tài khoản ngân hàng.

### FR-12.4

Phản hồi trả danh sách mã nhân viên thiếu tài khoản để ACCOUNTANT xử lý.

---

## FR-13: Phiếu lương điện tử

### FR-13.1

EMPLOYEE xem phiếu lương của chính mình.

### FR-13.2

Phiếu lương chỉ có ở kỳ `LOCKED` hoặc `PAID`.

### FR-13.3

Phiếu hiển thị các cấu phần lương và thuế.

### FR-13.4

EMPLOYEE tải phiếu lương dạng HTML tự chứa để mở, in hoặc lưu thành PDF.

---

## FR-14: Chấm công theo ngày

### FR-14.1

EMPLOYEE xem lịch chấm công theo tháng.

### FR-14.2

Lịch bắt đầu theo Thứ Hai và hiển thị theo 7 cột.

### FR-14.3

Mỗi bản ghi chấm công gồm:

- Ca làm.
- Giờ bắt đầu/kết thúc ca.
- Giờ vào/ra.
- Trạng thái.
- Giờ làm.
- Giờ OT.
- Ghi chú.

### FR-14.4

Trạng thái chấm công gồm:

- `PRESENT`: đi làm tại văn phòng.
- `LATE`: đi làm tại văn phòng nhưng vào sau 08:30. Vẫn tính công, không bị trừ lương.
- `REMOTE`: làm việc từ xa theo phiếu làm từ xa đã được HR duyệt (FR-07.13). Được tính công khi có giờ vào và giờ ra.
- `BUSINESS_TRIP`: công tác theo phiếu đã được HR duyệt. Tính đủ ngày công, không cần giờ vào/ra.
- `LEAVE`: nghỉ phép theo đơn đã được HR duyệt (FR-15.19). Không có giờ vào/ra. Đây không phải trạng thái làm việc từ xa.
- `ABSENT`: nghỉ không phép hoặc chấm công muộn quá hạn. Không có giờ vào/ra, không tính công.

Lưu ý phân biệt: `REMOTE` là trạng thái ngày. Cột `attendance_punches.method = REMOTE` chỉ ghi phương thức chấm ra bằng OTP cho ngày làm từ xa, không quyết định ngày đó là làm từ xa.

### FR-14.5

Giao diện thống kê:

- Tổng buổi đi làm.
- Buổi nghỉ.
- Giờ làm.
- Giờ OT.
- Số phút đi muộn.

---

### FR-14.x Nghỉ không phép khi không có giờ chấm công

- Một ngày ghi `PRESENT` hoặc `LATE` mà không có cả giờ vào lẫn giờ ra được tính là **nghỉ không phép** (`ABSENT`), không tính là ngày công.
- Ngày làm việc không có bản ghi chấm công nào được tính là **nghỉ không phép**, trừ khi đã có phiếu nghỉ phép, phiếu làm từ xa hoặc công tác được duyệt cho ngày đó.
- Chỉ tính từ ngày vào làm (ngày bắt đầu hợp đồng mới nhất) đến ngày nghỉ việc (nếu có), bỏ qua thứ Bảy, Chủ nhật và ngày lễ. Hôm nay chỉ tính vắng khi đã quá 09:30 mà chưa có giờ chấm vào (FR-19.3); trước 09:30 chưa tính.
- Quy tắc này áp dụng khi tính lương và khi hiển thị lịch chấm công của nhân viên (ngày vắng hiện là "Vắng không phép"). Hai nơi dùng cùng một nguồn. Không ghi thêm dòng vào CSDL. Kỳ đã chốt không đổi cho đến khi tính lại.
- Trạng thái `REMOTE`, `BUSINESS_TRIP`, `LEAVE` đã duyệt không có giờ chấm vẫn giữ nguyên.

## FR-15: Quản lý nghỉ phép

### FR-15.1

Hệ thống hỗ trợ bốn loại nghỉ:

- `ANNUAL`: phép năm.
- `SICK`: nghỉ ốm.
- `UNPAID`: nghỉ không lương.
- `OTHER`: việc riêng có lương.

### FR-15.2

EMPLOYEE xem quỹ phép năm trong năm hiện tại gồm:

- Tổng quỹ.
- Đã nghỉ.
- Đang chờ.
- Còn lại.

### FR-15.3

Quỹ phép năm cơ bản là 12 ngày.

### FR-15.4

Năm đầu làm việc tính phép theo tỉ lệ số tháng còn lại, tính cả tháng bắt đầu.

### FR-15.5

Thêm 1 ngày phép cho mỗi đủ 5 năm thâm niên.

### FR-15.6

Chỉ ngày làm từ Thứ Hai đến Thứ Sáu được tính trong đơn.

### FR-15.7

Mỗi đơn tối đa 30 ngày làm việc.

### FR-15.8

Đơn không được kéo dài sang năm khác.

### FR-15.9

Mọi loại đơn nghỉ, bao gồm nghỉ ốm, không được bắt đầu trong quá khứ.

### FR-15.10

Khoảng thời gian đã có đơn `PENDING` hoặc `APPROVED` không được tạo đơn trùng.

### FR-15.12

Quỹ phép tính cả đơn đang chờ duyệt.

### FR-15.13

EMPLOYEE tạo đơn nghỉ với lý do từ 3–500 ký tự.

### FR-15.14

EMPLOYEE huỷ được đơn đang `PENDING` của chính mình.

### FR-15.15

HR xem tất cả đơn, thống kê và lọc theo trạng thái.

### FR-15.16

HR duyệt hoặc từ chối đơn `PENDING`.

### FR-15.17

Từ chối đơn bắt buộc có lý do từ 3 ký tự trở lên.

### FR-15.18

Duyệt/từ chối đơn được thực hiện trong transaction và chỉ áp dụng cho đơn `PENDING`.

### FR-15.19

Khi đơn được duyệt, hệ thống ghi trạng thái `LEAVE` vào các ngày làm việc tương ứng trong `attendance_records`.

### FR-15.20 Tự từ chối đơn quá hạn

- Đơn còn `PENDING` mà ngày kết thúc đã qua (trước hôm nay) được hệ thống tự chuyển sang `REJECTED`.
- Lý do ghi vào đơn: "Tự động từ chối: đơn đã quá hạn duyệt (kết thúc ngày dd/mm/yyyy). Nếu vẫn cần nghỉ, hãy tạo đơn mới." Nhân viên nhận thông báo.
- Do `database/leave_auto_reject.php` thực hiện hằng ngày (`--dry` chỉ liệt kê). Chỉ tác động đơn `PENDING`, nên chạy lại nhiều lần vẫn an toàn.

---

## FR-16: Hồ sơ cá nhân

### FR-16.1

EMPLOYEE xem mã nhân viên, email, phòng ban, chức danh, ngày vào làm, hợp đồng và lương.

### FR-16.2

EMPLOYEE xem đồng nghiệp cùng phòng ban.

### FR-16.3

Người dùng đăng nhập có thể cập nhật ảnh đại diện.

### FR-16.4

Ảnh được thu nhỏ trên trình duyệt trước khi gửi.

### FR-16.5

Chỉ cho phép JPEG, PNG và WebP.

### FR-16.6

Ảnh tối đa 400 KB sau khi nén.

### FR-16.7

Người dùng có thể xoá ảnh đại diện.

---

## FR-17: Giao diện tổng quan

### FR-17.1

HR và ACCOUNTANT có các khu vực riêng, chỉ chứa các module theo quyền được cấp; cổng Cá nhân vẫn giữ nguyên cho cả hai.

### FR-17.2

EMPLOYEE có trang tổng quan cá nhân.

### FR-17.3

Biểu đồ lương sử dụng Recharts:

- Thu nhập Gross/Net theo thời gian.
- Quỹ lương theo kỳ.
- Giờ làm và OT theo ngày.
- Ngày công theo kỳ.
- OT theo kỳ.

### FR-17.4

Quỹ lương theo phòng ban hiển thị bằng thanh ngang.

### FR-17.5

Hệ thống hỗ trợ giao diện sáng và tối.

### FR-17.6

Giao diện responsive trên desktop, tablet và mobile.

### FR-17.7

Bảng dữ liệu ẩn cột phụ trên màn hình nhỏ.

### FR-17.8

Giao diện dùng ngôn ngữ thiết kế Apple: nền sáng/tối, xanh dương làm màu nhấn, nút pill và khối tile tối.

---

## FR-18: Bảo mật tài khoản và vòng đời hợp đồng

### FR-18.1 Mật khẩu tạm bắt buộc đổi

- Tài khoản tạo từ hợp đồng có `users.must_change_password = 1`.
- Khi cờ này bật, router chặn mọi API trừ `me`, `logout`, `login`, `meta` và `auth/change-password`, trả HTTP 403 với mã `PASSWORD_CHANGE_REQUIRED`.
- Giao diện hiển thị màn hình đổi mật khẩu trước khi vào bất kỳ khu vực nào.
- Mật khẩu mới tối thiểu 8 ký tự, gồm chữ và số, không trùng `123456` và không trùng mật khẩu cũ. Sau khi đổi, cờ được tắt.
- Tài khoản cũ trước migration 018 không bị ép đổi tự động. Muốn buộc đổi, chạy `UPDATE users SET must_change_password = 1;`.

### FR-18.2 Cảnh báo hợp đồng sắp hết hạn

HR xem danh sách hợp đồng xác định thời hạn đang hiệu lực đã hết hạn hoặc sẽ hết hạn trong N ngày (`contracts/expiring`, mặc định 30). Mỗi dòng có trạng thái `EXPIRED` hoặc `EXPIRING`.

### FR-18.3 Chấm dứt hợp đồng

HR chấm dứt hợp đồng với ngày chấm dứt và lý do 10–500 ký tự (`contracts/terminate`). Bắt buộc có **biên bản chấm dứt đã ký** (file PDF, JPG hoặc PNG, tối đa 10 MB) và hai xác nhận: biên bản đã có chữ ký của công ty, và đã có chữ ký của người lao động. Thiếu bất kỳ điều kiện nào thì từ chối (HTTP 422) và không chấm dứt. File và hai xác nhận được lưu trên hợp đồng (migration 029) để đối chiếu; hệ thống không tự xác minh chữ ký. Hợp đồng chuyển `status = TERMINATED`, hồ sơ nhân viên chuyển "Đã thôi việc" và nhân viên nhận thông báo. Hợp đồng đã chấm dứt không lập phụ lục được nữa. Khi tính lương, nhân viên có hợp đồng chấm dứt trước đầu kỳ bị loại khỏi kỳ; nghỉ giữa tháng vẫn được tính theo ngày công thực tế.

### FR-18.4 Phụ lục hợp đồng

HR thay đổi các điều khoản không phải lương qua phụ lục (`contracts/addenda`): chức danh, chi nhánh, phòng ban, số giờ và số ngày làm việc, số ngày phép năm. Mỗi phụ lục lưu giá trị cũ, giá trị mới và lý do. Phụ lục áp dụng ngay trong ngày ghi nhận (ngày hiệu lực phải là hôm nay) và phải đáp ứng các ngưỡng pháp lý như hợp đồng gốc (ví dụ phép năm tối thiểu 12 ngày, không quá 8 giờ mỗi ngày). Thay đổi lương vẫn đi qua điều chỉnh lương (FR-05).

---

### FR-18.5 Gia hạn hợp đồng xác định thời hạn

HR gia hạn hợp đồng xác định thời hạn đang hiệu lực (`contracts/renew`) với số hợp đồng mới và lý do 10–500 ký tự. Hợp đồng mới bắt đầu ngay sau ngày hết hạn cũ (không trước hôm nay), sao chép điều khoản lương và công việc; hợp đồng cũ chuyển trạng thái `ENDED`. Theo Điều 20 BLLĐ 2019: nếu đã có hai hợp đồng xác định thời hạn, lần gia hạn tiếp theo bắt buộc thành không xác định thời hạn. Mỗi lần gia hạn ghi phụ lục (lý do) và thông báo cho nhân viên.

### FR-01.8 Chặn tài khoản đã thôi việc

Tài khoản có trạng thái "Đã thôi việc" không đăng nhập được (HTTP 403). Phiên còn mở của người đó không dùng được bất kỳ API nào, kể cả `me`, chỉ còn đăng xuất.

### FR-07.12 Hạn tạo phiếu và phiếu ngoại lệ

Phiếu làm thêm chỉ tạo được khi đã làm xong khung giờ OT: giờ kết thúc phiếu phải đã qua (tính đến giây theo giờ thực tế). Không tạo phiếu trước giờ kết thúc, kể cả trong ngày. Phiếu cũng phải khớp giờ ra thực tế: ngày đó phải có giờ ra, và giờ ra không sớm hơn giờ kết thúc phiếu quá 10 phút (ví dụ phiếu 17:30–19:00 hợp lệ với giờ ra 18:50 hoặc 19:10, không hợp lệ với giờ ra 17:35). Khi giờ ra muộn hơn, phiếu vẫn chỉ tính tới giờ kết thúc phiếu. Phiếu chỉ tạo được cho ngày đã làm việc **tại văn phòng** (chấm công `PRESENT` hoặc `LATE`). Ngày làm từ xa (`REMOTE`), công tác (`BUSINESS_TRIP`), nghỉ phép hoặc vắng không được tạo phiếu OT, kể cả phiếu ngoại lệ của HR (HTTP 422). Nhân viên chỉ tạo được phiếu làm thêm trong 7 ngày kể từ ngày làm thêm (`OvertimePolicy::REQUEST_DEADLINE_DAYS`, quy định nội bộ cần công ty xác nhận). Quá hạn thì HR mở phiếu ngoại lệ (`overtime/late`) kèm lý do quá hạn; người tạo phiếu ngoại lệ không được tự duyệt. Không tạo phiếu cho kỳ lương đã khoá, và không duyệt phiếu thuộc kỳ đã khoá. Tổng giờ OT (phiếu đang chờ và đã duyệt) trong tháng không vượt 40 giờ. Một script nhắc hạn (`database/overtime_deadline_reminder.php`) gửi thông báo cho nhân viên còn 1 ngày để tạo phiếu, chạy hằng ngày bằng bộ lập lịch của hệ điều hành.

### FR-07.13 Làm việc từ xa và công tác

- **Làm việc từ xa (REMOTE):** tối đa 4 ngày làm việc mỗi tháng (tính cả phiếu chờ duyệt), phiếu nằm trong một tháng. Khi HR duyệt, các ngày được ghi trạng thái `REMOTE` và tính là ngày công. Giờ làm của ngày từ xa khớp thực tế: chưa chấm ra thì 0 giờ, và giờ làm chỉ được tính khi có giờ vào/ra thật (OTP chấm ra). Ngày công không phụ thuộc vào số giờ này.
- **Công tác (BUSINESS_TRIP):** mỗi ngày làm việc trong phiếu được tính đủ ngày công, tối đa 31 ngày làm việc mỗi phiếu. Khi HR duyệt, các ngày được ghi `BUSINESS_TRIP` với 8 giờ làm mặc định, không có giờ vào/ra.
- Phiếu phải được tạo trước ngày bắt đầu. HR duyệt; người tạo không tự duyệt. Duyệt không ghi đè ngày đã có giờ vào/ra thật (báo lỗi để HR xử lý).
- **HR làm đơn:** phiếu của HR phải do HR khác duyệt. Hệ thống chặn HR tự duyệt (HTTP 403, `SELF_REVIEW`); trên trang duyệt, phiếu của chính người đăng nhập chỉ hiện ghi chú "Phiếu của bạn, cần HR khác duyệt". Hiện có hai tài khoản HR (NV001, NV008); nếu chỉ còn một HR thì phiếu của người đó chưa có người duyệt, cần bổ sung người duyệt (chưa triển khai).
- Hai trạng thái này không tạo OT: OT vẫn chỉ đến từ phiếu làm thêm đã duyệt.
- **Báo cáo công việc hằng tuần:** tuần (thứ Hai đến Chủ nhật) có ít nhất một ngày làm từ xa đã duyệt thì bắt buộc nộp báo cáo, 50–2000 ký tự. Không nộp báo cáo cho tuần chưa diễn ra. Nộp lại thì cập nhật nội dung. HR xem danh sách nhân viên thiếu báo cáo theo tuần (`work-reports/missing`).

### FR-07.11 Khoá nhập OT thủ công

Giờ OT chỉ đến từ phiếu làm thêm đã được HR duyệt. Mọi nhập OT lớn hơn 0 (kể cả Excel) bị từ chối với HTTP 422. Màn hình chấm công của kế toán chỉ hiển thị OT theo phiếu đã duyệt.
Khi tính lương, OT lấy từ phiếu đã duyệt, tính theo giờ ra thực tế; không dùng số OT đã lưu trong chấm công (có thể là dữ liệu cũ). Không có phiếu duyệt thì OT = 0.
Lưới ngày công và OT của kế toán: dòng chưa lưu phiếu lương hiển thị Gross/Net **mô phỏng** (chữ nghiêng, không ghi vào CSDL) từ ngày công, OT đã duyệt và các khoản khác. Nhân viên và HR nhận thông báo khi phiếu được duyệt hoặc từ chối.

---

## FR-19: Chấm công khuôn mặt tại văn phòng

### FR-19.1 Điều kiện chấm công

Nhân viên chỉ chấm vào/ra khi đồng thời thoả ba điều kiện, kiểm tra theo đúng thứ tự sau:

1. IP của máy gọi API (`REMOTE_ADDR`, không tin `X-Forwarded-For`) thuộc một dải trong `office_networks` đang bật. HR quản lý danh sách tại "Nhân sự → Mạng văn phòng".
2. Nhân viên đã đăng ký khuôn mặt, kèm đồng ý (`consent` bắt buộc).
3. Khuôn mặt khớp hồ sơ: khoảng cách Euclid giữa hai đặc trưng 128 số nhỏ hơn 0.6.

Bản demo có sẵn hai dòng `127.0.0.1/32` và `::1/128` để mô phỏng bằng localhost. Hai dòng này phải xoá khi triển khai thật.

### FR-19.2 Đăng ký khuôn mặt

- Trình duyệt tải model nhận diện từ `/models`, chụp trung bình tối thiểu 3 khung hình và tính 128 số đặc trưng.
- Ảnh không được gửi lên máy chủ và không được lưu. Chỉ lưu đặc trưng số và thời điểm đồng ý trong `face_templates`.
- Đăng ký lại chỉ được thực hiện bằng chính khuôn mặt đã đăng ký: khuôn mặt mới phải khớp hồ sơ hiện có (khoảng cách dưới 0,6), nếu không bị từ chối với HTTP 403 `FACE_MISMATCH`. Hồ sơ cũ được giữ nguyên khi đăng ký lại thất bại.
- Khi nhân viên thay đổi lớn (ví dụ đổi kiểu tóc, đeo kính) hoặc hồ sơ lỗi, HR đặt lại hồ sơ bằng `POST ?action=attendance/face/reset` với `user_id`. Sau đó nhân viên đăng ký mới. Nhân viên không tự đặt lại được (HTTP 403).
- Khuôn mặt đã thuộc tài khoản khác (khoảng cách dưới 0.6) bị từ chối với HTTP 409 (`FACE_DUPLICATE`). Thông báo không tiết lộ tài khoản nào đang giữ khuôn mặt đó. Một người không thể có hai tài khoản cùng chấm công bằng khuôn mặt của mình. Trường hợp nhầm lẫn (anh em sinh đôi, người giống nhau) do HR xử lý.

### FR-19.3 Chấm vào, chấm ra

- Chấm vào sau 08:30 ghi trạng thái `LATE` (đi muộn); trước hoặc đúng 08:30 ghi `PRESENT`.
- Hạn chấm vào là 09:30:00 (kể cả mốc này). Chấm sau 09:30:00 bị từ chối với HTTP 403 (`CHECKIN_WINDOW_CLOSED`) và ngày đó được ghi `ABSENT`, không có giờ vào, **không tính công** trong bảng lương. Các lần chấm sau đó trong ngày bị từ chối với HTTP 409.
- Giờ làm tính trong ca 08:30–17:30, trừ 1 giờ nghỉ trưa cố định, tối đa 8 giờ. Hệ thống không kiểm tra thời điểm nghỉ trưa thực tế.
- Mỗi ngày tối đa một lần vào và một lần ra. Chấm trùng bị từ chối với HTTP 409.
- Ngày đã có phiếu làm từ xa, công tác hoặc nghỉ phép được duyệt không chấm tại văn phòng (HTTP 409).
- Mỗi lần chấm ghi một dòng trong `attendance_punches` (IP, độ lệch khuôn mặt, thời điểm).
- Chấm thành công ghi vào `attendance_records` cùng ngày, không cần HR duyệt.

### FR-19.4 Phạm vi chưa làm

- Chấm từ xa và công tác bằng OTP: xem FR-20.
- Chống giả mạo (kiểm tra người thật, liveness): chưa có. Hệ thống chỉ so khớp đặc trưng khuôn mặt, nên ảnh tĩnh có thể vượt qua bước này. Cần nói rõ rủi ro này khi trình bày với khách hàng.
- Giao diện chấm công cần camera và trình duyệt hỗ trợ `getUserMedia` (Chrome, Edge).

---

## FR-21: Poly AI — trợ lý của PeopleOS

- Poly AI là nút tròn nổi ở góc dưới phải, hiện khi đã đăng nhập. Bấm để mở khung chat, bấm thu nhỏ để về nút tròn. Không nằm trong menu.
- Khi bật Poly AI lên, hệ thống mở đoạn chat gần nhất trong lịch sử của người dùng. Chỉ tạo đoạn chat mới khi chưa có đoạn nào. Khi xoá hết các đoạn, hệ thống tự tạo đoạn mới.
- Câu chào mở đầu mỗi đoạn chat mới: "Chào {họ tên}, tôi là Poly AI, trợ lý nhỏ của PeopleOS. Bạn cần tôi hỗ trợ điều gì ?".
- Lịch sử đoạn chat lưu trên máy chủ theo người dùng (`chat_conversations`, `chat_messages`, migration 028). Xem lại qua mục lịch sử; người khác không xem, hỏi tiếp hoặc xoá được đoạn chat của người khác (HTTP 404).
- Xoá đoạn chat: `POST ?action=chat/delete` với `conversation_id`. Giao diện hỏi xác nhận trước khi xoá. Xoá không khôi phục được; tin nhắn trong đoạn đó bị xoá theo.
- Biểu tượng nút tròn là robot (Bot).
- Hỏi đồng nghiệp cùng phòng (ví dụ "đồng nghiệp trong phòng của tôi đang gồm những ai"): trả về tên, mã và chức danh của người cùng phòng ban (không gồm chính người hỏi, không có lương hay email), đúng với trang Đồng nghiệp.
- Khi câu trả lời là "không có trong tài liệu" hoặc từ chối, không kèm danh sách nguồn.
- Hỏi thu nhập của mình (ví dụ "tháng này tôi làm được bao nhiêu tiền"): nếu kỳ của tháng đã chi thì trả số đã chi; nếu chưa thì trả số tạm tính theo cùng cách với màn hình lương, ghi rõ là tạm tính và đến ngày nào.
- Hỏi số ngày phép còn lại (ví dụ "tôi còn bao nhiêu ngày nghỉ phép"): trợ lý trả về quỹ phép năm hiện tại, đã nghỉ, đang chờ duyệt và còn lại. Cùng công thức với FR-15 (quỹ cơ bản 12 ngày, năm đầu tính theo tháng, cộng 1 ngày mỗi 5 năm thâm niên).
- API: `POST ?action=chat/new`, `GET ?action=chat/conversations`, `GET ?action=chat/messages&conversation_id=`, `POST ?action=chat/ask` với `question` 5–500 ký tự và `conversation_id` tùy chọn.
- Câu hỏi về dữ liệu của chính người hỏi (ngày công, nghỉ phép, phiếu lương, làm thêm giờ, làm từ xa) được trả lời bằng **mẫu nội bộ** lấy từ CSDL của người đăng nhập. Dữ liệu này không gửi ra dịch vụ AI bên ngoài. Ngày công dùng cùng cách tính với bảng lương.
- Câu hỏi tổng hợp của công ty (số nhân viên theo phòng, số đơn đang chờ duyệt) chỉ trả lời cho tài khoản HR, bằng mẫu nội bộ, chỉ đếm số lượng và không có tên hay dữ liệu của từng người. Người không phải HR nhận thông báo từ chối.
- Tài liệu cho câu hỏi chính sách gồm SRS.md, README.md và **quy tắc công khai** sinh từ code (`PolicyFacts`): biểu bảo hiểm, thuế TNCN, làm thêm giờ, nghỉ phép, ốm đau, thử việc, chấm công, làm từ xa, khoản thu hồi, và hướng dẫn tìm màn hình theo vai trò. Không chứa dữ liệu của nhân viên nào.
- Trợ lý không đọc toàn bộ hệ thống và không gửi dữ liệu cá nhân của người khác ra dịch vụ AI bên ngoài.
- **Hiểu ngữ cảnh:** câu hỏi chính sách gửi kèm vài lượt hội thoại gần nhất của đoạn chat, nên câu nối tiếp như "còn tháng 10 thì sao?" được hiểu đúng.
- **Câu xã giao:** chào, cảm ơn, tạm biệt, "bạn là ai", "bạn làm được gì" được trả lời bằng mẫu, không gọi dịch vụ AI.
- **Tìm tài liệu theo nghĩa:** mỗi mục tài liệu có embedding (`gemini-embedding-001`), lưu trong `Back-End/storage/policy_index.json`. Chỉ mục được xây bằng `php Back-End/database/build_policy_index.php`, cần chạy lại khi tài liệu thay đổi. Nếu không có chỉ mục hoặc embedding lỗi, hệ thống dùng tìm theo từ khoá. Mục có độ tương đồng dưới 0,62 không được đưa vào.
- **Tốc độ:** câu hỏi cá nhân nhận diện bằng từ khoá không gọi AI. Câu hỏi chính sách dùng tối đa hai lượt gọi AI (tìm tài liệu theo nghĩa, và một lượt vừa phân loại vừa trả lời). Lỗi tạm thời (429, 503) được thử lại tối đa ba lần. Câu hỏi của người dùng hiện ngay trong đoạn chat trước khi có trạng thái suy nghĩ.
- **Hiểu ý định câu hỏi cá nhân:** Gemini chỉ phân loại câu hỏi và tháng được nêu (nhận câu hỏi, không nhận dữ liệu của ai). Tháng nêu rõ trong câu hỏi luôn được ưu tiên. Nếu Gemini lỗi, dùng bộ phân loại theo từ khoá.
- **Soạn đơn nghỉ phép trong chat:** câu như "xin nghỉ phép thứ hai tuần sau" tạo một thẻ nháp, không tự gửi đơn. Gemini chỉ nhận câu nói của người dùng và ngày hôm nay, rồi tách loại nghỉ (phép năm, ốm đau, không lương) và ngày bắt đầu, kết thúc. Máy chủ kiểm tra theo `LeavePolicy` (ngày quá khứ, trùng ngày, quá 30 ngày làm việc, vượt quỹ phép năm) và trả thẻ có số ngày và số phép còn lại. Người dùng nhập lý do rồi bấm Gửi đơn; đơn đi qua API đơn nghỉ hiện có (`employee/leave`). Nghỉ việc riêng hưởng lương cần chọn sự kiện nên được hướng dẫn vào mục Nghỉ phép.
- **Phản hồi 👍/👎:** mỗi câu trả lời của trợ lý có hai nút. `POST ?action=chat/feedback` với `message_id` và `rating` là `up`, `down` hoặc `null` (bỏ phản hồi). Chỉ ghi được vào tin nhắn của chính người dùng (404 nếu không phải). Lưu trong cột `sources` (JSON) của tin nhắn, không cần thêm bảng.
- **Thông tin lưu cùng mỗi câu trả lời:** đường xử lý `route` (`smalltalk`, `action`, `template`, `ai`, `policy`) và ý định `intent`. Dùng để HR xem phản hồi theo nhóm.
- **Báo cáo phản hồi cho HR:** `GET ?action=chat/feedback-report` chỉ HR xem (người khác HTTP 403). Trả về số 👍/👎 theo đường xử lý, các câu 👎 của đường AI và chính sách, và tình trạng chỉ mục tài liệu. Không có tên người hỏi, và câu hỏi về dữ liệu cá nhân không được đưa vào danh sách.
- **Câu hỏi cá nhân bổ sung** (mẫu nội bộ, không gọi AI): số buổi đi muộn trong tháng; chấm công hôm nay đã vào, ra chưa; báo cáo công việc tuần này đã nộp chưa (chỉ bắt buộc khi tuần có ngày làm từ xa đã duyệt); khoản bảo hiểm bị trừ trong kỳ đã chi gần nhất.
- **Số liệu HR theo hôm nay:** "hôm nay có bao nhiêu người đi muộn / vắng" chỉ HR xem, chỉ đếm số người, không có tên.
- **Kiểm tra chỉ mục trước khi triển khai:** `php Back-End/database/build_policy_index.php --check` không gọi API. Thoát với mã 1 nếu chỉ mục cũ so với SRS, README hoặc quy tắc công khai. Khi đó chạy lại script không có `--check` để xây lại.
- Các câu hỏi khác về chính sách được trả lời theo mục sau (Gemini).

### FR-21.1 Trợ lý chính sách (Gemini)

- Câu hỏi chính sách được gửi tới `POST ?action=chat/ask` với `question` 5–500 ký tự.
- Trợ lý chỉ dùng nội dung `SRS.md` và `README.md`. Các mục được chọn bằng cách đếm từ trùng với câu hỏi (tiêu đề tính gấp đôi), tối đa 4 mục và 6000 ký tự.
- Nếu không có mục nào liên quan thì trả lời "chưa tìm thấy" và không gọi mô hình.
- Không đưa dữ liệu cá nhân vào câu hỏi hay ngữ cảnh. Câu trả lời không hiện trích dẫn nguồn cho người dùng; không phải tư vấn pháp lý chính thức.
- Gọi mô hình Gemini bằng khoá `GEMINI_API_KEY` trong `configs/env.php`. Lỗi gọi mô hình trả HTTP 503 với thông báo chung.
- Chưa có giới hạn số lần hỏi theo người dùng.

## FR-20: Chấm công từ xa và công tác bằng OTP

### FR-20.1 Điều kiện

- Chỉ áp dụng cho ngày đã có phiếu làm từ xa hoặc công tác được HR duyệt (trạng thái `REMOTE` hoặc `BUSINESS_TRIP`). Ngày khác bị từ chối với HTTP 409 `NOT_OFF_DAY`.
- Không cần mạng văn phòng và không cần khuôn mặt. Thay vào đó, nhân viên nhập mã OTP 6 chữ số gửi tới email của tài khoản.

### FR-20.2 Gửi và xác nhận mã

- Mã OTP chỉ dùng để **chấm vào**, được tạo ngẫu nhiên và chỉ lưu dạng hash (`password_hash`). Mã gắn với một ngày làm việc cụ thể và có thể gửi trước vài ngày; mã còn hiệu lực đến 09:30 của đúng ngày làm việc đó. Gửi mã cho ngày đã qua bị từ chối (HTTP 409 `PAST_DATE`). Yêu cầu OTP để chấm ra bị từ chối (HTTP 422).
- Nhập sai tối đa 5 lần. Sai quá số lần thì khoá (HTTP 429 `OTP_LOCKED`), phải yêu cầu mã mới.
- Mỗi mã chỉ dùng được một lần. Hết hạn trả HTTP 410 `OTP_EXPIRED`.
- Gửi lại sau ít nhất 60 giây (HTTP 429 `RESEND_TOO_SOON`).
- Email hiển thị đã che (`a***@domain`). Mã chỉ được lưu sau khi gửi thành công.
- Kênh gửi cấu hình bằng `OTP_DRIVER` trong `configs/env.php`:
  - `smtp`: gửi qua PHPMailer tới `SMTP_HOST:SMTP_PORT` (có `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE` nếu máy chủ SMTP yêu cầu). Người gửi là `MAIL_FROM`. Lỗi kết nối ghi vào log, nhân viên chỉ nhận thông báo chung (HTTP 503).
  - `mail`: gửi qua `mail()` của máy chủ, cần cấu hình gửi mail trên máy chủ. Mặc định khi không khai báo.
  - `demo`: không gửi, trả mã về giao diện để trình diễn. **Không dùng trên môi trường thật**, vì mã sẽ lộ cho bất kỳ ai gọi API.
- Trình diễn: dùng Mailpit (`localhost:1025`, giao diện web `http://localhost:8025`). Email không ra ngoài, xem được trên giao diện Mailpit.

### FR-20.3 Ghi chấm công

- Chấm vào: ghi giờ vào, trạng thái giữ nguyên `REMOTE` hoặc `BUSINESS_TRIP`. Áp dụng hạn 09:30 như FR-19.3. Quá hạn thì ngày bị ghi `ABSENT`, không tính công, và không gửi mã.
- Chấm ra: **không cần OTP**, chỉ cần đã chấm vào trong ngày. Ghi giờ ra. Làm từ xa: giờ làm tính theo giờ vào/ra thật, trừ 1 giờ nghỉ trưa, tối đa 8 giờ. Công tác: giữ 8 giờ mặc định.
- Mỗi lần chấm ghi một dòng `attendance_punches`: `method = OTP` khi chấm vào bằng mã, `method = REMOTE` khi chấm ra; kèm IP của máy gọi.
- OTP **không** là điều kiện để ngày từ xa/công tác được tính công. Ngày được tính theo phiếu đã duyệt, OTP chỉ ghi lại thời điểm và nhật ký. Nếu muốn bắt buộc OTP mới được tính công thì cần đổi quy tắc này.

### FR-20.4 Giới hạn

- OTP chứng minh nhân viên kiểm soát được email đã đăng ký, không chứng minh vị trí làm việc.
- Chưa có giới hạn số lần gửi OTP trong ngày ngoài thời gian chờ 60 giây.

---

## FR-22: Tuyển dụng và hồ sơ ứng viên

Module ứng tuyển được xây lại từ migration 032. Migration 010 đã gỡ module tuyển dụng cũ (trang ứng tuyển công khai và bảng `job_applications`); module mới không mở trang công khai cho ứng viên.

### FR-22.1 Vị trí tuyển dụng

- Vị trí đang tuyển lưu trong `job_postings`, gồm yêu cầu bắt buộc (`must_have`) và yêu cầu nên có (`nice_to_have`), dạng danh sách.
- Hệ thống đọc danh sách vị trí đang tuyển qua `job-postings`.
- Dữ liệu JD mẫu trong migration 033 chỉ để thử nghiệm và phải thay bằng JD thật.

### FR-22.2 Vòng đời ứng viên

Trạng thái đi theo thứ tự: `INTERVIEWING` → `PASSED` → `OFFER_SENT` → `CONTRACT_DRAFTED` → `SIGNED` → `HIRED`. `REJECTED` (Không tiếp nhận) đứng riêng.

- HR chuyển tay: `INTERVIEWING` → `PASSED` → `OFFER_SENT`; từ `INTERVIEWING`, `PASSED`, `OFFER_SENT` có thể chuyển sang `REJECTED`. Không chuyển ngược trạng thái.
- Hệ thống tự chuyển: `CONTRACT_DRAFTED` khi tạo hợp đồng nháp, `SIGNED` khi tải bản scan, `HIRED` khi duyệt tạo tài khoản (FR-23.4).
- Chỉ tạo được hợp đồng nháp khi ứng viên ở `PASSED` hoặc `OFFER_SENT`.
- Chỉ sửa thông tin ứng viên khi chưa có hợp đồng nháp.
- Khi chuyển sang `REJECTED`, hệ thống ghi `closed_at` để tính hạn lưu trữ (FR-22.6).

### FR-22.3 Nhận CV và chấm bằng AI

- CV hỗ trợ PDF có lớp chữ và DOCX. Ảnh scan không có lớp chữ không đọc được. PDF đọc bằng `pdftotext`.
- Trước khi gửi cho AI, hệ thống che thông tin nhạy cảm (`PiiRedactor`). AI chỉ chấm kỹ năng, học vấn và kinh nghiệm. Thông tin liên hệ được trích riêng để HR liên lạc.
- AI chỉ gợi ý. Kết quả `MATCH`, `PARTIAL` hoặc `NO_MATCH` do máy chủ tính lại:
  - `MATCH`: đạt đủ mọi yêu cầu bắt buộc và điểm từ 70 trở lên.
  - Thiếu bất kỳ yêu cầu bắt buộc nào thì không thể là `MATCH`, dù điểm AI cao.
  - `NO_MATCH`: không đáp ứng yêu cầu bắt buộc nào.
- Nếu AI lỗi, ứng viên vẫn được tạo để HR chấm tay.
- Hệ thống chỉ lưu bản CV đã che dạng DOCX (`CvRedactedDocx`). File gốc chỉ tồn tại tạm trong quá trình xử lý.
- HR đọc kết quả và tự quyết định mời phỏng vấn.

### FR-22.4 Thư mời và thư thông báo

- HR gửi thư mời phỏng vấn (thời gian, địa điểm) tới email ứng viên qua `candidates/invite`. Mỗi lần gửi là một lần HR bấm xác nhận. Hệ thống lưu `invited_at` và `invite_note`.
- Thư thông báo cho ứng viên gửi từ hộp thư tuyển dụng (`CandidateMailer`), chỉ khi HR bấm gửi.

### FR-22.5 Nhận hồ sơ qua email

- `database/email_intake.php` đọc hộp thư Gmail dùng chung qua IMAP, chỉ xử lý email chưa xem, chạy định kỳ (ví dụ mỗi 15 phút).
- Chống xử lý trùng theo `Message-ID`. Lấy CV đính kèm đầu tiên (PDF hoặc DOCX). Không có CV thì ghi `NO_CV`.
- Khớp tiêu đề email với vị trí đang tuyển:
  - Khớp: AI chấm trên bản đã che và tạo ứng viên nguồn `EMAIL`.
  - Không khớp: ghi `UNMATCHED` và giữ CV đã che tối đa 30 ngày để HR gán vị trí (`inbound-emails/assign`).
- Email gốc và nội dung thư không được lưu. Nhật ký chỉ ghi người gửi, tiêu đề và kết quả.

### FR-22.6 Lưu trữ dữ liệu ứng tuyển

- Nhật ký email và CV đang chờ gán vị trí bị xoá sau 30 ngày.
- Ứng viên `REJECTED`: sau 6 tháng kể từ `closed_at`, xoá CV, họ tên, liên hệ và điểm AI. Dòng ứng viên được giữ, không còn thông tin cá nhân, để thống kê tuyển dụng.
- Ứng viên đang trong quy trình hoặc đã nhận việc không bị xoá bởi chính sách này.
- Chạy `database/retention_purge.php` (có `--dry` để chỉ đếm).

---

## FR-23: Hồ sơ hợp đồng tải lên và tạo từ ứng viên

### FR-23.1 Tải hợp đồng

- Hợp đồng mềm phải là file `.docx` tối đa 5 MB, lập từ mẫu tải về tại `contracts/template`.
- Bản scan đã ký (PDF, JPG hoặc PNG) tối đa 10 MB.
- Hệ thống đọc file `.docx` (`ContractReader`) và kiểm tra pháp lý (`ContractValidator`) trước khi lưu. Vi phạm trả HTTP 422 kèm danh sách nội dung cần sửa.
- File trùng nội dung (so khớp SHA-256) trả HTTP 409.

### FR-23.2 Đọc CCCD bằng OCR cục bộ

- `contracts/documents/cccd-check` đọc ảnh CCCD bằng Tesseract chạy trên máy chủ. Ảnh không gửi ra dịch vụ bên ngoài.
- Nhận mặt trước (`cccd`) và/hoặc mặt sau (`cccd_back`), cần ít nhất một mặt. Mặt trước cho số CCCD, họ tên, ngày sinh, giới tính, địa chỉ. Mặt sau cho ngày cấp, nơi cấp và dải MRZ; MRZ có chữ số kiểm dùng để xác nhận số CCCD, ngày sinh, giới tính và chữ cái của họ tên.
- Họ tên được khôi phục dấu theo từ điển âm tiết họ tên tiếng Việt. Địa chỉ được lọc chữ rác OCR; nếu phải bỏ chữ thì trường được đánh dấu để HR xem lại.
- Kết quả chỉ là gợi ý. Trường có độ tin cậy dưới 70 được đánh dấu để HR xem lại. HR đối chiếu với giấy tờ gốc trước khi lưu; hệ thống không tự ghi vào hồ sơ.

### FR-23.3 Hồ sơ tạo từ ứng viên

- Từ ứng viên ở `PASSED` hoặc `OFFER_SENT`, HR tạo nháp hợp đồng (`contracts/documents/draft`) từ thông tin ứng viên, kết quả OCR CCCD và phần nhân sự bổ sung. Hồ sơ có `source = GENERATED`.
- Nháp sửa được (`contracts/documents/draft-update`) cho đến khi có bản scan.
- HR in, ký, tải bản scan lên (`contracts/documents/scan`), rồi duyệt.
- Hồ sơ `GENERATED` được xử lý như hồ sơ tải lên ở FR-23.4.

### FR-23.4 Duyệt và cấp tài khoản

- Tài khoản nhân viên chỉ được tạo khi HR duyệt một hồ sơ hợp lệ, đủ thông tin và có bản scan đối chiếu (`contracts/documents/approve`).
- Tài khoản mới nhận mật khẩu ban đầu `123456` và bị buộc đổi ở lần đăng nhập đầu (FR-18.1). Ứng viên chuyển sang `HIRED`.
- Từ chối hồ sơ (`contracts/documents/reject`) cần ghi chú.

---

## 4. API yêu cầu

### 4.1 Chuẩn API

- API trả JSON.
- Giao thức:
  - Query parameter: `/?action=<action>`.
  - RESTful cho một số tài nguyên: `/contracts`, `/contracts/{id}`, `/employees/{id}`.
- Đăng nhập giữ phiên qua cookie `PHPSESSID`.
- Khi gọi API qua Vite, request `/api` được proxy tới backend.
- Khi chạy khác origin, backend kiểm tra `FRONTEND_ORIGIN` và danh sách origin cho phép.

### 4.2 HTTP status

| HTTP | Ý nghĩa |
|---|---|
| 200 | Thành công. |
| 201 | Tạo tài nguyên thành công. |
| 400 | Thiếu dữ liệu bắt buộc hoặc dữ liệu sai kiểu. |
| 401 | Chưa đăng nhập hoặc sai thông tin đăng nhập. |
| 403 | Không có quyền. |
| 404 | Không tìm thấy tài nguyên. |
| 405 | Sai HTTP method. |
| 409 | Xung đột trạng thái nghiệp vụ. |
| 413 | Dữ liệu tải lên quá kích thước. |
| 422 | Dữ liệu hợp lệ cú pháp nhưng vi phạm nghiệp vụ. |
| 500 | Lỗi cơ sở dữ liệu hoặc lỗi máy chủ. |

### 4.3 Danh sách action

| Nhóm | Action | Method | Quyền |
|---|---|---|---|
| Hệ thống | `/` | GET | Không |
| Xác thực | `login` | POST | Không |
| Xác thực | `me` | GET | Đăng nhập |
| Xác thực | `logout` | GET | Đăng nhập |
| Xác thực | `auth/change-password` | POST | Đăng nhập (bắt buộc khi có mật khẩu tạm) |
| Nhân viên | `employee/dashboard` | GET | Đăng nhập (dữ liệu của chính mình) |
| Chấm công | `employee/attendance` | GET | Đăng nhập (dữ liệu của chính mình) |
| Nghỉ phép | `employee/leave` | GET/POST | Đăng nhập (dữ liệu của chính mình) |
| Nghỉ phép | `employee/leave/cancel` | POST | Đăng nhập (đơn của chính mình) |
| Nghỉ phép | `leave/requests` | GET | HR |
| Nghỉ phép | `leave/review` | POST | HR |
| Hồ sơ | `profile/avatar` | POST | Đăng nhập |
| Hợp đồng | `contracts` | GET | HR |
| Hợp đồng | `contracts/show` | GET | HR |
| Hợp đồng | `contracts/update` | PUT | HR |
| Hợp đồng | `contracts/adjustments` | GET/POST | HR |
| Hợp đồng | `contracts/expiring` | GET | HR |
| Hợp đồng | `contracts/terminate` | POST | HR |
| Hợp đồng | `contracts/addenda` | GET/POST | HR |
| Nhân viên | `employees` | GET | HR |
| Nhân viên | `employees/show` | GET | HR |
| Nhân viên | `employees/create` | POST | HR |
| Nhân viên | `employees/update` | PUT | HR |
| Nhân viên | `employees/delete` | DELETE | HR |
| Lương | `payroll/periods` | GET/POST | ACCOUNTANT |
| Lương | `payroll/roster` | GET | ACCOUNTANT |
| Lương | `payroll/items` | GET | ACCOUNTANT |
| Lương | `payroll/attendance` | GET/PUT/POST | ACCOUNTANT |
| Lương | `payroll/import` | POST | ACCOUNTANT |
| Lương | `payroll/calculate` | POST | ACCOUNTANT |
| Lương | `payroll/run` | POST | ACCOUNTANT |
| Lương | `payroll/changes` | GET | ACCOUNTANT |
| Lương | `payroll/lock` | POST | ACCOUNTANT |
| Lương | `payroll/bank-account` | PUT/POST | ACCOUNTANT |
| Lương | `payroll/export-bank-transfers` | GET | ACCOUNTANT |
| Lương | `payroll/extras` | GET/POST | ACCOUNTANT |
| Lương | `payroll/extras/delete` | POST | ACCOUNTANT |
| Lương | `payroll/prior-adjustments` | POST | ACCOUNTANT |
| Lương | `payroll/overtime-check` | GET (đối chiếu) / POST (áp dụng, kỳ DRAFT) | ACCOUNTANT |
| Lương | `payroll/payslip` | GET | Đăng nhập (phiếu lương của chính mình) |
| Lương | `payroll/payslip/download` | GET | Đăng nhập (phiếu lương của chính mình) |
| Lương | `payroll/pay` | POST | ACCOUNTANT |
| Lương | `payroll/export` | GET | ACCOUNTANT |
| Lương | `employee/payroll-estimate` | GET | Đăng nhập (dữ liệu của chính mình) |
| Hợp đồng | `contracts/renew` | POST | HR |
| Hợp đồng | `contracts/template` | GET | HR |
| Hồ sơ hợp đồng | `contracts/documents`, `contracts/documents/show`, `contracts/documents/file` | GET | HR |
| Hồ sơ hợp đồng | `contracts/documents/upload`, `scan`, `cccd-check`, `draft`, `draft-update` | POST | HR |
| Hồ sơ hợp đồng | `contracts/documents/approve`, `contracts/documents/reject` | POST | HR |
| Nhân viên | `employees/history` | GET | HR |
| Ứng tuyển | `candidates` | GET | HR |
| Ứng tuyển | `candidates/create`, `candidates/update`, `candidates/status`, `candidates/invite`, `candidates/cv` | POST | HR |
| Ứng tuyển | `job-postings` | GET | HR |
| Ứng tuyển | `inbound-emails` | GET | HR |
| Ứng tuyển | `inbound-emails/assign` | POST | HR |
| Làm thêm | `employee/overtime-requests`, `employee/overtime-requests/cancel` | GET/POST | Đăng nhập (phiếu của chính mình) |
| Làm thêm | `overtime/requests`, `overtime/review`, `overtime/totals`, `overtime/late` | GET/POST | HR |
| Làm từ xa/công tác | `employee/work-location`, `employee/work-location/cancel` | GET/POST | Đăng nhập (phiếu của chính mình) |
| Làm từ xa/công tác | `work-location/requests`, `work-location/review` | GET/POST | HR |
| Báo cáo tuần | `employee/work-reports` | GET/POST | Đăng nhập |
| Báo cáo tuần | `work-reports/missing` | GET | HR |
| Chấm công | `attendance/face/status`, `attendance/face/enroll`, `attendance/punch` | GET/POST | Đăng nhập |
| Chấm công | `attendance/face/reset` | POST | HR |
| Chấm công | `attendance/otp/request`, `attendance/otp/verify`, `attendance/remote/checkout` | POST | Đăng nhập |
| Văn phòng | `office/networks` | GET | Xem FR-19.1 |
| Thông báo | `employee/notifications` | GET/POST | Đăng nhập |
| Hướng dẫn | `tutorial/complete`, `tutorial/reset` | POST | Đăng nhập |
| Trợ lý | `chat/new`, `chat/conversations`, `chat/messages`, `chat/ask`, `chat/delete`, `chat/feedback` | GET/POST | Đăng nhập (đoạn chat của chính mình) |
| Trợ lý | `chat/feedback-report` | GET | HR |
| Danh mục | `meta` | GET | Không |

---

## 5. Mô hình dữ liệu

## 5.1 Bảng `users`

Lưu tài khoản và hồ sơ nhân viên:

- `id`.
- `employee_code`.
- `full_name`.
- `email`.
- `password`.
- `role` (luôn là `EMPLOYEE`, vì mọi tài khoản đều là nhân viên).
- `department`.
- `position`.
- `status`.
- `joined_at`.
- `avatar`.
- `bank_name`.
- `bank_account_name`.
- `bank_account_number`.
- `created_at`.

Quyền nghiệp vụ bổ sung được lưu riêng trong `user_roles` (`HR` hoặc `ACCOUNTANT`); không lưu các quyền này vào hồ sơ nhân viên hay phiên đăng nhập.

## 5.2 Bảng `contracts`

Lưu hợp đồng/hạng mục lương:

- `id`.
- `user_id`.
- `base_salary`.
- `insurance_salary`.
- `dependents_count`.
- `allowance`.
- `created_at`.

## 5.3 Bảng `contract_salary_adjustments`

Lưu lịch sử điều chỉnh lương:

- `contract_id`.
- `effective_month`.
- Các mức lương cũ và mới.
- Số người phụ thuộc cũ và mới.
- `reason`.
- `changed_by`.
- `created_at`.

Mỗi hợp đồng chỉ có một điều chỉnh cho cùng một tháng hiệu lực.

## 5.4 Bảng `payroll_change_logs`

Lưu lịch sử thay đổi bảng lương theo từng nhân viên và kỳ:

- Loại thao tác, lý do, người thực hiện và thời điểm.
- Giá trị trước/sau của ngày công, OT, Gross, bảo hiểm, giảm trừ, thuế và Net.
- Dữ liệu lịch sử không bị xóa khi kỳ lương hoặc nhân viên bị xóa.

Các bản ghi lương cũ không được backfill vì hệ thống không có lý do và trạng thái trước đó để khôi phục.

## 5.5 Bảng `payroll_periods`

- `id`.
- `month_year`.
- `standard_days`.
- `status`: `DRAFT`, `LOCKED`, `PAID`.
- `created_at`.

## 5.6 Bảng `payroll_items`

- `period_id`.
- `user_id`.
- `actual_days`.
- `ot_hours`.
- `gross_salary`.
- `social_insurance`.
- `tax_deduction`.
- `personal_tax`.
- `net_salary`.

Mỗi nhân viên có một dòng lương trong một kỳ.

## 5.6 Bảng `attendance_records`

- `user_id`.
- `work_date`.
- `shift`.
- `shift_start`.
- `shift_end`.
- `check_in`.
- `check_out`.
- `status`.
- `work_hours`.
- `ot_hours`.
- `note`.
- `created_at`.

Mỗi nhân viên chỉ có một bản ghi một ngày.

## 5.7 Bảng `leave_requests`

- `user_id`.
- `type`: `ANNUAL`, `SICK`, `UNPAID`, `OTHER`.
- `start_date`.
- `end_date`.
- `days`.
- `reason`.
- `status`: `PENDING`, `APPROVED`, `REJECTED`, `CANCELLED`.
- `reviewer_id`.
- `review_note`.
- `reviewed_at`.
- `created_at`.

## 5.9 Bảng `payroll_extras` (migration 018)

- `period_id`, `user_id`.
- `kind`: `BONUS`, `ADVANCE`, `DEDUCTION`.
- `amount`, `reason`, `created_by`, `created_at`.

## 5.10 Bảng `contract_addenda` và cột vòng đời hợp đồng (migration 019)

- `contracts.status`: `ACTIVE` hoặc `TERMINATED`; kèm `termination_date`, `termination_reason`, `terminated_by`.
- `contract_addenda`: `contract_id`, `field`, `old_value`, `new_value`, `effective_date`, `reason`, `created_by`, `created_at`.
- `users.must_change_password` (migration 018) bật khi tài khoản được tạo từ hợp đồng.

## 5.11 Bảng ứng tuyển (migration 032–036)

- `job_postings`: vị trí tuyển, phòng ban, yêu cầu bắt buộc và nên có (dạng JSON).
- `candidates`: họ tên, liên hệ, vị trí, `status`, `source` (`MANUAL` hoặc `EMAIL`), `email_message_id`, CV đã che (`cv_filename`, `cv_path`), kết quả AI (`screening_score`, `screening_verdict`, `screening_result`, `screened_at`), `closed_at`, `cv_purged_at`, `invited_at`, `invite_note`.
- `inbound_emails`: nhật ký email đã xử lý (`message_id`, người gửi, tiêu đề, kết quả, `processed_at`) và CV đang chờ gán vị trí. Không lưu nội dung thư.

## 5.12 Bảng hồ sơ hợp đồng (migration 031)

- `contract_documents`: số hợp đồng, `source` (`HR` hoặc `GENERATED`), file `.docx` và mã băm SHA-256, bản scan, dữ liệu trích xuất, kết quả kiểm tra pháp lý, người tải lên và trạng thái duyệt.

## 5.13 Bảng chấm công, làm thêm, trợ lý (migration 020–028)

- `attendance_ot_corrections`: lịch sử sửa OT được áp dụng (FR-07.10).
- `overtime_requests`: phiếu làm thêm, kể cả phiếu ngoại lệ quá hạn.
- `work_location_requests`: phiếu làm từ xa và công tác.
- `weekly_work_reports`: báo cáo công việc hằng tuần.
- `office_networks`, `face_templates`, `attendance_punches`: mạng văn phòng, đặc trưng khuôn mặt và nhật ký chấm công.
- `attendance_otps`: mã OTP đã băm, chỉ dùng để chấm vào.
- `chat_conversations`, `chat_messages`: lịch sử Poly AI theo người dùng.

## 5.8 Quan hệ chính

```text
users 1 ─── n contracts
users 1 ─── n payroll_items
users 1 ─── n attendance_records
users 1 ─── n leave_requests
users 1 ─── n leave_requests (reviewer)

payroll_periods 1 ─── n payroll_items
contracts 1 ─── n contract_salary_adjustments
```

---

## 6. Luồng nghiệp vụ

### UC-01: Quản lý hợp đồng và điều chỉnh lương

1. HR mở trang hợp đồng.
2. Hệ thống tải danh sách hợp đồng.
3. HR chọn nhân viên/hợp đồng.
4. HR nhập mức lương, phụ cấp, người phụ thuộc và lý do.
5. Hệ thống xác thực dữ liệu.
6. Hệ thống tạo điều chỉnh hiệu lực tháng kế tiếp.
7. Hệ thống lưu mức cũ và mới.
8. Hệ thống hiển thị lịch sử điều chỉnh.

Luồng thay thế:

- Không có thay đổi lương: từ chối tạo điều chỉnh.
- Tháng hiệu lực đã có điều chỉnh: từ chối trùng bản ghi.

### UC-02: Nhập công/OT

1. ACCOUNTANT chọn kỳ lương.
2. Hệ thống tải danh sách nhân viên.
3. Hệ thống hiển thị ngày công từ chấm công theo ngày; ACCOUNTANT xem giờ OT đã duyệt từ phiếu làm thêm trên lưới; không nhập OT thủ công.
4. Hệ thống xác thực dữ liệu.
5. Hệ thống lưu dữ liệu.
6. Hệ thống tính lại dòng lương trong cùng transaction.

Luồng thay thế:

- Kỳ `LOCKED`/`PAID`: từ chối sửa.
- File `.xlsx` sai định dạng: trả lỗi.
- Mã nhân viên không tồn tại hoặc không có hợp đồng: rollback.

### UC-03: Tính bảng lương

1. ACCOUNTANT mở kỳ `DRAFT`.
2. Hệ thống kiểm tra mọi nhân viên có công/OT và hợp đồng.
3. Engine tính Gross, bảo hiểm, thuế và Net.
4. Hệ thống lưu kết quả toàn kỳ trong transaction.
5. Giao diện hiển thị tổng Gross/Net.

Luồng thay thế:

- Thiếu dữ liệu: không tính.
- Công/OT âm hoặc quá giới hạn: không tính.
- Lỗi CSDL: rollback toàn bộ.

### UC-04: Khóa và xuất chuyển khoản

1. Hệ thống kiểm tra kỳ đã đầy đủ dữ liệu.
2. Hệ thống xác nhận kết quả khớp công thức.
3. ACCOUNTANT khóa kỳ.
4. Hệ thống chuyển trạng thái từ `DRAFT` sang `LOCKED`.
5. ACCOUNTANT xuất file chuyển khoản.
6. Hệ thống kiểm tra tài khoản ngân hàng của mọi nhân viên.
7. Hệ thống tạo file `.xlsx`.

Luồng thay thế:

- Dữ liệu công/OT thay đổi: yêu cầu tính lại trước khóa.
- Thiếu tài khoản: không tạo file.

### UC-05: Xem phiếu lương

1. EMPLOYEE đăng nhập.
2. EMPLOYEE mở trang Phiếu lương.
3. Hệ thống chỉ trả kỳ `LOCKED`/`PAID`.
4. EMPLOYEE xem hoặc tải phiếu lương.

### UC-06: Gửi đơn nghỉ phép

1. EMPLOYEE mở trang Nghỉ phép.
2. Hệ thống hiển thị quỹ phép và danh sách đơn.
3. EMPLOYEE chọn loại nghỉ và khoảng thời gian.
4. Hệ thống tính số ngày làm việc.
5. Hệ thống kiểm tra quy tắc và quỹ phép.
6. Hệ thống tạo đơn `PENDING`.

Luồng thay thế:

- Quá 30 ngày làm việc: từ chối.
- Trùng đơn `PENDING`/`APPROVED`: từ chối.
- Vượt quỹ phép: từ chối.
- Khai báo nghỉ ốm quá 30 ngày trước: từ chối.

### UC-07: Duyệt hoặc từ chối nghỉ phép

1. HR mở danh sách nghỉ phép.
2. HR chọn đơn `PENDING`.
3. Nếu duyệt:
   - Hệ thống đổi trạng thái thành `APPROVED`.
   - Hệ thống ghi `LEAVE` vào `attendance_records`.
4. Nếu từ chối:
   - HR nhập lý do.
   - Hệ thống đổi trạng thái thành `REJECTED`.

Luồng thay thế:

- Đơn đã xử lý: từ chối duyệt lần hai.
- Thiếu lý do từ chối: từ chối.

### UC-08: Cập nhật ảnh đại diện

1. Người dùng đã đăng nhập mở hồ sơ của chính mình.
2. Người dùng chọn ảnh.
3. Front-End resize và nén ảnh.
4. Front-End gửi Base64.
5. Backend xác thực MIME và kích thước.
6. Backend lưu ảnh vào `users.avatar`.

---

## 7. Yêu cầu phi chức năng

### NFR-01: Hiệu năng

- API đọc danh sách thông thường phải phản hồi trong mục tiêu 2 giây trong môi trường phát triển.
- Tính lương toàn kỳ phải dùng transaction và không ghi dữ liệu dở dang.
- Import Excel giới hạn 10.000 dòng và 10 MB.
- Front-End chia trang thành lazy-loaded chunks để admin và cổng nhân viên không tải mã của nhau.

### NFR-02: Bảo mật

- Mật khẩu lưu bằng Bcrypt.
- Truy vấn CSDL dùng PDO prepared statements.
- Cookie phiên bật `HttpOnly`.
- Hỗ trợ `Secure` và `SameSite=Lax` khi chạy HTTPS.
- Session có `PHPSESSID` và regenerate session sau đăng nhập.
- Không log mật khẩu hoặc dữ liệu ngân hàng.
- API có kiểm tra quyền theo role.
- EMPLOYEE không được truy cập dữ liệu nhân viên khác.
- Không commit `env.php`, `.env`, khoá, chứng chỉ hoặc credentials.

### NFR-03: Tính toàn vẹn dữ liệu

- Sử dụng transaction cho nhập công/OT, chạy bảng lương, khóa sổ và duyệt nghỉ phép.
- Dùng khóa ngoại InnoDB.
- Dùng unique key cho:
  - Một bản ghi công/ngày/người.
  - Một điều chỉnh hợp đồng/tháng.
  - Một dòng lương/kỳ/người theo cấu trúc dữ liệu hiện hành.

### NFR-04: Khả dụng

- Mọi thao tác quan trọng phải hiển thị thông báo thành công hoặc thất bại.
- Khi API lỗi CSDL, backend trả thông báo chung và ghi lỗi vào server log.
- Hệ thống không hiển thị chi tiết kỹ thuật CSDL cho người dùng.

### NFR-05: Tương thích

- Front-End yêu cầu Node.js 22.12 trở lên.
- Back-End yêu cầu PHP 8.1 trở lên.
- Cơ sở dữ liệu yêu cầu MySQL.
- Chạy được trên Windows Laragon/XAMPP và macOS MAMP.
- Trình duyệt hiện đại hỗ trợ React/Vite.

### NFR-06: Khả năng bảo trì

- Back-End tách controller, model, service và router.
- Quy tắc thuần nên đặt trong service để kiểm thử độc lập.
- Front-End tách trang theo route và lazy loading.
- Migration dùng số thứ tự và dữ liệu seed có thể chạy lại.
- Không dùng lock file trong repository để tránh xung đột native package.

### NFR-07: Khả năng kiểm thử

- Hệ thống có kiểm thử Front-End bằng Vitest.
- Hệ thống có kiểm thử thuần PHP không cần CSDL/PHPUnit.
- Kiểm thử nghiệp vụ chụp quy tắc lương, thuế, nghỉ phép và điều chỉnh lương.
- Kiểm thử giao diện chụp đăng nhập, phân quyền, chấm công, nghỉ phép, theme và cổng nhân viên.

### NFR-08: Responsive

- Giao diện hỗ trợ desktop và mobile.
- Bảng thu gọn cột phụ ở màn hình nhỏ.
- Hồ sơ nhân viên không bị lỗi bố cục ở khung hẹp.

### NFR-09: Trải nghiệm người dùng

- Giao diện có chế độ sáng/tối.
- Số liệu tĩnh không có hiệu ứng nhảy số.
- Thanh điều hướng dashboard hỗ trợ chuyển động trượt.
- Giao diện đăng nhập giữ bố cục tối giản.

---

## 8. Yêu cầu dữ liệu và triển khai

### 8.1 Cấu hình Back-End

Tạo `Back-End/configs/env.php` từ `env.example.php`:

- `DB_HOST`.
- `DB_PORT`.
- `DB_NAME`.
- `DB_USERNAME`.
- `DB_PASSWORD`.
- `FRONTEND_ORIGIN`.
- `PATH_*`.
- `OTP_DRIVER`, `SMTP_*`, `MAIL_FROM`, `MAIL_FROM_NAME`: gửi mã OTP chấm công (FR-20.2).
- `IMAP_HOST`, `IMAP_PORT`, `IMAP_USER`, `IMAP_PASS`: hộp thư ứng tuyển. `IMAP_PASS` là mật khẩu ứng dụng của Gmail, không phải mật khẩu đăng nhập (FR-22.5).
- `GEMINI_API_KEY`: AI chấm CV (FR-22.3) và trợ lý chính sách (FR-21). Thiếu khoá thì AI lỗi; ứng viên vẫn được tạo để HR chấm tay.
- Biến môi trường tuỳ chọn cho công cụ ngoài: `TESSERACT_BIN` (OCR CCCD, FR-23.2) và `PDFTOTEXT_BIN` (đọc CV PDF, FR-22.3).

Không commit `env.php`.

### 8.2 Cấu hình Front-End

- Cấu hình `BACKEND_URL` trong `.env` nếu không dùng proxy mặc định.
- Proxy mặc định chuyển API sang `http://localhost:8000`.

### 8.3 Khởi tạo database

Chạy một trong hai cách:

1. Import `QLNS-Database.sql`.
2. Chạy migration theo thứ tự cho database cũ.

Các migration hiện có:

- `001_employee_profile.sql`.
- `002_payroll_period_unique_month.sql`.
- `003_user_bank_accounts.sql`.
- `004_avatar_daily_attendance.sql`.
- `005_leave_requests.sql`.
- `006_contract_salary_adjustments.sql`.
- `007_recalculate_pit_2026.sql`.
- `008_payroll_change_audit.sql`.
- `009_recruitment_contracts_payroll_detail.sql` đến `017_profile_change_reason.sql`.
- `018_password_change_payroll_extras.sql`.
- `019_contract_lifecycle_addenda.sql`.
- `020_attendance_ot_corrections.sql`.
- `021_overtime_requests.sql`.
- `022_bhxh_years_contract_renewal.sql`.
- `023_overtime_deadline_late_requests.sql`.
- `024_work_location_requests.sql`, `025_weekly_work_reports.sql`.
- `026_face_attendance.sql`: bảng `office_networks`, `face_templates`, `attendance_punches`.
- `027_attendance_otp.sql`: bảng `attendance_otps`, cột `attendance_punches.method`.
- `028_chat_history.sql`: `chat_conversations`, `chat_messages`.
- `029_termination_minutes.sql`: biên bản chấm dứt hợp đồng có chữ ký của cả hai bên.
- `030_not_null_and_check_constraints.sql`: ràng buộc NOT NULL và CHECK.
- `031_contract_generated_source.sql`: hồ sơ hợp đồng có nguồn `GENERATED`.
- `032_candidates.sql` đến `036_candidate_invite.sql`: ứng viên, CV và chấm AI, nhận email và lưu trữ, thư mời phỏng vấn.
- `010_remove_recruitment.sql` đã gỡ module tuyển dụng cũ trước đó; migration 032 trở đi là module mới.

### 8.4 Khởi tạo tài khoản mẫu

Chạy:

```bash
php Back-End/database/seed_passwords.php
```

Tài khoản mẫu sử dụng mã nhân viên NV001–NV005 và mật khẩu `123456` sau khi chạy seed.

### 8.5 Chạy ứng dụng

```bash
cd Front-End
npm install
npm run backend
npm run dev
```

Mặc định Front-End tại `http://127.0.0.1:5173`; Back-End tại `http://localhost:8000`.

### 8.6 Tác vụ định kỳ

Các script chạy bằng bộ lập lịch của hệ điều hành (Task Scheduler trên Windows, cron trên macOS/Linux):

| Script | Tần suất | Việc làm |
|---|---|---|
| `database/attendance_reminder.php` | Ngày làm việc, 08:15 và 17:15 | Nhắc chấm vào và chấm ra (FR-07.2) |
| `database/overtime_deadline_reminder.php` | Hằng ngày | Nhắc hạn tạo phiếu làm thêm còn 1 ngày (FR-07.12) |
| `database/weekly_report_reminder.php` | Theo lịch tuần | Nhắc báo cáo công việc hằng tuần (FR-07.13) |
| `database/leave_auto_reject.php` | Hằng ngày, sáng sớm | Tự từ chối đơn nghỉ quá hạn (FR-15.20) |
| `database/email_intake.php` | Khoảng 15 phút | Đọc hộp thư ứng tuyển (FR-22.5) |
| `database/retention_purge.php` | Định kỳ | Xoá dữ liệu ứng tuyển hết hạn (FR-22.6) |
| `database/build_policy_index.php` | Khi tài liệu chính sách thay đổi | Xây lại chỉ mục Poly AI; `--check` kiểm tra mà không gọi API (FR-21) |

Công cụ tạo dữ liệu mẫu, chỉ dùng cho demo, không chạy trên dữ liệu thật: `database/backfill_sample_attendance.php`, `database/fill_today_checkouts.php`.

---

## 9. Kiểm thử và tiêu chí chấp nhận

### 9.1 Kiểm thử Back-End

Chạy:

```bash
cd Front-End
npm run test:backend
```

Tệp kiểm thử: `test-backend.php`.

Phạm vi:

- Quy tắc ngày làm.
- Quỹ phép và thâm niên.
- Nghỉ ốm.
- Việc kéo dài sang năm khác.
- Khoảng 30 ngày làm việc.
- Công thức lương.
- Các mốc thuế.
- Giảm trừ gia cảnh.
- OT miễn thuế.
- Quy tắc kỳ lương.
- Quy tắc điều chỉnh hợp đồng.
- Nghỉ không lương và ngưỡng 14 ngày không đóng BHXH.
- Đi muộn không bị trừ lương.
- Tự từ chối đơn nghỉ quá hạn.
- Làm từ xa và công tác (`WorkLocationPolicy`).
- Đọc CCCD bằng OCR (`CccdOcrService`).
- Chưa có kiểm thử tự động trong `test-backend.php` cho chuyển trạng thái ứng viên, chấm CV, nhận email, lưu trữ, OTP chấm công, hồ sơ hợp đồng và chat. Các phần này cần bổ sung kiểm thử trước khi triển khai thật.

Kết quả cổng bộ gần nhất: 313/313 kiểm thử Back-End đạt.

### 9.2 Kiểm thử Front-End

Chạy:

```bash
cd Front-End
npm test
```

Kiểm thử UI bao gồm:

- Chưa đăng nhập chuyển về login.
- Lỗi mật khẩu.
- Đăng nhập HR, ACCOUNTANT và nhân viên thường.
- HR không truy cập module Kế toán; ACCOUNTANT không truy cập module Nhân sự.
- Chấm công và lưu grid.
- Chặn ngày công vượt giới hạn.
- Chuyển theme sáng/tối.
- Định dạng tiền, kỳ lương và chữ viết tắt.
- Điều hướng cổng nhân viên.
- Giao diện nghỉ phép.

Kết quả gần nhất: 110/110 kiểm thử Front-End đạt trong 12 tệp kiểm thử.

### 9.3 Tiêu chí chấp nhận tổng thể

- HR, ACCOUNTANT và EMPLOYEE đăng nhập đúng quyền.
- Không truy cập được module sai quyền hoặc dữ liệu cá nhân của người khác.
- Nhân viên mới có thể tạo hợp đồng và dữ liệu lương.
- Kỳ lương chuyển đúng trạng thái `DRAFT -> LOCKED -> PAID`.
- Không sửa được dữ liệu công/OT sau khi khóa.
- Tính lương và Net khớp công thức.
- Excel import rollback khi có dòng lỗi.
- Đơn nghỉ phép tuân thủ quy tắc quỹ phép.
- Đơn duyệt ghi trạng thái chấm công `LEAVE`.
- Phiếu lương không lộ cho nhân viên ở kỳ chưa công bố.
- Tài khoản ngân hàng đủ mới xuất chuyển khoản.
- Build Front-End thành công.
- Back-End kiểm thử 313/313 đạt.
- Front-End kiểm thử 110/110 đạt và build thành công.

---

## 10. Ràng buộc và ngoài phạm vi

### 10.1 Ràng buộc hiện tại

- Backend không dùng framework PHP.
- Front-End không có offline mode.
- Dữ liệu giao diện phải lấy từ backend.
- Hệ thống chưa có API quản lý phòng ban độc lập; phòng ban lưu trực tiếp trong `users.department`.
- Mức miễn thuế cho từng khoản phụ cấp chưa được kế toán xác nhận (mặc định 0).
- Trợ cấp ốm đau chưa kiểm soát giới hạn 30 ngày/năm xuyên kỳ.
- Chưa xuất phiếu lương dạng PDF và chưa gửi phiếu qua email (phiếu hiện là HTML tải về).
- Chưa có giao diện cho thưởng/tạm ứng/khấu trừ, chấm dứt hợp đồng và phụ lục; các chức năng này hiện dùng qua API.
- Chưa hỗ trợ tính mức trần BHXH theo mức lương cơ sở.
- Chưa hỗ trợ quyết toán thuế năm.
- Chưa hỗ trợ cá nhân không cư trú.
- Chưa hỗ trợ xác thực hai yếu tố.
- Chưa hỗ trợ reset mật khẩu qua email.
- Chưa hỗ trợ audit log chung cho mọi thao tác.
- Chưa lưu lịch sử thanh toán bên ngoài trạng thái kỳ lương.
- Chấm công khuôn mặt chưa có kiểm tra người thật (liveness); xem FR-19.4.
- Chấm CV bằng AI cần khoá `GEMINI_API_KEY`; OCR CCCD cần cài Tesseract; đọc CV PDF cần `pdftotext`.
- Nhận hồ sơ qua email cần extension IMAP của PHP và mật khẩu ứng dụng Gmail.
- Chưa có tài khoản ứng viên để tự theo dõi hồ sơ; ứng viên chỉ nhận thư từ HR.
- Chưa có kiểm tra vai trò người duyệt riêng cho hồ sơ của HR khi chỉ còn một HR (xem FR-07.13).

### 10.2 Ngoài phạm vi tài liệu hiện hành

- Đánh giá hiệu suất.
- Lương theo sản phẩm.
- Quản lý tài sản.
- Kế toán tổng quát.
- Quản lý bảo hiểm chi tiết.
- Ký hợp đồng điện tử.
- Tích hợp ngân hàng trực tuyến.
- Tích hợp HRM, ERP hoặc e-sign bên ngoài.

---

## 11. Ma trận truy xuất yêu cầu

| Mã yêu cầu | Thành phần/luồng | Kiểm thử/căn cứ |
|---|---|---|
| FR-01, FR-02 | AuthController, use-auth | App.test.jsx |
| FR-03, FR-04 | EmployeeController, pages/admin/employees.jsx | App.test.jsx |
| FR-05 | ContractController, ContractSalaryAdjustmentPolicy | test-backend.php |
| FR-06, FR-10 | PayrollPeriodPolicy, PayrollPeriodService | test-backend.php |
| FR-07, FR-08 | AttendanceService, XlsxAttendanceReader | API và App.test.jsx |
| FR-09 | PayrollEngine, PayrollRunService | test-backend.php |
| FR-12 | PayrollController, XlsxExportWriter | Migration 003 |
| FR-13 | PayrollController, PayslipRenderer | pages/employee/payslips.jsx |
| FR-14 | AttendanceService, EmployeeController | pages/employee/attendance.jsx |
| FR-15 | LeavePolicy, LeaveRequestModel, LeaveController | test-backend.php, App.test.jsx |
| FR-16 | ProfileController, migration 004 | App.test.jsx |
| FR-17 | App.jsx, Tailwind, Recharts, DESIGN.md | App.test.jsx |
| FR-19 | FaceAttendanceController, AttendancePunchPolicy, FaceAttendanceModel, pages/employee/face-attendance.jsx, pages/admin/office-networks.jsx, lib/faceAttendance.js | test-backend.php, lib/faceAttendance.test.js; kiểm thử tích hợp thủ công trên qlns_test (18 ca) |
| FR-15.20 | LeavePolicy::isOverdue, autoRejectNote, database/leave_auto_reject.php | test-backend.php |
| FR-20 | OtpAttendanceController, OtpAttendanceModel, AttendancePunchPolicy | Chưa có kiểm thử tự động; kiểm thử thủ công với Mailpit |
| FR-21 | ChatController, GeminiClient, PolicyFacts, build_policy_index.php | test-backend.php (PolicyFacts, câu hỏi chuẩn); phần chat kiểm thử thủ công |
| FR-22 | CandidateController, CandidateStatus, CvIntake, CvScreener, PiiRedactor, EmailIntake, RetentionPolicy, CandidateMailer | Chưa có kiểm thử tự động; cần bổ sung vào test-backend.php |
| FR-23 | ContractDocumentController, ContractIntake, ContractValidator, CccdOcrService | test-backend.php (CccdOcrService); phần hồ sơ hợp đồng chưa có kiểm thử tự động |

---

## 12. Bảo trì tài liệu

Mọi thay đổi về:

- Vai trò.
- API.
- Cơ sở dữ liệu.
- Quy tắc lương.
- Quy tắc nghỉ phép.
- Trạng thái kỳ lương.
- Luồng giao diện.

phải cập nhật tài liệu SRS và tài liệu API liên quan.

Thay đổi quy tắc tính lương phải có kiểm thử biên trước khi triển khai.
