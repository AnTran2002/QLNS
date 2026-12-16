<?php
/**
 * Mẫu cấu hình môi trường.
 * Sao chép file này thành `env.php` (cùng thư mục) rồi sửa thông số cho máy của bạn.
 * `env.php` đã được .gitignore — không commit mật khẩu database.
 */

// ===== Kết nối MySQL (xem trong phpMyAdmin / MAMP / XAMPP) =====
// MAMP mặc định:  host 127.0.0.1, port 8889, user root, mật khẩu root
// XAMPP mặc định: host 127.0.0.1, port 3306, user root, mật khẩu rỗng ''
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '8889');
define('DB_NAME', 'qlns');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', 'root');
define('DB_OPTIONS', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);

// ===== Front-End được phép gọi API (CORS) =====
// Chỉ cần khi Front-End gọi thẳng backend (không qua proxy của Vite).
define('FRONTEND_ORIGIN', 'http://localhost:5173');

// Gửi OTP chấm công từ xa/công tác: 'smtp' (PHPMailer), 'mail' (mặc định) hoặc 'demo' (chỉ trình diễn, KHÔNG dùng thật).
// Demo bằng Mailpit: OTP_DRIVER='smtp', SMTP_HOST='localhost', SMTP_PORT=1025, không cần tài khoản.
define('OTP_DRIVER', 'mail');
define('SMTP_HOST', 'smtp.example.com');
define('SMTP_PORT', 587);
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('SMTP_SECURE', 'tls');
define('MAIL_FROM', 'no-reply@example.com');
define('MAIL_FROM_NAME', 'QLNS');

// ===== Đường dẫn nội bộ =====
define('PATH_ROOT', dirname(__DIR__) . '/');
define('PATH_CONTROLLER', PATH_ROOT . 'controllers/');
define('PATH_MODEL', PATH_ROOT . 'models/');
define('PATH_VIEW', PATH_ROOT . 'views/');
define('PATH_ASSETS_UPLOADS', PATH_ROOT . 'assets/uploads/');

// Hộp thư nhận hồ sơ ứng tuyển (Gmail dùng chung). Cần bật IMAP trong Gmail và extension imap trong php.ini.
// IMAP_PASS là MẬT KHẨU ỨNG DỤNG của Gmail, không phải mật khẩu đăng nhập.
define('IMAP_HOST', 'imap.gmail.com');
define('IMAP_PORT', 993);
define('IMAP_USER', 'tuyendung@example.com');
define('IMAP_PASS', '');
