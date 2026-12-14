# Implemented Use Cases

This document summarizes common staff goals and their expected outcomes. Role checks and input validation apply to every protected workflow.

## UC-01: Sign in

- **Primary actor:** Administrator or pharmacist
- **Precondition:** An active account exists.
- **Main flow:** The user opens Login, enters their assigned email and password, and submits the form.
- **Outcome:** Valid credentials create a protected session and open the dashboard.
- **Exceptions:** Invalid credentials or an inactive account do not grant access.

## UC-02: Add a medicine

- **Primary actor:** Administrator or pharmacist
- **Precondition:** At least one active category exists.
- **Main flow:** The user enters a generic name, chooses a category, optionally enters a brand, and saves.
- **Outcome:** A medicine record is created. A code is suggested automatically; if brand is blank, the generic name is used as the display name.
- **Exceptions:** Missing required values or a duplicate custom code is rejected with a message.

## UC-03: Receive stock

- **Primary actor:** Administrator or pharmacist
- **Precondition:** An active medicine and supplier exist.
- **Main flow:** The user records supplier, date, batch, expiry, quantity, and prices, then receives the stock.
- **Outcome:** A purchase record, batch quantity, and stock movement are recorded together.
- **Exceptions:** Invalid quantity, prices, supplier, expiry, or duplicate batch details prevent receiving.

## UC-04: Adjust catalog stock

- **Primary actor:** Administrator or pharmacist
- **Precondition:** The medicine has eligible batches for any adjustment that depends on existing stock.
- **Main flow:** The user edits available stock and saves.
- **Outcome:** Eligible quantities and signed stock movements are updated using FEFO; resolved low-stock alerts are cleared.
- **Exceptions:** Invalid quantities or an adjustment that cannot be satisfied from eligible batches is rejected.

## UC-05: Complete a point-of-sale transaction

- **Primary actor:** Administrator or pharmacist
- **Precondition:** At least one active medicine has an unexpired batch with positive quantity.
- **Main flow:** The user searches for medicines, builds a cart, enters payment details, and completes checkout.
- **Outcome:** The invoice and sale lines are recorded, selected stock is deducted atomically, and the invoice can be printed.
- **Exceptions:** Expired batches are excluded; insufficient quantity or a failed database operation prevents partial completion.

## UC-06: Cancel a completed sale

- **Primary actor:** Authorized staff
- **Precondition:** The sale is completed and its original batch records remain available.
- **Main flow:** The user selects the cancellation/refund action and confirms.
- **Outcome:** The sale status changes, original batch quantities are restored, and a stock movement is logged.
- **Exceptions:** Ineligible or already-cancelled sales are not processed again.

## UC-07: Review patient records

- **Primary actor:** Administrator or pharmacist
- **Precondition:** The user has permission to access patient records.
- **Main flow:** The user searches, creates, or updates a patient record.
- **Outcome:** The patient record is available to authorized staff.
- **Exceptions:** Unauthorized users cannot access patient information.

Prescription screens and download routes are disabled. Existing prescription records and stored files remain preserved outside this use case.

## UC-08: Review alerts and reports

- **Primary actor:** Administrator or pharmacist
- **Precondition:** Relevant stock, sales, and purchase data exists.
- **Main flow:** The user opens Notifications or Reports, reviews the period/filter, and selects an alert or report.
- **Outcome:** Current low-stock/expiry information or a report based on recorded transactions is displayed.
- **Exceptions:** Missing report setup or invalid filters produce an error rather than fabricated data.

## UC-09: Manage staff and settings

- **Primary actor:** Administrator
- **Precondition:** The administrator is signed in.
- **Main flow:** The administrator creates or edits staff accounts, updates settings, or reviews audit records.
- **Outcome:** Authorized updates are saved and important changes are logged.
- **Exceptions:** Invalid email, duplicate account details, invalid password length, or removal of the final active administrator is rejected.

See the [User Manual](USER_MANUAL.md) for step-by-step instructions and the [Test Plan](TEST_PLAN.md) for verification scenarios.
