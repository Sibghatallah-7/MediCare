# Test Plan

## 1. Purpose and scope

This plan describes how to verify MediCare's authentication, medicine catalog, inventory, purchases, point of sale, refunds, reports, and upload controls. It includes the existing automated regression script and manual checks for browser workflows.

## 2. Test environment

- XAMPP Apache and MySQL/MariaDB running
- PHP 8.1 or later with PDO MySQL enabled
- A fresh or disposable test database imported from `database/medicare_pharmacy_db.sql`
- `database/report_system_migration.sql` imported for report-document tests
- Local demonstration accounts only; never use real patient information

## 3. Automated regression checks

From the project root, run:

```powershell
C:\xampp\php\php.exe tests\run_tests.php
```

The script requires a working database and demonstration records. It exercises database connectivity, password verification, medicine CRUD, FEFO selection, stock adjustments, purchases, sale deductions, refund restoration, alert resolution, and related stock-movement records. Database test operations are performed in a transaction and rolled back. Treat the runner's output as the authoritative pass/fail count.

## 4. Manual regression matrix

| ID | Area | Steps | Expected result |
|---|---|---|---|
| M-01 | Login | Sign in with an active demo account, then try an incorrect password. | Valid credentials open the dashboard; invalid credentials are rejected. |
| M-02 | Authorization | Sign in as a pharmacist and request an administrator-only page directly. | The server denies access; hiding a link alone is not the security control. |
| M-03 | Medicine form | Add a medicine using generic name and category only. | A suggested code is saved, blank brand falls back to generic name, and optional details may be omitted. |
| M-04 | Medicine validation | Submit without a generic name or category. | The form explains which required information is missing; no incomplete medicine is created. |
| M-05 | Stock receiving | Receive a valid batch, then try invalid quantity and duplicate batch details. | Valid stock appears in inventory; invalid input is rejected without partial receiving. |
| M-06 | FEFO/POS | Sell a medicine with multiple eligible batches and one expired batch. | Expired stock is not sold; earliest eligible expiry is selected first. |
| M-07 | Insufficient stock | Request more units than available and complete checkout. | Sale is rejected and no batch quantity becomes negative. |
| M-08 | Refund | Cancel an eligible completed sale once, then attempt it again. | Original batch quantity is restored once and the second cancellation is denied. |
| M-09 | Password | Change a password using fewer than 8 characters, then use an 8-character password. | Short password is rejected server-side; an acceptable new password is saved. |
| M-10 | Reports/alerts | Review reports with valid date ranges and open low-stock/expiry alerts. | Values reflect recorded transactions and alert links lead to the relevant management page. |
| M-11 | Disabled prescription module | Request the legacy prescription page and download URL directly. | Both routes return 404; existing prescription records and files remain unchanged. |
| M-12 | Mobile layout | Open login and the main application at a narrow viewport. | Controls remain visible, usable, and free from horizontal overflow. |

## 5. Defect reporting

For each failure, record the page/action, user role, test data (synthetic only), expected result, actual result, and relevant error/log entry. Do not attach real patient records, credentials, or prescription files.

## 6. Related guides

- [Installation and Setup](SETUP.md)
- [Database Guide](DATABASE.md)
- [User Manual](USER_MANUAL.md)
