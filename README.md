# FinalNote - Cloud-Native Collaborative Note Taking

Đồ án môn Lập trình Web (Final Project) - Trường Đại học Tôn Đức Thắng (TDTU).

## Triển khai email trên Render

Để bật xác nhận đổi mật khẩu bằng OTP trên trang hồ sơ, chọn database FinalNote
trong Railway và chạy `mysql/sql/02_password_change_requests.sql` trước khi deploy.
Script tạo bảng cho yêu cầu đổi mật khẩu và có thể chạy lại trên database hiện có.

Web service dùng Dockerfile `backend/Dockerfile` với build context ở gốc repo.
Trong Render → Environment, cấu hình các biến sau rồi triển khai commit mới.

| Biến | Giá trị |
|---|---|
| `GMAIL_USER` | Địa chỉ Gmail đã cấp quyền gửi thư |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Thông tin của OAuth client thuộc project đã bật Gmail API |
| `GOOGLE_REFRESH_TOKEN` | Refresh token của cùng client và hộp thư, có scope `https://www.googleapis.com/auth/gmail.send` |
| `GOOGLE_REDIRECT_URI` | URI đã đăng ký khi cấp quyền, mặc định là `https://developers.google.com/oauthplayground`. Google chỉ dùng URI này trong luồng cấp quyền ban đầu. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Giữ cấu hình MySQL Railway của dịch vụ |
| `APP_BASE_URL` | Tùy chọn cho tên miền riêng. Liên kết kích hoạt mặc định dùng `RENDER_EXTERNAL_URL`. |

Backend tự đổi refresh token lấy access token và gửi thư qua Gmail REST API trên HTTPS.
Có thể gỡ cấu hình SMTP và `MAIL_DRIVER` cũ. Giữ các giá trị OAuth thật trong Render Environment hoặc file `.env` local.
Sau khi deploy, kiểm tra đăng ký, gửi lại liên kết kích hoạt và đặt lại mật khẩu bằng hộp thư thử nghiệm.
Trong Render Logs, lọc `mail.delivery_failed` và xem trường `stage` để phân biệt lỗi lấy token (`oauth`) và lỗi gửi thư (`gmail`).

---

## 📁 Cấu trúc Thư mục Dự án (Project Directory Structure)

Dự án được tái cấu trúc theo mô hình phân tầng rõ ràng, tách biệt giữa Giao diện (Frontend/UI), Cấu hình (Config), Dịch vụ API (Backend API), Cơ sở dữ liệu (Database) và Tài liệu kỹ thuật (Materials):

