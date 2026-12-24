# Update 8: Unit statement, Trial Balance, maintenance invoice format, renewed agreement deposits and the Lease Activity chart

Changes made after Update 7. Not on the server yet.

**Title:** Unit statement, Trial Balance, maintenance invoice format, renewed agreement deposits and the Lease Activity chart
**Summary:** You can now download all the invoices of a period as PDF files in one zip. The invoice statement now shows the account of each unit with a running balance, and you can print it with your own template. A new Trial Balance page shows the money of each day, account by account, so you can check it. Maintenance invoices can have their own format. The agreement of a renewed lease now shows the deposit already collected on the earlier terms, and the Lease Activity chart shows again on the dashboard. Reminders after sign-in open one at a time and wait in the new Reminders button.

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

### 4. The invoice statement shows the account of each unit
- **Category:** Invoice
- **Type:** Improved
- **Page or module:** Invoices, View Statement, and the statement on a lease
- **Show to:** Management User
- **Details:** **View Statement** now reads like a statement of account: every charge and payment, oldest first, with **Debit**, **Credit** and a running **Balance**. On the Invoices page, choose a **Property / Unit / Room** to see only that account, then **Billed To** for only the owner or only the tenant. The statement shows the unit number and the name of its owner, and the printed copy adds the owner's contact number and the unit's address. **From** and **To** set the period, and **Balance B/F** shows what was unpaid before it. Voided invoices are no longer listed, and wallet movements are on the **Wallet** history of the tenant or owner.
- **Before picture:** images/update-8/unit-statement-before.png
- **After picture:** images/update-8/unit-statement-after.png

### 5. Print a statement with your own template
- **Category:** Invoice
- **Type:** New
- **Page or module:** Invoices, View Statement, and Templates
- **Show to:** Management User
- **Details:** Choose a unit in the statement and click **PRINT**. The statement opens in the same preview window as your invoices and receipts, where you choose the **Template** and print. **Standard Statement** is ready to use, and it is now in **Templates** like your other documents. Click the pencil to change it, for example to add your bank details or a note. Anysio fills in the unit, the owner or tenant, your company details and the balance. You can keep several statement templates and choose one each time you print.
- **Before picture:** images/update-8/statement-template-before.png
- **After picture:** images/update-8/statement-template-after.png

### 6. Change the format of an invoice you already created
- **Category:** Invoice
- **Type:** New
- **Page or module:** Invoice preview (Invoices, leases, tenants, owners, properties and Maintenance)
- **Show to:** Management User
- **Details:** Open an invoice and choose another template under **Invoice Format**. The change is saved right away and the invoice shows in the new format. Only the format changes: the amounts, items, dates and status stay the same. You can choose from your own invoice templates, and a **Maintenance Invoice** template for maintenance invoices.
- **Before picture:** images/update-8/change-invoice-format-before.png
- **After picture:** images/update-8/change-invoice-format-after.png

### 7. Reminders after sign-in, one at a time
- **Category:** General
- **Type:** Design change
- **Page or module:** All pages after signing in
- **Show to:** Management User, Tenant, Owner
- **Details:** The reminders that open after you sign in (**Advance payment available**, **Turn on alerts**, **Install the app** and **Sign in with a passkey**) no longer open all together. One card opens at a time, a few seconds after the page opens, starting with the most important. Click **Later** or **X** to put it off: it is kept in the new **Reminders** button at the top of the page, which shows how many are left. Click **Reminders**, then **Open**, to bring a card back any time. A reminder leaves the list once it is done.
- **Before picture:** images/update-8/sign-in-reminders-before.png
- **After picture:** images/update-8/sign-in-reminders-after.png

### 8. Trial Balance to check the money of each day
- **Category:** Payment & Wallet
- **Type:** New
- **Page or module:** Billing, Trial Balance
- **Show to:** Management User
- **Details:** **Billing → Trial Balance** shows all the money of one day, account by account, with **Opening**, **Debit**, **Credit** and **Closing**. Click an account to see the invoices, receipts and refunds behind it. A check list points out payments with the same bank reference, payments entered on another day, voided invoices and payment proofs still waiting. Enter the cash and bank money you really received to see the difference, then click **Mark Day as Checked**. If a record of that day changes later, the page warns you. You can use your own account numbers under **Accounts**. Staff see the page when **Trial Balance** is turned on in their role.
- **Before picture:** images/update-8/trial-balance-before.png
- **After picture:** images/update-8/trial-balance-after.png

### 9. Check the maintenance of any management user
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Maintenance
- **Show to:** System Admin
- **Details:** The Maintenance page has a new **Select Management User** box. Choose an agent or owner admin to see their maintenance jobs, search them, open **Maintenance Details** and see their **Maintenance History**. Another account's jobs are view only: creating, assigning, completing and invoicing stay with that account. Choose **My own account** to go back.
- **Before picture:** images/update-8/maintenance-management-user-before.png
- **After picture:** images/update-8/maintenance-management-user-after.png

### 10. Print all invoices in one download
- **Category:** Invoice
- **Type:** New
- **Page or module:** Invoices, Print All Invoices
- **Show to:** Management User
- **Details:** The Invoices page has a new **Print All Invoices** button. Choose the invoice dates and check the list. Click **X** beside an invoice you do not want to print, or **Put back** if you change your mind. **Download Zip** then saves one zip file with a PDF for each invoice, in the invoice's own format. Voided invoices are not included. You need the **view invoice** and **print** switches in your role.
- **Before picture:** images/update-8/print-all-invoices-before.png
- **After picture:** images/update-8/print-all-invoices-after.png
