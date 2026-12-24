# Update 8: Unit statement, maintenance invoice format, renewed agreement deposits and the Lease Activity chart

Changes made after Update 7. Not on the server yet.

**Title:** Unit statement, maintenance invoice format, renewed agreement deposits and the Lease Activity chart
**Summary:** The invoice statement now shows the account of each unit with a running balance, and you can print it with your own template. Maintenance invoices can have their own format. The agreement of a renewed lease now shows the deposit already collected on the earlier terms, and the Lease Activity chart shows again on the dashboard.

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
- **Details:** **View Statement** now reads like a statement of account: every charge and payment, oldest first, with **Debit**, **Credit** and a running **Balance**. On the Invoices page, choose a **Property / Unit / Room** to see only that account, then **Billed To** for only the owner or only the tenant. **From** and **To** set the period, and **Balance B/F** shows what was unpaid before it. Voided invoices are no longer listed, and wallet movements are on the **Wallet** history of the tenant or owner.
- **Before picture:** images/update-8/unit-statement-before.png
- **After picture:** images/update-8/unit-statement-after.png

### 5. Print a statement with your own template
- **Category:** Invoice
- **Type:** New
- **Page or module:** Invoices, View Statement, and Templates
- **Show to:** Management User
- **Details:** Choose a unit in the statement, click **PRINT**, then choose the **Template**. **Standard Statement** is ready to use. To add your bank details or a note, open **Templates**, click **Create New Template** and choose **Statement**. You can keep several statement templates and choose one each time you print.
- **Before picture:** images/update-8/statement-template-before.png
- **After picture:** images/update-8/statement-template-after.png

### 6. Void an invoice with a wrong payment
- **Category:** Invoice
- **Type:** Fixed
- **Page or module:** Void Invoice
- **Show to:** Management User
- **Details:** When a payment was recorded wrongly, voiding the invoice put the full recorded amount in the wallet, even if less was really paid. The **Void Invoice** box now has a **Wrong payment received** tick box. Tick it and enter the **Actual Amount Received**, and only that amount goes to the wallet. The wallet history shows a **Wallet Correction** line with both amounts. If the extra money was already used from the wallet, the invoice is not voided and a message tells you what to do.
- **Before picture:** images/update-8/void-wrong-payment-before.png
- **After picture:** images/update-8/void-wrong-payment-after.png

### 7. Change the format of an invoice you already created
- **Category:** Invoice
- **Type:** New
- **Page or module:** Invoice preview (Invoices, leases, tenants, owners, properties and Maintenance)
- **Show to:** Management User
- **Details:** Open an invoice and choose another template under **Invoice Format**. The change is saved right away and the invoice shows in the new format. Only the format changes: the amounts, items, dates and status stay the same. You can choose from your own invoice templates, and a **Maintenance Invoice** template for maintenance invoices.
- **Before picture:** images/update-8/change-invoice-format-before.png
- **After picture:** images/update-8/change-invoice-format-after.png
