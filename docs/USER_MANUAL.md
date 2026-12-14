# MediCare User Manual

This guide walks staff through common MediCare tasks. A signed-in administrator or pharmacist can use the sidebar to move between the dashboard and the available pharmacy modules. Role restrictions are enforced by the server.

For installation and first-time database setup, start with the [Installation and Setup Guide](SETUP.md).

## Sign in

1. Open the project landing page and select **Login**.
2. Enter the email address and password assigned by the administrator.
3. Select **Sign in**. Use the eye button to reveal or hide the password while typing.

Public account registration is disabled. Ask an administrator to create or activate a staff account.

## Review the dashboard

Use the dashboard cards and charts for an at-a-glance view of pharmacy activity. Review low-stock, expiry, sales, and recent-transaction information, then open the related page from the navigation if further action is needed.

## Add a medicine

1. Open **Medicines** and select **Add Medicine**.
2. Enter the **Generic medicine name** and choose the matching **Category**. These are the required details.
3. The **Medicine code** is suggested automatically under **More details**. Keep the suggestion or replace it with a unique code used by your pharmacy.
4. Add a brand name if the medicine has one. If left blank, MediCare uses the generic name as the display name.
5. Open **More details** only if you need to enter manufacturer, strength, dosage form, unit, reorder level, notes, or stock adjustment information.
6. Select **Save Medicine**.

The initial catalog record does not receive sellable stock. Use **Replace Stock** or a purchase receiving workflow to record stock as a dated batch.

## Manage and receive stock

- In **Medicines**, use **Replace Stock** beside an active medicine to record supplier, purchase date, supplier batch number, expiry date, quantity, and prices.
- In **Purchases**, create a purchase, add its items, and receive it when the stock arrives.
- Use **Inventory** to review batches, expiry dates, and stock movements.
- The reorder level controls low-stock alerts; it does not itself add stock.
- Never sell expired stock. The Point of Sale selects eligible batches using FEFO.

## Complete a sale

1. Open **Point of Sale**.
2. Search for a medicine and add it to the cart.
3. Review quantities, prices, and totals. Associate a patient when required by the workflow.
4. Select the payment method and enter the amount paid.
5. Complete the sale. MediCare records the invoice and deducts eligible stock in a transaction.
6. Review the sale-completed message and print the invoice if needed.

## Review or cancel a sale

Open **Sales** to search the sales history and view invoice details. An authorized user can cancel an eligible completed sale using the provided action; the workflow restores the original batch quantities and records the stock movement.

## Patient records

Use **Patients** to maintain patient contact/profile records. Keep patient information private and enter only information needed for pharmacy operations.

Prescription screens and downloads are currently unavailable. Existing prescription records and stored files are retained and are not changed by this interface update.

## Reports and notifications

- Open **Reports** to select a report and review its period and filters before generating it.
- Open **Notifications** to review low-stock and expiry alerts. Follow the provided action link to the related medicine or inventory record.
- Report totals and gross profit depend on sale and batch cost data recorded at transaction time.

## Staff accounts and password changes

Administrators can create or deactivate staff accounts from **Users**. New passwords must contain at least 8 characters. When editing an existing user, leave the password field empty to keep the current password.

Use **My Account** to update the signed-in administrator's profile or password. A new password must be at least 8 characters and must differ from the current password.

## Safe operating practices

- Use the application only with your own authorized account.
- Review medicine, quantity, batch, and expiry details before saving or receiving stock.
- Correct inventory through the provided workflows so stock movements remain traceable.
- Do not upload real patient or prescription data to a demo installation or public repository.
