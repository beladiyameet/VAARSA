# 🌿 Vaarsa — Organic Products Selling System

<p align="center">
  <img src="img/vaarsa-logo.png" alt="Vaarsa Organic Logo" width="180">
  <br>
  <strong>Roots of Trust — Generational Organic Soil Stewardship & Doorstep Purity</strong>
  <br><br>
  <a href="https://github.com/beladiyameet"><img src="https://img.shields.io/badge/Author-Meet%20Beladiya-107040?style=flat-square&logo=github" alt="Author"></a>
  <a href="https://github.com/beladiyameet/VAARSA/actions/workflows/ci.yml"><img src="https://github.com/beladiyameet/VAARSA/actions/workflows/ci.yml/badge.svg" alt="CI Automated Tests"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/MySQL-8.0-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL 8.0">
  <img src="https://img.shields.io/badge/Test_Suites-14-blue?style=flat-square&logo=checkmarx" alt="14 Automated Test Suites">
  <img src="https://img.shields.io/badge/Security-Argon2id%20%7C%20CSRF%20%7C%20Prepared%20Statements-blue?style=flat-square" alt="Security Hardened">
  <img src="https://img.shields.io/badge/License-Portfolio%20%2F%20Educational-orange?style=flat-square" alt="License">
</p>

---

## 📑 Table of Contents

