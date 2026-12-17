# Update 5: Owner invoices for maintenance

Changes made after Update 4. Not on the server yet.

**Title:** Owner invoices for maintenance
**Summary:** Maintenance can now be billed to the owner, and several finished jobs of the same tenant or owner can share one invoice.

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

### 3. One invoice for several maintenance jobs
- **Type:** Improved
- **Page or module:** Maintenance (list and Complete)
- **Show to:** Management User
- **Details:** **Confirm completed** now only saves **Who Pays** and the **Charge Amount**; the job shows **Not invoiced** in the list. To bill, choose **Completed, not invoiced** in the status filter and tick the box in the **Actions** column of each job of the same tenant lease (or the same owner's property, unit or room). A bar with the total and a **Create Invoice** button appears and stays at the top of the screen while you scroll; click **Create Invoice**. One invoice is created with one line per job. Jobs paid by someone else can't be ticked together. If you void that invoice, every job on it shows **Not invoiced** again. You can still invoice a single job with **Create Invoice** on the job.
- **Before picture:** images/update-5/maintenance-one-invoice-before.png
- **After picture:** images/update-5/maintenance-one-invoice-after.png
