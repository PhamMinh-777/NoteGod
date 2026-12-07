# FinalNote - Cloud-Native Collaborative Note Taking

Web Programming course project (Final Project) - Ton Duc Thang University (TDTU).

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

## 📁 Project Directory Structure

The project has been reorganized into a clear, layered structure that separates the user interface (Frontend/UI), configuration (Config), API services (Backend API), database (Database), and static assets (Assets):

```text
Final/
├── docker-compose.yml          # Docker startup configuration (PHP-Apache, MySQL, phpMyAdmin)
├── .gitignore                  # Excludes system files, ZIP archives, and the mysql/data directory
├── README.md                   # Project documentation
│
├── Materials/                  # Technical specifications and design documents
│   ├── APISpecifications.docx  # Specifications for all RESTful API endpoints
│   ├── ERD.docx                # Database design and security
│   └── UXFlow.docx             # User experience diagrams and flows
│
├── mysql/                      # MySQL configuration and database scripts
│   ├── data/                   # MySQL runtime volume directory (ignored by Git)
│   └── sql/                    # Scripts for initializing the database during container builds
│       ├── 01_finalnote_schema.sql # FinalNote database schema (users, notes, labels, shares, etc.)
│       └── data.sql            # Initial sample data (based on the course template)
│
└── www/                        # Web application source code (DocumentRoot: /var/www/html)
    ├── Dockerfile              # PHP 8.4 Apache + PDO MySQL configuration
    ├── .dockerignore           # Optimizes the Docker build context
    │
    ├── config/                 # Shared system configuration and database connection
    │   └── database.php        # PDO connection helper using environment variables (with a safe fallback)
    │
    ├── api/                    # RESTful API gateway (ready to connect the frontend and backend)
    │   └── index.php           # API router and standardized JSON response envelope
    │
    ├── assets/                 # Centralized static asset management
    │   ├── css/
    │   │   └── style.css       # All user interface styles
    │   ├── js/
    │   │   └── main.js         # JavaScript logic (API calls, UI rendering, offline sync)
    │   └── images/             # Images, icons, and the TDTU logo
    │       ├── icon-192.png
    │       ├── icon-512.png
    │       └── tdt-logo.png
    │
    ├── auth/                   # User authentication pages
    │   ├── login.php           # Sign in
    │   ├── register.php        # Create an account
    │   ├── forgot.php          # Forgot password
    │   ├── reset.php           # Reset password using an OTP
    │   └── verify.php          # Verify an account by email
    │
    ├── partials/               # Reusable user interface components
    │   ├── head.php            # <head> element, CSS, fonts, and manifest
    │   ├── foot.php            # JavaScript libraries (jQuery, Bootstrap, main.js)
    │   └── icons.php           # Inline SVG icon helper
    │
    ├── admin/                  # Environment-check endpoints required by the course
    │   ├── db.php              # Test MySQLi connection
    │   └── db-pdo.php          # Test PDO connection (uses config/database.php)
    │
    ├── index.php               # Main dashboard (notes, label filtering, search, AI)
    ├── editor.php              # Note editor (rich text, colors, security lock)
    ├── profile.php             # Personal information and appearance preferences
    │
    ├── manifest.json           # PWA (Progressive Web App) configuration
    └── sw.js                   # Service Worker for offline caching (at the root to control the entire scope)
```

---

## 🚀 Quick Start

### 1. Start the environment with Docker

Run this command from the project root directory:

```bash
docker compose up -d --build
```

### 2. Service ports

| Service | URL | Login information |
| :--- | :--- | :--- |
| **FinalNote Web App** | `http://localhost:8080` | Open directly in your browser |
| **DB connection check (PDO)** | `http://localhost:8080/admin/db-pdo.php` | Automatically tests the database connection |
| **phpMyAdmin** | `http://localhost:8888` | Server: `mysql-server`<br>User: `root`<br>Password: `root` |
| **MySQL Server** | `localhost:3399` | Database: `finalnote` or `product_management` |

---

## 🛠 Improvements and Consistency

1. **Standardized assets**: Moved `style.css`, `main.js`, and images into `assets/css/`, `assets/js/`, and `assets/images/` to keep the project organized and easy to maintain.
2. **PWA compliance**: Kept `sw.js` and `manifest.json` in the `www/` root so the Service Worker can control the entire scope (`/`).
3. **Database configuration management**: Added `config/database.php`, which uses PDO with a Singleton/helper connection pattern, reads configuration from Docker environment variables, and provides a fallback connection method.
4. **Preserved evaluation endpoints**: Retained and properly connected `admin/db.php` and `admin/db-pdo.php` so instructors can test database connectivity when grading.
5. **Cleanup and Git hygiene**: Added a comprehensive `.gitignore` to exclude unnecessary files such as `.DS_Store` and the binary data directory `mysql/data/`, keeping the repository clean and focused on source code.
6. **Backend-ready foundation**: Added the `api/` foundation and the `mysql/sql/01_finalnote_schema.sql` database schema, aligned with the system design documents.