1. [Project Title & Highlights](#-project-title)
2. [Overview](#-overview)
3. [Features](#-features)
4. [Tech Stack](#-tech-stack)
5. [Screenshots](#-screenshots)
6. [Installation](#-installation)
7. [Configuration](#-configuration)
8. [Usage](#-usage)
9. [Free Cloud Deployment](#-free-cloud-deployment)
10. [Project Structure](#-project-structure)
11. [Testing](#-testing)
12. [Contributors](#-contributors)
13. [License](#-license)

---

## 📌 Project Title

### **Vaarsa (વારસો) — Organic Products Selling System**
> *A secure, production-grade, full-stack e-commerce web platform engineered in pure PHP and MySQL for farm-to-table organic food distribution.*

---

## 📖 Overview

In modern food supply chains, consumers face rampant adulteration, opaque sourcing, and synthetic pesticide contamination. **Vaarsa** solves this by establishing a direct, transparent digital bridge between generational Indian organic farmers and health-conscious households.

The platform provides a comprehensive end-to-end commerce experience for purchasing certified organic staples — cold-pressed groundnut & sesame oils, Gir cow A2 bilona ghee, unpolished pulses, organic turmeric, raw honey, and heritage grains.

### Key Value Propositions
- **Consumer Trust**: Authentic farm-to-doorstep traceability, certified organic badges, and verified buyer reviews.
- **Enterprise-Grade Security**: Defended with Argon2id password hashing, CSRF session tokens, 100% prepared SQL statements, rate-limiting, and sanitized inputs.
- **Tailored for Indian E-Commerce**: Seamless Cash on Delivery (COD) workflow, strict 10-digit Indian phone normalization, GST Tax Invoices, and quick WhatsApp support integration.
- **Operational Excellence**: Complete administrative back-office featuring real-time inventory ledgering, automated outbox mailer, live CMS content editor, and 1-click database backups.

---

## ✨ Features

### 🛒 1. Customer Storefront
- **Heritage Welcome Experience (`welcome.php`)**:
  - High-resolution traditional organic farm panoramic visual banner with authentic certification pillars.
  - Quick entry point leading directly to certified pantry staples and company ethos.
- **Debounced Live Search Autocomplete (`app/services/catalog_search.php`)**:
  - Sub-millisecond keystroke autocomplete with product thumbnail, real-time pricing, stock status, and direct-to-product routing.
- **Dynamic Unified Catalog (`shopping.php` & `Home.php`)**:
  - Multi-location inventory placement (display items on Homepage, Shopping Page, or Both).
  - Multi-parameter filtering by categories, price range slider, organic certifications, and instant pagination.
- **Tamper-Proof Shopping Cart (`cart.php`)**:
  - Session-based cart with canonical server-side price re-verification from the database on every modification.
- **Cash on Delivery (COD) & Instant UPI QR Code Checkout (`cod_form.php`)**:
  - Interactive dual-mode payment selector: **Cash on Delivery (COD)** vs. **Instant UPI QR Code**.
  - Dynamic NPCI UPI QR generator (`upi://pay?pa=vaarsa.organic@upi...`) with **zero gateway processing fees**.
  - Direct scan & pay with any UPI app: Google Pay, PhonePe, Paytm, BHIM, and Cred.
  - One-click Merchant VPA clipboard copy with live feedback.
  - Optional 12-digit UPI transaction reference (UTR) capture for expedited reconciliation.
  - Automatic normalization of 10-digit Indian mobile numbers (`+91` and leading zero stripping).
  - Idempotent order tokens preventing accidental double-click order submissions.
  - Transaction-safe inventory stock reservation with automatic database rollback if any item fails.
- **Interactive Customer Dashboard (`customer_dashboard.php`)**:
  - Visual 4-stage order timeline (`Pending` ➔ `Processing` ➔ `Shipped` ➔ `Delivered`).
  - Instant client-side **PDF Tax Invoice Generator** powered by jsPDF.
  - Order cancellation requests, verified product reviews, and saved address book manager.
- **Header Utility Feed**:
  - Real-time customer notification bell badge for order status updates.
  - Persistent AJAX wishlist toggle.
  - Responsive mobile announcement bar with promotional coupon vouchers.

### 🔐 2. Security & Data Protection
- **Cryptographic Password Security**: `Argon2id` password hashing with dynamic fallback to bcrypt (`PASSWORD_DEFAULT`).
- **Zero Raw SQL (SQLi Defense)**: 100% of database interactions run through parameterized `mysqli_stmt` prepared statements.
- **Cross-Site Request Forgery (CSRF)**: Cryptographically secure tokens checked on all state-altering POST/AJAX endpoints.
- **Brute-Force Rate Limiting**: IP-based and identifier-based throttling on authentication and password reset routes.
- **Session Hardening**: Automated session ID regeneration upon privilege change; HTTP-only and SameSite session cookies.
- **Open-Redirect Shield**: Path validation preventing malicious off-site redirects via `return_to` query parameters.

### 🛠️ 3. Administrative Operations Suite (`admin_panel/`)
- **Product Lifecycle CRUD**: Create, edit, restock, categorise, and target product placement (Home, Shop, or Both).
- **Order Management & Reconciliation**: Atomic lifecycle state updates (`Pending`, `Processing`, `Shipped`, `Delivered`, `Cancelled`) with COD collection tracking.
- **Printable GST Tax Invoices & Packing Slips**: One-click printable tax invoices with company GSTIN, itemized HSN codes, and warehouse fulfillment packing slips with sign-off blocks.
- **Stock Movement Ledger (`inventory_ledger.php`)**: Immutable audit trail tracking every inventory adjustment (Sales, Returns, Restocks, Damaged/Audit reconciliation).
- **Content Management GUI (`content_manager.php`)**: Instant updates to storefront hero sliders, announcement banners, guarantee badges, and promo codes without touching code.
- **Outbox Email Queue & Delivery Monitor (`email_monitor.php`)**: Resilient background email queue with HTML email preview modal and manual retry worker.
- **Role-Based Access Control (RBAC)**: Fine-grained permissions separating Super Admin, Order Fulfillment, Catalog Editor, and Customer Support roles.
- **Financial & Sales Analytics (`reports.php`)**: Cost of Goods Sold (COGS), gross margin percentage, Average Order Value (AOV), and monthly revenue trajectory.
- **System Diagnostics & Backup (`system_health.php`)**: 1-click timestamped `.sql` database backup download, server health metrics, and emergency rate-limit reset.

---

## 💻 Tech Stack

| Layer | Technology | Purpose |
| :--- | :--- | :--- |
| **Backend** | **PHP 8.1+** | Core server logic, REST-like JSON endpoints, MVC domain controllers, strict session management |
| **Database** | **MySQL 8.0 / MariaDB** | Relational schema, InnoDB foreign keys, atomic transactions, 30 automated SQL migrations |
| **Frontend** | **Vanilla JavaScript (ES6+)** | Debounced live search, shopping cart operations, dynamic DOM updates, notification feeds |
| **Styling** | **Vanilla CSS3** | Custom design system, CSS Grid/Flexbox, glassmorphic UI, modern responsive media queries |
| **Document Generation** | **jsPDF 2.5+** | Browser-rendered official PDF customer invoices with branded headers and order breakdown |
| **Icons & Typography** | **FontAwesome 6** & Google Fonts | Crisp visual iconography and modern typography (`Outfit`, `Cinzel`) |
| **Local Server** | **XAMPP / Apache 2.4** | Local web server and runtime environment |
| **Dev Tools & Scripts**| **PowerShell & CLI** | Admin credential reset utility, background mail dispatcher, automated test runner |

---

## 📸 Screenshots

### 🌿 Brand Identity & Official Favicon
<p align="center">
  <img src="img/vaarsa-logo.png" alt="Vaarsa Official Logo" width="220">
</p>

### 🌾 Heritage Welcome Experience
> Traditional panoramic landing page introducing the generational soil stewardship ethos and direct gateway into the organic catalog.
<p align="center">
  <img src="img/Website%20welcome%20img%20.png" alt="Vaarsa Welcome Experience" width="85%">
</p>

### 🛒 Storefront Hero Showcase
> Featured organic pantry items, cold-pressed oils, and generational heritage staples.
<p align="center">
  <img src="img/vaarsa-slider-01.png" alt="Vaarsa Storefront Hero Banner" width="85%">
</p>

---

## ⚙️ Installation

Follow these steps to run the complete Vaarsa system locally on your development machine using **XAMPP**:

### Prerequisites
- [XAMPP](https://www.apachefriends.org/) (with **PHP 8.1+** and **MySQL 8.0+** enabled).
- Git installed on your system.

### Step 1: Clone the Repository
Clone the project into your local web server root directory (`htdocs`):
```bash
git clone https://github.com/beladiyameet/vaarsa.git "C:/xampp/htdocs/Online product selling system"
```

### Step 2: Start XAMPP Services
1. Open the **XAMPP Control Panel**.
2. Click **Start** for both **Apache** and **MySQL**.

### Step 3: Import the Database
1. Open your browser and navigate to **phpMyAdmin**: `http://localhost/phpmyadmin`
2. Create a new database named `o_product` with collation `utf8mb4_unicode_ci`.
3. Select the `o_product` database and navigate to the **Import** tab.
4. Choose the schema-only setup file:
   ```
   database/schema/staging_schema_only.sql
   ```
5. Click **Import**. This installs the complete schema and sample catalog content without customer, order, or administrator records.

---

## 🔧 Configuration

### 1. Environment Settings (`.env`)
The application includes a [`.env.example`](.env.example) template. Copy it to `.env` in the root folder or configure through server environment variables:

| Variable | Default Value | Description |
| :--- | :--- | :--- |
| `APP_ENV` | `development` | Application mode (`development` or `production`) |
| `APP_BASE_URL` | `http://localhost/Online%20product%20selling%20system` | Base URL without trailing slash |
| `DB_HOST` | `localhost` | MySQL database host address |
| `DB_PORT` | `3306` | MySQL database port |
| `DB_NAME` | `o_product` | Database name |
| `DB_USERNAME` | `root` | Database username |
| `DB_PASSWORD` | `""` *(empty)* | Database password |
| `APP_SMTP_HOST` | `smtp.gmail.com` | SMTP host for notification emails *(optional)* |
| `APP_SMTP_PORT` | `587` | SMTP port (`587` for TLS / `465` for SSL) |
| `APP_SMTP_ENCRYPTION` | `tls` | Transport layer encryption |
| `APP_SMTP_USERNAME` | — | Outbound email authentication account |
| `APP_SMTP_PASSWORD` | — | Outbound email App Password |
| `APP_MAIL_FROM` | `vaarsa.store@example.com` | Default sender email address |

### 2. Private Mail Configuration (Optional for Local SMTP)
To keep sensitive email passwords out of the repository, create a private configuration file outside the web root at `C:\xampp\private\vaarsa-mail.php`:
```php
<?php
return [
    'APP_SMTP_HOST'       => 'smtp.gmail.com',
    'APP_SMTP_PORT'       => '587',
    'APP_SMTP_ENCRYPTION' => 'tls',
    'APP_SMTP_USERNAME'   => 'your-email@gmail.com',
    'APP_SMTP_PASSWORD'   => 'your-app-password',
    'APP_MAIL_FROM'       => 'vaarsa.store@example.com',
    'APP_BASE_URL'        => 'http://localhost/Online%20product%20selling%20system',
];
```

---

## 🚀 Usage

### 🌐 Secure & Short Application URLs
The platform features built-in Apache `.htaccess` rewrite rules providing clean, secure, extensionless short URLs:

| Page / Destination | Clean & Short Route | Direct Script Target |
| :--- | :--- | :--- |
| **🌿 Heritage Welcome Entry** | `https://localhost/welcome` | `welcome.php` |
| **🏠 Storefront Homepage** | `https://localhost/` | `Home.php` |
| **🛍️ Organic Catalog & Shop** | `https://localhost/shop` | `shopping.php` |
| **🛒 Shopping Cart** | `https://localhost/cart` | `cart.php` |
| **💳 Secure COD Checkout** | `https://localhost/checkout` | `cod_form.php` |
| **👤 Customer Dashboard** | `https://localhost/dashboard` | `customer_dashboard.php` |
| **🛡️ Admin Control Center** | `https://localhost/admin` | `admin_panel/login.php` |
| **📊 Admin Operations Dashboard** | `https://localhost/admin/dashboard` | `admin_panel/dashboard.php` |

> [!TIP]
> **Local Folder Fallback**: When accessing directly via default XAMPP folder paths without Apache VirtualHost aliases, you can also use `http://localhost/Online%20product%20selling%20system/<route>` (e.g., `/welcome`, `/shop`, `/dashboard`).

### 🔑 Setting Admin Credentials
Run the included secure PowerShell script to configure or reset your administrator password:
```powershell
powershell -ExecutionPolicy Bypass -File ".\scripts\reset-admin-password.ps1"
```
*Follow the interactive prompt to create or reset the administrator account (default email: `admin@example.invalid`).*

### ✉️ Background Email Dispatcher
To process and dispatch queued outbox emails (order confirmations, status updates), run:
```powershell
C:\xampp\php\php.exe scripts\send_order_event_emails.php
```
*(Can be configured as a recurring 5-minute task via Windows Task Scheduler or cron).*

---

## 🌐 Shared Hosting Deployment

The application is designed for PHP 8.1+ with MySQL/MariaDB and Apache `mod_rewrite`. For local development, use XAMPP; for hosting, use a PHP/MySQL provider such as Alwaysdata or InfinityFree.

1. Create a MySQL database using the hosting provider's control panel.
2. Import `database/schema/staging_schema_only.sql` to create the schema and non-sensitive sample catalog content. It contains no customer or administrator records.
3. Configure the application with private database settings using environment variables or `app/config/database.local.php` (see `app/config/database.local.php.example`).
4. Upload the application files via Git or FTP. Do not upload local backups, environment files, or test data.
5. After importing the database, create an administrator account and set its password with `scripts/reset-admin-password.ps1`. Do not reuse a shared password.

### Hosting Notes
For free shared cloud hosting with cPanel/SSH:
- Review the provider's PHP/MySQL versions, HTTPS support, outbound email rules, and cron availability before deployment.
- Set `APP_ENV=production` and provide database/mail settings through the provider's private environment configuration.
- See [`DEPLOYMENT_GUIDE.md`](DEPLOYMENT_GUIDE.md) for security and operational checks.

---

## 📁 Project Structure (Frontend & Backend Architecture)

```
VAARSA/
│
├── 🎨 FRONTEND LAYER
│   ├── assets/ (or css, js, img) # Static Frontend Assets
│   │   ├── css/                  # Stylesheets (storefront, admin-theme, header, auth)
│   │   ├── js/                   # Client scripts (cart, debounced search, jsPDF)
│   │   └── img/                  # Logos, banners, sliders & organic harvest visuals
│   └── views/ (and app/views/)   # HTML/PHP View Templates & Partials
│       ├── header.php            # Shared store header & notification bell
│       ├── whatsapp_widget.php   # Responsive floating WhatsApp support button
│       ├── customer/             # Customer view entrypoints (home, shop, cart, checkout)
│       └── auth/                 # Customer authentication views (login, register, reset)
│
├── ⚙️ BACKEND LAYER (app/)
│   ├── config/                   # Database connection & environment loader
│   ├── controllers/              # 16 Consolidated AJAX & Form Action Controllers
│   ├── services/                 # Business services (catalog search autocomplete)
│   ├── models/                   # Domain logic (Inventory, Catalog, Auth, Reviews, Wishlist)
│   ├── helpers.php               # Security sanitizers, CSRF tokens, session manager
│   ├── account_security.php      # Argon2id hashing & brute-force rate limiter
│   └── order_events.php          # Outbox notification and status dispatchers
│
├── 🛡️ ADMINISTRATIVE BACK-OFFICE (admin_panel/)
│   ├── index.php                 # Direct entry gateway redirect (session-guarded)
│   ├── dashboard.php             # Operations dashboard, KPIs & revenue snapshot
│   ├── view_orders.php           # Order processing & COD collection tracking
│   ├── content_manager.php       # Live CMS for banners, notices & guarantee copy
│   ├── print_invoice.php         # Official printable GST Tax Invoice
│   ├── print_packing_slip.php    # Warehouse fulfillment checklist & sign-off
│   ├── email_monitor.php         # Outbound email queue & delivery retry GUI
│   ├── inventory_ledger.php      # Audit-proof stock movement ledger
│   ├── reports.php               # COGS, gross margin & revenue analytics
│   └── system_health.php         # System diagnostics & 1-click database backup
│
├── 🗄️ DATABASE
│   ├── migrations/               # 30 versioned database migrations
│   └── schema/staging_schema_only.sql # Complete schema with non-sensitive catalog content
│
└── 🧪 QA & DEVOPS
    ├── tests/                    # 14 automated PHP test suites
    ├── scripts/                  # Admin password reset & email dispatcher
    └── .github/workflows/        # Automated GitHub Actions cloud CI/CD pipeline
```

---

## 🧪 Testing

The platform includes an automated PHP test runner with **14 test suites** covering core business logic, cart integrity, database migrations, and security defenses. Tests that require a database expect MySQL and the sanitized SQL setup above.

### Run All Tests
```powershell
C:\xampp\php\php.exe tests/run_all_tests.php
```

| Suite | Name | Verification Scope |
| :---: | :--- | :--- |
| **01** | Shopping Experience & Cart Logic | Canonical price checks, quantity rules, session isolation |
| **02** | Customer Dashboard & Reviews | Order timeline rendering, review submission validation |
| **03** | Inventory Ledger & Restock Triggers | Audit transaction logging, low-stock notifications |
| **04** | Branded HTML Email Templates | Outbox queuing, HTML formatting, placeholder injection |
| **05** | Operational Admin Utilities | Printable GST invoices, warehouse packing slips |
| **06** | Site Content CMS & Announcements | Key-value store integrity, emergency announcement bar |
| **07** | Governance, Coupons & RBAC | Discount validations, role-based route guard permissions |
| **08** | Shipping, Returns & Support Tickets | Return request state machine, customer support tickets |
| **09** | Rate Limiting & Auth Hardening | Brute-force throttling, Argon2id verification, session renewal |
| **10** | End-to-End E-Commerce Lifecycle | Add to cart ➔ Checkout ➔ Fulfillment ➔ Invoice generation |
| **11** | Secure Checkout & Phone Normalizer | Indian 10-digit phone cleaning, double-submit protection |
| **12** | Storefront Live Search & Heritage | Autocomplete debounce, product thumbnail resolution |
| **13** | Order PDF Generation & Confirmation | Order integrity check, jsPDF invoice parameter contract |

---

## 👥 Contributors

- **Meet Beladiya** — *Lead Full-Stack Architect & Developer*
  - GitHub: [@beladiyameet](https://github.com/beladiyameet)
  - Portfolio / Profile: [https://github.com/beladiyameet](https://github.com/beladiyameet)

Contributions, feature suggestions, and code reviews are welcome! Please review [CONTRIBUTING.md](CONTRIBUTING.md) for branch naming and pull request conventions.

---

## 📜 License

This project is developed and maintained for **portfolio demonstration, educational, and commercial evaluation purposes**.

All rights reserved © 2026 **Vaarsa Organic Products Store**.

---

<p align="center">
  Made with 🌿 for organic living · <strong>Vaarsa — Roots of Trust</strong>
</p>
