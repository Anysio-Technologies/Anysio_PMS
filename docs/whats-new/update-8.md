# Update 8: Trial Balance, maintenance invoice format, renewed agreement deposits and the Lease Activity chart

Changes made after Update 7. Not on the server yet.

**Title:** Trial Balance, maintenance invoice format, renewed agreement deposits and the Lease Activity chart
**Summary:** A new Trial Balance page shows the money of each day, account by account, so you can check it. Maintenance invoices can have their own format. The agreement of a renewed lease now shows the deposit already collected on the earlier terms, and the Lease Activity chart shows again on the dashboard. Reminders after sign-in open one at a time and wait in the new Reminders button.

**Show to**: "System Admin" is the platform super admin; "Management User" means agent and owner admins and their staff.

---

### 1. Renewed agreements show the deposit already collected
- **Category:** Lease
- **Type:** Fixed
- **Page or module:** View Agreement (renewed leases)
- **Show to:** Management User, Tenant
- **Details:** The agreement of a renewed lease printed **Not recorded** for **Security Deposit** when the deposit was collected on an earlier term. It now prints the deposit brought forward from the earlier terms, plus any deposit added on the new term. **Utilities Deposit** and **Total Deposit** follow the same rule.
- **Before picture:** images/update-8/renewed-agreement-deposit-before.png
- **After picture:** images/update-8/renewed-agreement-deposit-after.png

### 2. The Lease Activity chart shows again
- **Category:** Dashboard
- **Type:** Fixed
- **Page or module:** Dashboard, Lease Activity
- **Show to:** Management User
- **Details:** The **Lease Activity** panel on the dashboard showed an empty space where the line chart should be. The chart now shows again, with one line each for **New**, **Renew**, **End** and **Check Out**. If your internet connection drops while the chart is loading, a short message tells you to refresh the page, and the totals under it still show.
- **Before picture:** images/update-8/lease-activity-chart-before.png
- **After picture:** images/update-8/lease-activity-chart-after.png

### 3. Maintenance invoices can have their own format
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Templates, and Create Invoice in Maintenance
- **Show to:** Management User
- **Details:** **Templates** has a new kind of document, **Maintenance Invoice**. Its **Standard layout** shows your logo and company details, the **Jalan** and **Unit**, a numbered table with quantity and unit price, a **Remark** box and **Prepared By**. Once you save one, every new maintenance invoice uses it. Until then, maintenance invoices keep using your normal invoice template. You can also type a **Remark on the invoice** when you create a maintenance invoice.
- **Before picture:** images/update-8/maintenance-invoice-before.png
- **After picture:** images/update-8/maintenance-invoice-after.png

### 4. Change the format of an invoice you already created
- **Category:** Invoice
- **Type:** New
- **Page or module:** Invoice preview (Invoices, leases, tenants, owners, properties and Maintenance)
- **Show to:** Management User
- **Details:** Open an invoice and choose another template under **Invoice Format**. The change is saved right away and the invoice shows in the new format. Only the format changes: the amounts, items, dates and status stay the same. You can choose from your own invoice templates, and a **Maintenance Invoice** template for maintenance invoices.
- **Before picture:** images/update-8/change-invoice-format-before.png
- **After picture:** images/update-8/change-invoice-format-after.png

### 5. Reminders after sign-in, one at a time
- **Category:** General
- **Type:** Design change
- **Page or module:** All pages after signing in
- **Show to:** Management User, Tenant, Owner
- **Details:** The reminders that open after you sign in (**Advance payment available**, **Turn on alerts**, **Install the app** and **Sign in with a passkey**) no longer open all together. One card opens at a time, a few seconds after the page opens, starting with the most important. Click **Later** or **X** to put it off: it is kept in the new **Reminders** button at the top of the page, which shows how many are left. Click **Reminders**, then **Open**, to bring a card back any time. A reminder leaves the list once it is done.
- **Before picture:** images/update-8/sign-in-reminders-before.png
- **After picture:** images/update-8/sign-in-reminders-after.png

### 6. Trial Balance to check the money of each day
- **Category:** Payment & Wallet
- **Type:** New
- **Page or module:** Billing, Trial Balance
- **Show to:** Management User
- **Details:** **Billing → Trial Balance** shows all the money of one day, account by account, with **Opening**, **Debit**, **Credit** and **Closing**. Click an account to see the invoices, receipts and refunds behind it. A check list points out payments with the same bank reference, payments entered on another day, voided invoices and payment proofs still waiting. Enter the cash and bank money you really received to see the difference, then click **Mark Day as Checked**. If a record of that day changes later, the page warns you. You can use your own account numbers under **Accounts**. Staff see the page when **Trial Balance** is turned on in their role.
- **Before picture:** images/update-8/trial-balance-before.png
- **After picture:** images/update-8/trial-balance-after.png

### 7. Check the maintenance of any management user
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Maintenance
- **Show to:** System Admin
- **Details:** The Maintenance page has a new **Select Management User** box. Choose an agent or owner admin to see their maintenance jobs, search them, open **Maintenance Details** and see their **Maintenance History**. Another account's jobs are view only: creating, assigning, completing and invoicing stay with that account. Choose **My own account** to go back.
- **Before picture:** images/update-8/maintenance-management-user-before.png
- **After picture:** images/update-8/maintenance-management-user-after.png
