# 🔐 Hướng Dẫn Đăng Nhập & Danh Sách Tài Khoản Hệ Thống QLNS (PeopleOS)

Hệ thống Quản lý Nhân sự **PeopleOS** hỗ trợ đăng nhập bằng **Mã nhân viên** (hoặc Email) kết hợp **Mật khẩu**. Mọi tài khoản đều là nhân viên; người làm nghiệp vụ được cấp thêm quyền `HR` hoặc `ACCOUNTANT`.

---

## 📌 Tài Khoản Đăng Nhập

Database mẫu có 5 tài khoản `NV001`–`NV005`, đều dùng mật khẩu `123456` (sau khi chạy `seed_passwords.php`). Hai tài khoản tiêu biểu:

### 1. 🧑‍💼 Tài Khoản Nhân sự (HR)
> NV001 vừa là nhân viên xem được thông tin cá nhân của mình, vừa có quyền quản lý hồ sơ nhân sự. Tài khoản không có quyền Kế toán nếu chưa được cấp riêng.

| Thông tin | Giá trị đăng nhập |
| :--- | :--- |
| **Mã nhân viên** | `NV001` *(Điền mã này vào ô Mã nhân viên)* |
| **Email liên kết** | `an.nguyen@company.vn` |
| **Mật khẩu** | `123456` |
| **Họ và tên** | Nguyễn Văn An |
| **Quyền** | `EMPLOYEE` + `HR` |
| **Chức vụ** | Giám đốc nhân sự |
| **Khu vực** | `/nhan-su` để quản lý hồ sơ, nhân viên, hợp đồng và nghỉ phép; chuyển sang `/nhan-vien` để xem dữ liệu cá nhân và phiếu lương của chính mình. |

---

### 2. 👤 Tài Khoản Nhân Viên (Employee)
> Dành cho từng nhân sự tra cứu thông tin cá nhân. Giao diện nhân viên được trang bị **Dashboard bên cạnh (Sidebar)** để xem các mục liên quan (Lương, Lịch tuần, Chấm công, Hợp đồng). Nhân viên **chỉ xem** thông tin chấm công.

| Thông tin | Giá trị đăng nhập |
| :--- | :--- |
| **Mã nhân viên** | `NV002` *(Điền mã này vào ô Mã nhân viên)* |
| **Email liên kết** | `binh.tran@company.vn` |
| **Mật khẩu** | `123456` |
| **Họ và tên** | Trần Thị Bình |
| **Vai trò (Role)** | `EMPLOYEE` (Nhân viên) |
| **Phòng ban** | Thiết kế |
| **Vị trí** | Senior UI/UX Designer |
| **Các mục trên Dashboard bên cạnh** | Toàn bộ số liệu lấy từ API `?action=employee/dashboard`:<br>• **1. Tổng quan cá nhân**: lương Net/Gross kỳ gần nhất, ngày công, giờ OT, quy mô team, lịch tuần hiện tại.<br>• **2. Hồ sơ cá nhân**: mã NV, phòng ban, chức danh, ngày vào làm, email, hợp đồng.<br>• **3. Đội ngũ**: đồng nghiệp cùng phòng ban (bảng `users`).<br>• **4. Lương & Phiếu lương**: thông số hợp đồng (`contracts`) và lịch sử kỳ lương (`payroll_items`), mở **Phiếu lương điện tử**.<br>• **5. Lịch làm việc tuần**: ca chuẩn `08:30 - 17:30` Thứ Hai–Thứ Sáu.<br>• **6. Chấm công**: tổng công và OT theo từng kỳ lương.<br>• **7. Hợp đồng & Phúc lợi**: lương HĐLĐ, BHXH, phụ cấp, người phụ thuộc. Các thông tin chưa có trong database hiển thị "Chưa cập nhật". |

### 3. 💵 Tài Khoản Kế Toán (ACCOUNTANT)
> NV006 là nhân viên phòng Kế toán, có thêm quyền thao tác bảng lương. Khu vực này không cấp quyền quản lý hồ sơ nhân sự.

| Thông tin | Giá trị |
| :--- | :--- |
| **Mã nhân viên** | `NV006` |
| **Mật khẩu** | `123456` |
| **Quyền** | `EMPLOYEE` + `ACCOUNTANT` |
| **Khu vực** | `/ke-toan` để nhập công/OT, chạy và phát hành lương; chuyển sang `/nhan-vien` để xem phiếu lương cá nhân. |

