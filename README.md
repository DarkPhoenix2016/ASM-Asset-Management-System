# Insurance-Ready Asset Management System (Print & Communication Shop)

A clean, production-ready **PHP 8.x + MySQL/MariaDB** web application tailored for medium-sized print and communication shops with walk-in counters. Built with modular vanilla PHP (PDO prepared statements), Bootstrap 5, dual insurance valuation math (Actual Cash Value & Replacement Cost), printable QR sticker labels, formatted Excel (`.xlsx`) & CSV exports, and one-click off-site backup archives.

---

## Features

- **Dual Insurance Valuation Engine**:
  - **Depreciated Value (ACV)** computed automatically using straight-line depreciation:
    `Annual Depreciation = (Purchase Price - Salvage Value) / Useful Life Years`
    `Current Depreciated Value = max(Salvage Value, Purchase Price - (Annual Depreciation * Years Elapsed))`
  - **Current Replacement Value** tracked alongside Purchase Price and ACV on every screen and report.
- **Dashboard**: KPI cards (Total Active Assets, Total Purchase Cost, Depreciated Value ACV, Replacement Value), category-wise insurance breakdown, shop-area exposure, and repair/warranty alerts.
- **Asset Register**: Search and filter by Category, Location, Status, and Purchase Date range with live filtered totals.
- **Asset Management**: Auto-suggested sequential asset codes (e.g., `HPM-0005`), live JS depreciation preview, and validated secure uploads for equipment photos (`JPG/PNG/WebP`) and scanned invoices/receipts (`PDF/JPG/PNG`).
- **Category & Location Manager**: Full CRUD for categories (code prefix + default useful life) and shop areas.
- **Printable Asset Labels**: Print-ready 2-column or 3-column sticker sheets with Asset Code, Name, Category, Serial Number, Location, and crisp SVG QR codes.
- **Insurance Excel (`.xlsx`) & CSV Export**:
  - Export either all assets or the currently filtered table.
  - **Sheet 1 (`Asset Register`)**: Formatted currency columns, styled headers, auto-sized columns, and dynamic `SUM` Grand Totals.
  - **Sheet 2 (`Category Summary`)**: Per-category counts and valuation totals for fast insurer review.
  - Native PHP `.csv` fallback included.
- **Off-Site Backup Center (Admin)**:
  - **SQL Database Backup (`.sql`)**: Pure-PHP PDO dump (works without `mysqldump` shell access).
  - **Complete Insurance Backup (`.zip`)**: Dated archive bundling the `.sql` dump, latest `.xlsx` & `.csv` registers, all `uploads/` photos & receipts, and a summary manifest ready for Google Drive or cloud upload.
- **Security**: Session authentication (`password_hash` / `password_verify`), first-login default password change prompt, CSRF protection on all POST forms, strict `htmlspecialchars` output escaping, role-based access control (`admin` / `staff`), and authenticated file serving (`public/file.php`).

---

## Project Structure

```text
asset-management-system/
├── config/
│   └── database.php          # PDO connection defaults (127.0.0.1:3306, root, "", printshop_assets)
├── includes/
│   ├── assets_repo.php       # Asset, category, location queries & code generator
│   ├── auth.php              # Session login, logout, and admin/staff guards
│   ├── backup.php            # Pure-PHP SQL dump & complete ZIP backup builder
│   ├── bootstrap.php         # App init, secure session, autoloader
│   ├── exporter.php          # PhpSpreadsheet 2-sheet .xlsx & native .csv exporter
│   ├── footer.php            # Shared page footer
│   ├── header.php            # Shared Bootstrap 5 navigation & alerts
│   ├── helpers.php           # Escaping, CSRF, flash messages, currency formatting, DB setup
│   ├── uploads.php           # Validated MIME/extension/size upload handler
│   ├── valuation.php         # Dual insurance valuation engine
│   └── zip_fallback.php      # Pure-PHP ZIP builder fallback if ext-zip is disabled
├── public/
│   ├── api/next_code.php     # JSON endpoint for next category asset code
│   ├── assets/css/app.css    # Custom dashboard & print label styles
│   ├── asset_delete.php      # POST-only admin delete handler
│   ├── asset_form.php        # Add / Edit asset form with live valuation preview
│   ├── asset_view.php        # Asset detail & depreciation breakdown view
│   ├── assets.php            # Searchable & filterable asset register
│   ├── backup.php            # Admin off-site backup & export center
│   ├── categories.php        # Category & location manager
│   ├── export.php            # .xlsx & .csv download endpoint
│   ├── file.php              # Authenticated upload file server
│   ├── index.php             # Valuation dashboard
│   ├── labels.php            # Printable QR sticker label sheet
│   ├── login.php             # Sign-in page
│   ├── logout.php            # POST sign-out handler
│   ├── profile.php           # Change password page
│   ├── settings.php          # Admin shop, insurance policy & user management
│   └── setup.php             # Web database initializer
├── sql/
│   └── schema.sql            # Schema + default categories, locations, admin & 8 sample assets
├── uploads/
│   ├── .htaccess             # Blocks direct web access & script execution
│   ├── photos/               # Uploaded equipment photos
│   └── receipts/             # Uploaded scanned invoices/receipts
├── composer.json
├── setup.php                 # CLI database initializer
└── README.md
```

