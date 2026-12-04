# 🚀 VAARSA — Production Cloud Deployment & Security Guide

A factual, security-hardened guide to evaluating hosting platforms and configuring the **VAARSA** e-commerce platform (PHP 8.2 + Apache + MySQL) safely.

---

## ⚠️ Critical Security Rules: Credential & Secret Management

> [!CAUTION]
> **NEVER Commit Real Credentials to Version Control**
> - **Never** hardcode production database passwords, API tokens, `CRON_SECRET`, or SMTP passwords into tracked files like `app/config/database.php` or `cron_dispatcher.php`.
> - If pushed to a public or private GitHub repository, credentials can be scraped within minutes.
> - **Supported Secret Configuration Methods in VAARSA:**
>   1. **Server Environment Variables:** Set variables (`DB_HOST`, `DB_USERNAME`, `DB_PASSWORD`, `DB_NAME`, `DB_PORT`, `CRON_SECRET`, `TRUSTED_PROXIES`) via your hosting provider's management console or container configuration.
>   2. **External Secret File (`DB_PASSWORD_FILE`):** Point `DB_PASSWORD_FILE` to an absolute path of an uncommitted, read-restricted file containing solely the database password (supported natively in `app/config/database.php`).
>   *Note: The application can load a local `.env` file for development. For production, inject secrets through the host environment or a read-restricted file outside the web root.*

---

## 1. Hosting Architecture Requirements & Fact-Checked Provider Analysis

Before selecting a cloud hosting provider, verify each of the following technical requirements against the provider's documented platform specifications:

### Provider Evaluation Matrix

| Technical Capability | InfinityFree (Free cPanel) | Alwaysdata (Free Tier) | Self-Hosted VPS / Cloud VM |
| :--- | :--- | :--- | :--- |
| **PHP 8.2 + Apache `mod_rewrite`** | ✅ Supported (`.htaccess` enabled) | ✅ Supported | ✅ Full Control |
| **MySQL Database Persistence** | ✅ Included (Persistent cPanel MySQL) | ✅ Included (Persistent MySQL) | ✅ Persistent Disk |
| **Automated External Cron Support** | ❌ **Blocked:** Anti-bot JavaScript challenge (`__test` cookie) blocks external HTTP clients (cron-job.org, curl) with HTTP 403 | ✅ Supported via native cPanel Crontab | ✅ Full crontab control |
| **Outbound SMTP Ports (587 / 465)** | ⚠️ **Restricted:** PHP `mail()` is disabled. Outbound SMTP sockets are frequently firewalled or throttled on free plans. | ⚠️ Requires provider verification | ✅ Supported |
| **Reverse Proxy Configuration** | Shared Load Balancers | Shared Proxy | Configurable |
| **Resource Constraints** | Strict daily hit & vCPU limits | 100MB Total Storage Limit | Dedicated RAM / CPU |

> [!IMPORTANT]
> **Hosting Verdict & Prerequisites:**
> - **InfinityFree Limitation:** If your deployment requires automated background order email delivery via external cron-job services, **InfinityFree's anti-bot system will block automated web calls to `cron_dispatcher.php`**. You must either process outbox emails manually or use a hosting environment with native crontab or unblocked webhook access.

---

## 2. Configuration & Deployment Steps

### Step 1: Prepare the MySQL Database Schema
1. On your database server, create a database named `o_product` (or a dedicated staging database like `vaarsa_staging_db`) with `utf8mb4_unicode_ci` character set.
2. Import the complete schema-only staging blueprint:
   `database/schema/staging_schema_only.sql`
   It contains sample catalog content but no customer, order, or administrator records.
3. **NEVER** import production backups (`backups/backup_checkpoint_*.sql`) into a staging environment, as they contain real customer PII, addresses, and order histories.

### Step 2: Configure Environment Variables
Set the following environment variables in your server configuration panel or web server environment:

- **Environment & Modes:**
  - `APP_ENV`: Set to `production` on live servers, or `staging` on staging servers. When set to `production` or `staging`, database settings must be explicitly supplied.
  - `APP_FORCE_HTTPS`: Set to `1` when deployed behind a cloud load balancer or reverse proxy where SSL terminates at the proxy.

- **Database Credentials (`app/config/database.php`):**
  - `DB_HOST`: Hostname of your database server (e.g., `sqlXXX.provider.com` or remote IP).
  - `DB_PORT`: Database port (default `3306`).
  - `DB_NAME`: Database name (e.g. `o_product` or `vaarsa_staging_db`).
  - `DB_USERNAME`: Database user (alias `DB_USER` also supported).
  - `DB_PASSWORD`: Database user password (alias `DB_PASS` also supported), or specify `DB_PASSWORD_FILE`.
  - `DB_PASSWORD_FILE`: Optional absolute path to an uncommitted, read-restricted file containing solely the database password.
  - `DB_SSL_CA`: Optional path to SSL CA certificate (e.g. for managed cloud databases like Aiven or AWS RDS).

