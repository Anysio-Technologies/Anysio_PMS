# Update 8: Maintenance invoice format, renewed agreement deposits and the Lease Activity chart

Changes made after Update 7. Not on the server yet.

**Title:** Maintenance invoice format, renewed agreement deposits and the Lease Activity chart
**Summary:** Maintenance invoices can have their own format. The agreement of a renewed lease now shows the deposit already collected on the earlier terms, and the Lease Activity chart shows again on the dashboard.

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
- **Details:** Open an invoice and choose another template under **Invoice Format**. The invoice shows in the new format right away, and **Save Format** keeps it. Only the format changes: the amounts, items, dates and status stay the same. You can choose from your own invoice templates, and a **Maintenance Invoice** template for maintenance invoices.
- **Before picture:** images/update-8/change-invoice-format-before.png
- **After picture:** images/update-8/change-invoice-format-after.png