---

## Local Setup Instructions

### 1. Prerequisites
- **PHP 8.0+** (e.g., XAMPP, Laragon, or WAMP) with extensions:
  - `pdo_mysql` (required)
  - `fileinfo` (required for upload MIME validation)
  - `zip` and `gd` (recommended/required for `phpoffice/phpspreadsheet` `.xlsx` generation — on XAMPP, uncomment `extension=gd` and `extension=zip` in `C:\xampp\php\php.ini` and restart Apache)
- **MySQL / MariaDB** running locally on `127.0.0.1:3306` with user `root` and an empty password (`""`).
- **Composer** (for `phpoffice/phpspreadsheet`).

### 2. Install Composer Dependencies
Run in the project root (`C:\xampp\htdocs\asset-management-system`):

```bash
composer install
```

*(If `php` is not in your Windows PATH on XAMPP, run with `C:\xampp\php\php.exe` and `composer.phar`.)*

### 3. Initialize the Database & Seed Sample Data
Choose **any one** of these three methods:

- **Option A — CLI Script (Recommended):**
  ```bash
  php setup.php
  ```
- **Option B — Browser Auto-Setup:**
  Start Apache & MySQL in XAMPP and visit `http://localhost/asset-management-system/setup.php` (or `http://localhost/ams/setup.php` if you rename the folder to `ams`), then click **Initialize Database & Seed Sample Data**.
- **Option C — Manual SQL Import:**
  Import `sql/schema.sql` using phpMyAdmin or MySQL CLI:
  ```bash
  mysql -h 127.0.0.1 -u root < sql/schema.sql
  ```

### 4. Launch the Application (Direct Folder — No Port Needed)

Start **Apache** and **MySQL** in the XAMPP Control Panel and open directly in your browser:

- **Current folder:** **http://localhost/asset-management-system/**
- **Shorter URL (`http://localhost/ams/`):** Simply rename `C:\xampp\htdocs\asset-management-system` to `C:\xampp\htdocs\ams` and open **http://localhost/ams/**

The root `.htaccess` routes all URLs directly into `public/` while blocking direct web access to `config/`, `includes/`, `sql/`, `uploads/`, and `vendor/`.

### 5. Default Login
- **Username:** `admin`
- **Password:** `admin123`

You will be prompted to change the default password on first login.

---

## Off-Site Cloud Backup Recommendation
At the end of every month (or whenever major equipment is purchased), sign in as `admin`, open **Backup & Export**, click **Download Complete Insurance Backup (.zip)**, and upload the dated `.zip` file to Google Drive, OneDrive, or Dropbox so your database, valuation spreadsheet, photos, and invoices remain safe off-site in case of fire, theft, or hardware loss.

---

## Git Branching Workflow & Auto-Update (`dev` → `main` → `release`)
- **Repository:** `https://github.com/DarkPhoenix2016/ASM-Asset-Management-System` (Public)
- **Branches:**
  1. `dev`: Active feature development and testing.
  2. `main`: Stable, verified integration branch merged from `dev`.
  3. `release`: Production branch monitored by the application's built-in auto-updater.
- **Safe Auto-Update:** When the app opens (or manually via **Settings → Release Auto-Updater**), it checks the latest commit on the `release` branch. Updates never touch `uploads/`, `config/database.php`, `vendor/`, or existing SQL records. If a release introduces database schema changes, the app automatically saves a pre-update SQL backup to `storage/backups/` and performs a non-destructive schema migration/restore.
