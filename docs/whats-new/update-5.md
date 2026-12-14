# Update 5: Owner invoices for maintenance

Changes made after Update 4. Not on the server yet.

**Title:** Owner invoices for maintenance
**Summary:** Maintenance paid by the owner now creates an owner invoice, and a completed job without an invoice can be invoiced later.

**Show to**: "System Admin" is the platform super admin; "Management User" means agent and owner admins and their staff.

---

### 1. Owner invoices for maintenance
- **Type:** New
- **Page or module:** Maintenance (Complete)
- **Show to:** Management User
- **Details:** When you complete a job and choose **Owner** under **Who Pays**, the window now shows the **Owner** and a **Charge Amount (RM)** that starts at the job's cost. Click **Confirm completed** to create an owner invoice for the property, unit or room, billed to its owner. It shows on **Maintenance Details** and the owner's page with **Record Payment** and **Void**, and the owner's wallet pays it when auto-pay is on. Enter 0 to not charge. If the place has no owner or belongs to your own account, no owner invoice can be created.
- **Before picture:** images/update-5/maintenance-owner-invoice-before.png
- **After picture:** images/update-5/maintenance-owner-invoice-after.png

### 2. Create an invoice for a completed job
- **Type:** New
- **Page or module:** Maintenance (list and Maintenance Details)
- **Show to:** Management User
- **Details:** A completed job that has no invoice now shows a **Create Invoice** button on **Maintenance Details** (and an icon in the list's **Actions** column). Choose **Who Pays** and the **Charge Amount** to bill the tenant or the owner, for example when the amount was left at 0 by mistake. After a void, the same button reads **Charge Again**.
- **Before picture:** images/update-5/maintenance-create-invoice-before.png
- **After picture:** images/update-5/maintenance-create-invoice-after.png
