# Software Requirements Specification

## 1. Purpose

MediCare is a web-based pharmacy operations system developed as a collaborative BS Software Engineering Web Programming project. This specification describes its intended users, functional scope, and quality requirements.

## 2. Scope

The system supports staff authentication, medicine and batch inventory, purchasing, suppliers, patient records, point-of-sale transactions, sales history, reports, notifications, settings, and audit history. Prescription screens and downloads are disabled; existing prescription data is retained.

MediCare supports pharmacy administration only. It does not diagnose patients, recommend treatment, or replace professional clinical judgment.

## 3. Users and permissions

- **Administrator:** manages staff accounts, settings, audit views, and pharmacy operations.
- **Pharmacist:** manages permitted pharmacy workflows, including catalog, stock, and sales.
- **Unauthenticated visitor:** can view the public landing and login pages; cannot access protected operations or self-register.

All protected actions must be authorized on the server, not only hidden in the interface.

## 4. Functional requirements

| ID | Requirement |
|---|---|
| FR-01 | The system shall authenticate active staff accounts and maintain protected sessions. |
| FR-02 | The system shall enforce administrator and pharmacist permissions for protected pages and actions. |
| FR-03 | Authorized staff shall be able to create, edit, search, and deactivate medicines and catalog classifications. |
| FR-04 | The system shall track multiple batches per medicine with expiry, quantity, purchase cost, and selling price. |
| FR-05 | The system shall prevent negative stock and exclude expired batches from sale allocation. |
| FR-06 | The system shall allocate sale quantities from eligible batches using FEFO. |
| FR-07 | The system shall create purchases, receive stock into batches, and record stock movements. |
| FR-08 | The system shall record suppliers and patient profiles with appropriate access controls. |
| FR-09 | The system shall complete a sale, deduct stock, and record the invoice atomically. |
| FR-10 | The system shall retain batch purchase cost on each sale line to support gross-profit reporting. |
| FR-11 | The system shall allow an authorized cancellation/refund workflow that restores stock to the original batches. |
| FR-12 | The system shall provide sales, inventory, expiry, and low-stock reports or notifications. |
| FR-13 | The system shall record important actions in audit history and provide administration settings. |
| FR-14 | The system shall require new or changed passwords to contain at least 8 characters. |

## 5. Business rules

1. Expired batches are not available for sale.
2. Stock may not become negative.
3. Eligible batches are selected by earliest expiry date first.
4. Stock deduction and sale creation must succeed or roll back together.
5. Refunds restore quantities to the batch originally sold.
6. Transaction history is retained; catalog records with history are deactivated rather than permanently deleted.
7. Gross profit uses the actual purchase cost captured for the sold batch.

## 6. Non-functional requirements

- **Platform:** Core PHP 8.1+, MySQL 8.0 or MariaDB 10.5+, and Apache/XAMPP.
- **Data access:** PDO prepared statements, InnoDB foreign keys, and transactional updates for stock-changing workflows.
- **Security:** password hashing, CSRF validation, output escaping, role checks, and upload validation.
- **Usability:** clear labels, helpful validation, responsive layouts, and consistent navigation.
- **Maintainability:** modular PHP pages, shared helpers/layout, documented SQL, and regression tests.
- **Privacy:** patient data and retained legacy prescription data must be protected and must not be used as public demo data.

## 7. Constraints and assumptions

- The application is designed for a locally hosted semester-project environment.
- Database credentials are configured by the operator and are not production secrets in source control.
- Reports depend on complete and accurate purchase, batch, and sale records.
- Prescription screens and downloads are disabled. Existing prescription records/files remain stored and are not deleted by disabling the feature.

For implemented workflows, see [Implemented Use Cases](USE_CASES.md). For setup instructions, see [Installation and Setup](SETUP.md).
