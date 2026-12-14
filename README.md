<div align="center">
  <img src="assets/images/medicare-readme-hero.svg" alt="Illustration of the MediCare pharmacy dashboard" width="100%">
  <h1>MediCare</h1>
  <p><strong>Smart Pharmacy Management &amp; Patient Assistance System</strong></p>
  <p>A responsive pharmacy operations platform built with Core PHP and MySQL for a BS Software Engineering semester project.</p>
  <p>
    <img src="https://img.shields.io/badge/PHP-8.1%2B-5575b9?logo=php&logoColor=white" alt="PHP 8.1 or later">
    <img src="https://img.shields.io/badge/Database-MySQL%20%7C%20MariaDB-5575b9?logo=mysql&logoColor=white" alt="MySQL or MariaDB">
    <img src="https://img.shields.io/badge/Platform-XAMPP-5575b9?logo=apachefriends&logoColor=white" alt="XAMPP">
    <img src="https://img.shields.io/badge/UI-Bootstrap%205-5575b9?logo=bootstrap&logoColor=white" alt="Bootstrap 5">
  </p>
</div>

## Overview

MediCare brings day-to-day pharmacy operations into one web application. Authorized staff can manage medicines and batches, receive stock, process sales, maintain patient records, and review operational reports.

The application is intended for pharmacy administration workflows. It does **not** diagnose conditions or recommend treatment.

> **Prescription module:** Prescription screens and downloads are currently disabled. Existing database records and stored files are retained unchanged.

## Features

- **Role-based access:** administrator and pharmacist accounts, protected pages, and administrator-managed users.
- **Dashboard:** operational summaries, sales visualizations, recent activity, and low-stock and expiry indicators.
- **Medicine catalog:** medicine details, categories, manufacturers, search, active status, and reorder levels.
- **Batch inventory:** expiry-aware batches, stock movement history, stock adjustments, and FEFO selection (first-expiring, first-out).
- **Purchasing and suppliers:** supplier records, purchases, receiving, and batch-level stock entry.
- **Point of sale:** searchable medicine selection, cart, payment recording, invoices, and printable receipts.
- **Sales and refunds:** sales history and cancellation/refund workflows that restore stock to the sold batch.
- **Patient records:** maintain patient details and review relevant purchase history with authorized access.
- **Reports and notifications:** sales, inventory, expiry, and low-stock views with actionable alerts.
- **Administration and traceability:** pharmacy settings, account profiles, and audit logs.
- **Responsive interface:** desktop and mobile layouts, with an optional Glassy Dashboard V2 theme.

## Technology

- PHP 8.1+ (Core PHP)
- MySQL 8.0+ or MariaDB 10.5+
- PDO with prepared statements
- Apache through XAMPP
- HTML5, CSS3, JavaScript
- Bootstrap 5, Font Awesome, and Chart.js

No PHP framework or Node.js runtime is required.

## Getting Started

### Requirements

- Windows with XAMPP (Apache and MySQL)
- PHP 8.1 or later
- MySQL 8.0 or MariaDB 10.5 or later
- A modern browser

### Installation

1. Clone the repository into your XAMPP `htdocs` directory:

   ```powershell
   cd C:\xampp\htdocs
   git clone https://github.com/Sibghatallah-7/MediCare.git
   ```

2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. For a fresh local database, open phpMyAdmin at `http://localhost/phpmyadmin`, select **Import**, and import [`database/medicare_pharmacy_db.sql`](database/medicare_pharmacy_db.sql). The script creates `medicare_pharmacy_db`; it does not drop an existing database.
4. Import [`database/report_system_migration.sql`](database/report_system_migration.sql) after the main schema to create the generated-reports table.
5. Configure the database connection. [`config/database.php`](config/database.php) reads `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` environment variables. Its default values are intended for a local XAMPP setup (`127.0.0.1`, `medicare_pharmacy_db`, `root`, and an empty password). Use environment variables or a private server-side configuration for any non-local environment.
6. Open `http://localhost/MediCare/` and select **Login**.

If you keep a different project folder name, use that folder name in the local URL. For an existing database, back it up and follow [`docs/SETUP.md`](docs/SETUP.md) and the applicable migration scripts in `database/` rather than re-importing the full schema.

### Local demonstration accounts

The SQL seed includes these accounts for local evaluation:

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@medicare.test` | `password` |
| Pharmacist | `pharmacist@medicare.test` | `password` |

These are **demo-only credentials**. Change or remove the seeded accounts before deploying or exposing an installation to other users. Public self-registration is disabled; administrators create staff accounts inside the application.

## Running Tests

Import the database and start MySQL before running the database-backed test script:

```powershell
php tests/run_tests.php
```

The checks cover database connectivity and selected stock, FEFO, account, and notification behavior. The script runs its database checks in a transaction and rolls them back. A successful result depends on a working local database with the demonstration data loaded.

## Project Structure

```text
admin/            Account, settings, users, and audit administration
assets/
  css/            Application, public-site, and Glassy V2 styles
  images/         README artwork and image assets
  js/             Application scripts
config/           Database connection configuration
database/         Schema, seed data, and migrations
docs/             Setup, user, requirements, and test documentation
includes/         Authentication, helpers, database, and shared layout
inventory/        Batch inventory and stock movement screens
medicines/        Medicine catalog and stock management
notifications/    Low-stock and expiry notifications
patients/         Patient records
prescriptions/    Disabled legacy routes; existing records/files are retained
purchases/        Supplier purchases and stock receiving
reports/          Sales and inventory reports
sales/            POS, invoices, history, and refund workflows
suppliers/        Supplier management
tests/            Database-backed regression checks
uploads/          Protected upload location (do not commit user files)
```

## Security and Data Handling

- Passwords are stored with PHP's `password_hash()` and checked with `password_verify()`.
- Protected operations use role checks and CSRF tokens; database queries use PDO prepared statements.
- Sale processing uses a database transaction and locks eligible batches before deducting stock.
- Expired batches are excluded from sale selection; eligible batches are selected using FEFO.
- Patient records and retained prescription files may contain sensitive information. Use synthetic data for demos, never commit real patient or prescription data, and secure the server-side upload directory.
- Never publish production credentials. The repository's `.gitignore` excludes environment files and uploaded files; check `git status` before every commit.

## Team Workflow

The project work is organized around these areas:

1. **Backend and database:** schema, connection, authentication, authorization, and core data operations.
2. **Business logic and integration:** inventory, purchases, POS, sales, reports, notifications, and regression testing.
3. **Frontend and UI/UX:** shared layout, dashboard, responsive styling, forms, and visual components.

For collaboration, create a focused feature branch and submit a pull request instead of editing the shared `main` branch directly:

```powershell
git checkout -b feature/short-description
```

## Documentation

| Guide | What it covers |
|---|---|
| [Installation and setup](docs/SETUP.md) | XAMPP setup, database import, configuration, first login, and troubleshooting |
| [Database guide](docs/DATABASE.md) | Tables, relationships, stock rules, imports, and safe migrations |
| [User manual](docs/USER_MANUAL.md) | Step-by-step workflows for medicines, purchases, POS, reports, and administration |
| [Software requirements specification](docs/SRS.md) | System scope, actors, functional requirements, and quality requirements |
| [Implemented use cases](docs/USE_CASES.md) | Typical user goals, prerequisites, flows, and exceptions |
| [Test plan](docs/TEST_PLAN.md) | Test setup, automated checks, and manual regression scenarios |

---

Developed as a collaborative BS Software Engineering 5th Semester Web Programming project.
