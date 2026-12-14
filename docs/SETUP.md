# Installation and Setup Guide

Use this guide to run MediCare locally with XAMPP. For database relationships and migration details, see the [Database Guide](DATABASE.md). For application workflows, see the [User Manual](USER_MANUAL.md).

## 1. Prerequisites

- Windows 10 or later
- XAMPP with Apache and MySQL/MariaDB
- PHP 8.1 or later with PDO MySQL enabled
- MySQL 8.0 or MariaDB 10.5 or later
- A modern browser

No Composer, Node.js, or PHP framework is required.

## 2. Get the project

Clone the public repository into XAMPP's `htdocs` directory:

```powershell
cd C:\xampp\htdocs
git clone https://github.com/Sibghatallah-7/MediCare.git
```

The default folder created by this command is `C:\xampp\htdocs\MediCare`. If you use another folder name or XAMPP installation path, adjust the commands and browser URL below.

## 3. Start XAMPP

1. Open the XAMPP Control Panel.
2. Start **Apache** and **MySQL**.
3. Confirm both show a running status.

## 4. Create the local database

For a fresh installation:

1. Open `http://localhost/phpmyadmin`.
2. Select **Import**.
3. Choose `database/medicare_pharmacy_db.sql` from the cloned project and run the import.
4. Import `database/report_system_migration.sql` as well. It creates the generated-reports table used by the report-document feature.
5. Confirm that `medicare_pharmacy_db` appears in phpMyAdmin.

The main SQL file creates the database and demonstration records. It contains no `DROP` statements, but it is intended for a fresh database. Do not re-import it over an installation with data; use the migration guidance in the [Database Guide](DATABASE.md) after making a backup.

### Optional command-line import

From **Command Prompt** (not PowerShell), you can import the scripts with XAMPP's MySQL client:

```bat
C:\xampp\mysql\bin\mysql.exe -u root < "C:\xampp\htdocs\MediCare\database\medicare_pharmacy_db.sql"
C:\xampp\mysql\bin\mysql.exe -u root medicare_pharmacy_db < "C:\xampp\htdocs\MediCare\database\report_system_migration.sql"
```

If your MySQL account uses a password, add `-p` and enter it when prompted. Never put a real password in a command that you save or share.

## 5. Configure the database connection

The application reads these environment variables in `config/database.php`:

| Variable | Local XAMPP default | Purpose |
|---|---|---|
| `DB_HOST` | `127.0.0.1` | MySQL server address |
| `DB_NAME` | `medicare_pharmacy_db` | Database name |
| `DB_USER` | `root` | MySQL username |
| `DB_PASS` | empty | MySQL password |

The defaults are for local development only. On a shared or production server, use a dedicated database account and configure credentials in the server environment or in a private, untracked configuration file. Do not commit credentials.

## 6. Open MediCare

Visit `http://localhost/MediCare/` and choose **Login**. If the project folder is named `Semester Project`, use `http://localhost/Semester%20Project/`.

The SQL seed provides demonstration accounts:

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@medicare.test` | `password` |
| Pharmacist | `pharmacist@medicare.test` | `password` |

These credentials are for local evaluation only. Change or remove the seeded accounts before exposing an installation to other users. Public self-registration is disabled; administrators create staff accounts through **Users**.

## 7. Verify the installation

1. Confirm the landing page opens and the Login link displays the sign-in form.
2. Sign in with a local demonstration account.
3. Check that the dashboard loads and the Medicines, Inventory, and Reports pages can retrieve data.
4. From the project root, run the regression script:

   ```powershell
   C:\xampp\php\php.exe tests\run_tests.php
   ```

The automated checks require MySQL to be running and the schema plus demonstration data to be imported. See the [Test Plan](TEST_PLAN.md) for additional manual checks.

## Existing MediCare database

Before upgrading an existing database:

1. Export a backup from phpMyAdmin or `mysqldump`.
2. Check which columns and tables already exist.
3. Apply only the migration that is appropriate for that database version.

`database/account_profile_migration.sql` is for older MediCare databases that do not yet have the `username`, `phone`, and `profile_picture` columns. It must only be run once. `database/report_system_migration.sql` uses `CREATE TABLE IF NOT EXISTS` and `INSERT IGNORE` for report setup. Do not run the account migration against the current schema, which already includes those columns.

## Troubleshooting

| Symptom | Check |
|---|---|
| Connection refused / SQLSTATE 2002 | Start MySQL in XAMPP and check that the configured host and port are correct. |
| Unknown database | Import the main SQL file and confirm the database name matches `DB_NAME`. |
| Access denied for MySQL user | Verify `DB_USER` and `DB_PASS`; do not change application authentication to work around database credentials. |
| Page not found | Confirm the project is under `htdocs`, Apache is running, and the URL uses the actual folder name. |
| Report document table missing | Import `database/report_system_migration.sql` after the main schema. |

## Security and privacy

Use synthetic patient data for demos. Never commit real patient information, prescription files, uploaded profile pictures, or production credentials. Review `git status` before committing and keep server upload directories protected.