```text
Final/
├── docker-compose.yml          # Cấu hình khởi chạy Docker (PHP-Apache, MySQL, phpMyAdmin)
├── .gitignore                  # Bỏ qua file rác hệ thống, zip, và thư mục dữ liệu mysql/data
├── README.md                   # Tài liệu hướng dẫn dự án
│
├── Materials/                  # Tài liệu đặc tả kỹ thuật và thiết kế
│   ├── APISpecifications.docx  # Đặc tả toàn bộ RESTful API endpoints
│   ├── ERD.docx                # Thiết kế cơ sở dữ liệu và bảo mật
│   └── UXFlow.docx             # Sơ đồ và luồng trải nghiệm người dùng
│
├── mysql/                      # Cấu hình & kịch bản cơ sở dữ liệu MySQL
│   ├── data/                   # Thư mục volume runtime MySQL (được gitignore)
│   └── sql/                    # Scripts khởi tạo database khi build container
│       ├── 01_finalnote_schema.sql # Bảng CSDL FinalNote (users, notes, labels, shares,...)
│       └── data.sql            # Dữ liệu mẫu ban đầu (theo template môn học)
│
└── www/                        # Mã nguồn ứng dụng Web (DocumentRoot: /var/www/html)
    ├── Dockerfile              # Dockerfile cấu hình PHP 8.4 Apache + PDO MySQL
    ├── .dockerignore           # Tối ưu hóa build context của Docker
    │
    ├── config/                 # Cấu hình hệ thống & kết nối DB dùng chung
    │   └── database.php        # Helper kết nối PDO qua biến môi trường (fallback an toàn)
    │
    ├── api/                    # Cổng RESTful API Gateway (sẵn sàng kết nối frontend & backend)
    │   └── index.php           # API Router & chuẩn hóa response JSON envelope
    │
    ├── assets/                 # Quản lý tài nguyên tĩnh tập trung
    │   ├── css/
    │   │   └── style.css       # Toàn bộ CSS giao diện người dùng
    │   ├── js/
    │   │   └── main.js         # JavaScript logic (gọi API, render UI, offline sync)
    │   └── images/             # Hình ảnh, icons, logo trường TDTU
    │       ├── icon-192.png
    │       ├── icon-512.png
    │       └── tdt-logo.png
    │
    ├── auth/                   # Các trang quy trình xác thực người dùng
    │   ├── login.php           # Đăng nhập
    │   ├── register.php        # Đăng ký tài khoản
    │   ├── forgot.php          # Quên mật khẩu
    │   ├── reset.php           # Đặt lại mật khẩu qua OTP
    │   └── verify.php          # Xác thực tài khoản qua email
    │
    ├── partials/               # Các thành phần giao diện tái sử dụng
    │   ├── head.php            # Thẻ <head>, nạp CSS, font, manifest
    │   ├── foot.php            # Nạp thư viện JS (jQuery, Bootstrap, main.js)
    │   └── icons.php           # Helper SVG icons inline
    │
    ├── admin/                  # Endpoint kiểm tra môi trường theo yêu cầu của môn học
    │   ├── db.php              # Test kết nối MySQLi
    │   └── db-pdo.php          # Test kết nối PDO (sử dụng config/database.php)
    │
    ├── index.php               # Trang chính Dashboard (Ghi chú, Lọc theo nhãn, Tìm kiếm, AI)
    ├── editor.php              # Trình soạn thảo ghi chú (Rich-text, màu sắc, khóa bảo mật)
    ├── profile.php             # Trang thông tin cá nhân & tùy chọn giao diện
    │
    ├── manifest.json           # Cấu hình PWA (Progressive Web App)
    └── sw.js                   # Service Worker hỗ trợ offline caching (ở root để quản lý toàn bộ scope)
```

---

## 🚀 Hướng dẫn Chạy Dự án (Quick Start)

### 1. Khởi động môi trường với Docker

Chạy lệnh sau tại thư mục gốc của dự án:

```bash
docker compose up -d --build
```

### 2. Các cổng dịch vụ (Ports)

| Dịch vụ | URL | Thông tin đăng nhập |
| :--- | :--- | :--- |
| **FinalNote Web App** | `http://localhost:8080` | Sử dụng trực tiếp trên trình duyệt |
| **Kiểm tra kết nối DB (PDO)** | `http://localhost:8080/admin/db-pdo.php` | Test kết nối DB tự động |
| **phpMyAdmin** | `http://localhost:8888` | Server: `mysql-server`<br>User: `root`<br>Password: `root` |
| **MySQL Server** | `localhost:3399` | Database: `finalnote` hoặc `product_management` |

---

## 🛠 Điểm Cải tiến & Đảm bảo Tính Nhất quán

1. **Chuẩn hóa Assets**: Tách `style.css`, `main.js`, và hình ảnh vào thư mục `assets/css/`, `assets/js/`, `assets/images/`, giúp cấu trúc dự án ngăn nắp và dễ bảo trì.
2. **Tuân thủ Tiêu chuẩn PWA**: `sw.js` và `manifest.json` được duy trì tại thư mục gốc (`www/`) để đảm bảo Service Worker có quyền kiểm soát toàn bộ scope (`/`).
3. **Quản trị Cấu hình Database**: Tạo `config/database.php` dùng PDO chuẩn với cơ chế kết nối Singleton/Helper, đọc cấu hình từ biến môi trường của Docker và có fallback linh hoạt.
4. **Bảo tồn Endpoint Đánh giá**: Các file `admin/db.php` và `admin/db-pdo.php` được giữ và liên kết chuẩn để giảng viên chấm bài kiểm tra kết nối CSDL mà không bị lỗi.
5. **Dọn dẹp & Git Hygiene**: Đã bổ sung `.gitignore` đầy đủ (loại bỏ file rác `.DS_Store`, thư mục dữ liệu binary `mysql/data/`), giữ kho lưu trữ sạch sẽ và chuyên nghiệp.
6. **Sẵn sàng cho Backend**: Tạo nền móng `api/` và schema CSDL `mysql/sql/01_finalnote_schema.sql` khớp 100% với tài liệu thiết kế hệ thống.
