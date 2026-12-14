# Database Guide

This guide describes the MediCare MySQL schema, how application records relate, and how to import or upgrade the database safely. For a fresh install, follow the [Installation and Setup Guide](SETUP.md).

## Database overview

- **Database:** `medicare_pharmacy_db`
- **Engine:** InnoDB
- **Character set:** `utf8mb4`
- **Access layer:** PDO with prepared statements
- **Primary schema and demonstration data:** `database/medicare_pharmacy_db.sql`
- **Additional report table:** `database/report_system_migration.sql`

## Main tables

| Table | Purpose |
|---|---|
| `users` | Staff identity, account status, role, and password hash |
| `categories`, `manufacturers` | Medicine catalog classifications |
| `medicines` | Medicine code, brand/generic names, unit, and reorder threshold |
| `medicine_batches` | Per-batch expiry, available quantity, and unit costs/prices |
| `suppliers` | Supplier contact and active status |
| `purchases`, `purchase_items` | Supplier orders and received purchase lines |
| `patients` | Patient contact/profile records |
| `sales`, `sale_items` | Completed invoices and the exact batch/cost used per sale line |
| `stock_movements` | Signed, attributable records of stock changes |
| `prescriptions` | Retained legacy prescription metadata and file references; the application screens and downloads are disabled |
| `notifications` | Low-stock and expiry-related alerts |
| `audit_logs` | Important actions and their user/time context |
| `settings` | Pharmacy and application settings |
| `generated_reports` | Report-document metadata; created by the report migration |

## Relationships at a glance

- A category can classify many medicines; a manufacturer can be associated with many medicines.
- A medicine can have many inventory batches. Each batch belongs to one medicine.
- A supplier can have many purchases. Each purchase contains purchase items linked to medicines.
- A received purchase creates or updates the corresponding batch and records stock movements.
- A sale can contain multiple sale items. Each item records the exact medicine batch and purchase cost used.
- Users are referenced by audit events and stock operations. Patient references on a sale may be absent when a walk-in sale is recorded.

Foreign keys, unique constraints, and indexes are defined in the schema to protect relationships and support common lookups.

## Inventory and transaction rules

1. Sale selection uses only positive-quantity batches whose expiry date is later than today.
2. Eligible batches are allocated by FEFO: the earliest expiry date is used first.
3. Sales lock selected batch rows and deduct stock within a database transaction.
4. Invalid or incomplete sales roll back instead of leaving partial stock changes.
5. A valid cancellation/refund restores quantities to the original sold batches.
6. Stock changes are recorded in `stock_movements`; historical purchases and sales should not be deleted to correct inventory.
7. Gross profit reporting uses each sold item's stored batch purchase cost.

## Fresh database import

1. Start MySQL in XAMPP.
2. Import `database/medicare_pharmacy_db.sql` into phpMyAdmin. The script creates and selects `medicare_pharmacy_db`.
3. Import `database/report_system_migration.sql` after the main schema.
4. Confirm the expected tables exist and the application connection settings in `config/database.php` match the local MySQL server.

The main schema file does not drop tables, but it is not an upgrade script and is not intended to be rerun over an existing populated database.

## Existing database upgrades

Back up the database before applying any migration. Inspect its schema first and apply only the migration that matches its current state:

- `account_profile_migration.sql` adds the username, phone, and profile-picture columns for older MediCare databases. Run it once only when those columns are absent.
- `report_system_migration.sql` creates the generated-report table and inserts default report settings. It is designed to be safe to run after the schema.

Do not run `account_profile_migration.sql` on the current schema, because those profile columns are already present.

## Data handling

- Use `DECIMAL` values for prices and monetary totals.
- Use date columns for purchase and expiry dates.
- Use inactive status instead of deleting catalog or staff records with related transaction history.
- Never store a plain-text password; the application stores password hashes.
- Do not commit patient data, prescription files, uploaded images, or production credentials.
- Prescription records and stored files are preserved when the UI is disabled. Do not delete the table or upload directory unless a separately approved data-retention plan requires it.

For connection values and exact XAMPP import steps, see [Installation and Setup](SETUP.md).
