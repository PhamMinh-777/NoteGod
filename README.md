# FinalNote - Cloud-Native Collaborative Note Taking

Web Programming course project (Final Project) - Ton Duc Thang University (TDTU).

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