### 4. 🧪 Tài Khoản Kiểm Thử Đầy Đủ — `TEST01`
> Có đủ dữ liệu để thử mọi chức năng nhân viên: hợp đồng (chi nhánh Hà Nội, thử việc 60 ngày), chấm công tháng 11/2026, lương tạm tính, nghỉ phép và **hướng dẫn lần đầu đăng nhập**.

| Thông tin | Giá trị đăng nhập |
| :--- | :--- |
| **Mã nhân viên** | `TEST01` |
| **Email liên kết** | `test01@peopleos.vn` |
| **Mật khẩu** | `123456` |
| **Họ và tên** | Phạm Minh Test |
| **Vai trò (Role)** | `EMPLOYEE` · Kỹ thuật · Kỹ sư phần mềm · Thử việc |
| **Xem lại hướng dẫn** | Menu tài khoản (góc dưới thanh bên) → **Xem lại hướng dẫn** |

### 5. 📋 Toàn Bộ Tài Khoản Trong Database (mật khẩu đều là `123456`)

| Mã NV | Họ và tên | Vai trò | Phòng ban | Vị trí | Trạng thái |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `NV001` | Nguyễn Văn An | EMPLOYEE + HR | Nhân sự | Giám đốc nhân sự | Đang làm việc |
| `NV002` | Trần Thị Bình | EMPLOYEE | Thiết kế | Senior UI/UX Designer | Đang làm việc |
| `NV003` | Lê Hoàng Cường | EMPLOYEE | Kỹ thuật | Backend Developer | Đang làm việc |
| `NV004` | Phạm Minh Đức | EMPLOYEE | Kỹ thuật | Frontend Developer | Đang làm việc |
| `NV005` | Hoàng Thị Em | EMPLOYEE | Kinh doanh | Sales Executive | Thử việc |
| `NV006` | Nguyễn Ngọc Lan | EMPLOYEE + ACCOUNTANT | Kế toán | Kế toán tổng hợp | Đang làm việc |
| `NV007` | Võ Quốc Quân | EMPLOYEE | Kỹ thuật | QA Engineer | Thử việc |
| `NV008` | Phạm Thu Mai | EMPLOYEE + HR | Nhân sự | Chuyên viên tuyển dụng | Đang làm việc |
| `NV009` | Đỗ Anh Tuấn | EMPLOYEE | Kinh doanh | Chuyên viên kinh doanh | Nghỉ phép |
| `NV010` | Bùi Thảo Linh | EMPLOYEE | Thiết kế | Graphic Designer | Đang làm việc |
| `NV011` | Lê Thị Ứng Viên | EMPLOYEE | Marketing | Chuyên viên Marketing | Thử việc *(tạo qua duyệt hồ sơ hợp đồng)* |
| `TEST01` | Phạm Minh Test | EMPLOYEE | Kỹ thuật | Kỹ sư phần mềm | Thử việc |

> Tài khoản mới **chỉ được tạo khi HR duyệt hồ sơ hợp đồng** (Nhân sự → Hồ sơ hợp đồng). Mật khẩu mặc định hiển thị một lần khi duyệt.

---

## 🚀 Hướng Dẫn Đăng Nhập
1. Mở giao diện ứng dụng.
2. Tại ô **Mã nhân viên**: Nhập `NV001` (khu vực Nhân sự), `NV006` (khu vực Kế toán), `NV002` hoặc `TEST01` (cổng Nhân viên).
3. Tại ô **Mật khẩu**: Nhập `123456`.
4. Bấm **Đăng nhập**.

---

## 🛠️ Hướng Dẫn Khởi Động Dự Án

Chi tiết từng bước (phpMyAdmin, `env.php`, proxy, danh sách API) xem tại **[HUONG_DAN_KET_NOI_API.md](HUONG_DAN_KET_NOI_API.md)**. Tóm tắt:

```bash
# 1. Import QLNS-Database.sql bằng phpMyAdmin, rồi đặt mật khẩu mẫu
cp Back-End/configs/env.example.php Back-End/configs/env.php   # sửa DB_PORT/DB_PASSWORD nếu cần
php Back-End/database/seed_passwords.php

# 2. Backend
cd Back-End
php -S localhost:8000 index.php

# 3. Frontend (terminal khác)
cd Front-End
npm install
npm run dev        # http://localhost:5173
```

Frontend **bắt buộc** cần backend đang chạy, không còn chế độ offline/dữ liệu mẫu.