- **Proxy Security (`app/helpers.php`):**
  - `TRUSTED_PROXIES`: Comma-separated list of exact reverse-proxy IP addresses (e.g. `10.0.0.1,172.16.0.1`). Forwarded headers (`X-Forwarded-Proto`) are strictly ignored unless originating from an exact IP listed here. Wildcards (`*`) are rejected.

- **Background Dispatcher Security (`cron_dispatcher.php`):**
  - `CRON_SECRET`: A high-entropy random string (at least 32 characters) used to authorize background email dispatching.
  - `CRON_TEST_MOCK_DISPATCH`: Set to `1` in automated test environments to bypass live mail dispatching.

- **Mail Configuration (`app/account_security.php`):**
  > [!IMPORTANT]
  > **Sandbox Testing Required:** In staging, always configure a sandbox SMTP service (such as Mailtrap or MailHog). Never configure production mail credentials in staging environments.
  - `APP_SMTP_HOST`: SMTP host (alias `MAIL_HOST` also supported, e.g., `sandbox.smtp.mailtrap.io`).
  - `APP_SMTP_PORT`: Port `587` (TLS), `465` (SSL), or `2525` (Mailtrap) (alias `MAIL_PORT`).
  - `APP_SMTP_USERNAME`: SMTP account username/email (aliases `APP_SMTP_USER`, `MAIL_USERNAME`).
  - `APP_SMTP_PASSWORD`: SMTP password or application key (aliases `APP_SMTP_PASS`, `MAIL_PASSWORD`).
  - `APP_SMTP_ENCRYPTION`: `tls` or `ssl` (alias `MAIL_ENCRYPTION`).
  - `APP_MAIL_FROM`: Verified sender email address (alias `MAIL_FROM_ADDRESS`, e.g., `noreply@example.invalid`).
  - `APP_BASE_URL`: Application base URL (e.g., `https://staging.vaarsa.com`).
  - `APP_PRIVATE_MAIL_CONFIG`: Optional path to private mail configuration file outside web root.

### Step 3: Web-Accessible Background Email Dispatcher (`cron_dispatcher.php`)
To periodically process pending order confirmation emails:
1. **Method:** Must be invoked via `POST` (all `GET` requests are rejected with `HTTP 405 Method Not Allowed`).
2. **Authentication:** Supply the token via one of:
   - `Authorization: Bearer <CRON_SECRET>`
   - `X-Cron-Token: <CRON_SECRET>`
   - `token=<CRON_SECRET>` in POST body
3. **Safe Smoke Testing:** In staging or development, send header `X-Cron-Mock: 1` to safely verify token authentication and rate limiting without triggering SMTP sockets:
   ```bash
   curl -X POST https://staging.vaarsa.com/cron_dispatcher.php \
        -H "Authorization: Bearer <CRON_SECRET>" \
        -H "X-Cron-Mock: 1"
   ```
4. **Rate Limiting:** Enforces an automated cooldown via `login_rate_limits`. Excessive requests receive `HTTP 429 Too Many Requests`.
5. **CLI Alternative:** If SSH/crontab is available on your server, run locally every 5 minutes:
   ```bash
   php /path/to/vaarsa/cron_dispatcher.php
   ```

---

## 3. Post-Deployment Verification Checklist

- [ ] **HTTPS Redirection:** Verify that visiting `http://your-domain` in production immediately issues a `301 Moved Permanently` to `https://your-domain`.
- [ ] **Cookie Security Flags:** In browser DevTools ➔ Application ➔ Cookies, confirm that the session cookie contains `Secure`, `HttpOnly`, and `SameSite=Lax`.
- [ ] **Clean URL Rewriting:** Confirm `/shop`, `/cart`, `/checkout`, `/welcome`, and `/admin` load without `.php` extensions.
- [ ] **Cron Dispatcher Endpoint:**
  - `GET /cron_dispatcher.php` returns `405 Method Not Allowed`.
  - `POST /cron_dispatcher.php` without token returns `403 Forbidden`.
  - `POST /cron_dispatcher.php` with incorrect token returns `403 Forbidden`.
- [ ] **Database Persistence:** Create a test customer account, restart/redeploy the application service, and verify the account still exists.
- [ ] **Printable Documents:** Verify that PDF order receipts generate properly from the customer dashboard.
