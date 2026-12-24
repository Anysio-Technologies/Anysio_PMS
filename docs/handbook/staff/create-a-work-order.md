---
book: staff
slug: create-a-work-order
title: Create and follow a work order
area: Operations
sort_order: 410
status: published
summary: Record a repair, assign it to staff, mark it completed and look up past work.
sections:
  - find-a-work-order: admin.maintenance.work-orders.index
  - open-a-work-order: admin.maintenance.work-orders.show
  - edit-a-work-order: admin.maintenance.work-orders.edit
  - assign-staff: admin.maintenance.work-orders.assignment
  - mark-it-completed: admin.maintenance.work-orders.completion
  - maintenance-history: admin.maintenance.history.index, admin.maintenance.history
---

A work order tracks one repair or cleaning job from report to completion. Its status goes from **PENDING** to **MAINTAINING** to **COMPLETED**.

## Find a work order

1. In the top menu, open **Operations → Maintenance**.
2. Search by item, reference, property, or an outsider customer's name or phone, or filter by status.

Each row shows the work order number and item, the property, unit or room (or the customer, marked **Outsider**), the location, the **Source**, the **Assigned Staff**, the status and the date. The **Source** tells you where it came from:

- **Customer Service**: raised from a tenant's service request;
- **Checkout Refund**: added with **+ Add Charge** → **Maintenance** in the Check Out window. The tenant was charged when it was added, so completing it creates no new invoice;
- **Manual**: added by staff.

The icons on the right edit, assign or complete the work order.

## Add maintenance

1. Click **Add New Maintenance**.
2. In **Maintenance For**, choose who the job is for. It starts on **Managed Property**.
   - **Managed Property**: a property, unit or room you manage. **Select Property Type** and **Select Property** (and the unit or room if asked). A lease is not needed.
   - **Outsider**: someone whose place you do not manage asked you to do a job, for example fix a light bulb. Enter the **Customer Name**, **Customer Phone** (numbers only) and **Customer Address**.
3. Choose the **Item**, **Quantity** and **Price (RM)**. Items come from **Fee Types**. Click **Add Item** to add a new one if your role allows. The price fills in with the item's sale price when you pick the item; change it if this job costs more or less. The total (price × quantity) shows under the fields and is saved as the job's **Cost**.
4. Describe the problem in **Problem description**, and where it is in **Exact location (for example, bedroom ceiling)**.
5. Add **Evidence (optional)**: photos, videos or documents.
6. Click **Create Maintenance**. The work order starts as **PENDING**.

From a service request, use **Create Maintenance** in the conversation instead. You can reuse the tenant's files as evidence.

![The Create Maintenance window](add-maintenance.png)

## Open a work order

Click the item name. **Maintenance Details** shows the status and since when, the property, unit or room (or the **Outsider Customer** with their phone and address) and the location, the **Assigned Staff** and their phone, the **Reported Issue** with its evidence, and **Dates & Activity**: who did what and when.

The buttons at the top depend on the status: **Edit Maintenance**, **Assign Contractor** or **Change Contractor** while it is open, and **Complete** while it is **MAINTAINING**.

![The Maintenance Details page](work-order-details.png)

## Edit a work order

1. Click **Edit Maintenance**.
2. Change the **Quantity**, **Price (RM)**, **Problem description** or **Location details**. For an outsider job you can also change the **Customer Name**, **Customer Phone** and **Customer Address**. The place and item can't be changed, and a job can't be switched between **Managed Property** and **Outsider**.
3. Remove or add evidence files. Removals apply when you save; **Undo removal** keeps a file.
4. Click **Update Maintenance**.

A completed work order, or one whose conversation is closed, can't be edited.

## Assign staff

1. Click **Assign Contractor** (or **Change Contractor**).
2. Choose the **Staff** member. Each name shows the staff member's role in brackets, for example **Ahmad Faiz (Technician)**, so you can pick the right person for the job. External contractors are added as staff first. Click **Add New Staff** to add one here, if your role allows.
3. Click **Confirm Assignment**. The work order becomes **MAINTAINING**.

Only active staff can be chosen.

## Mark it completed

1. Click **Complete**.
2. Add evidence if you have it. For a work order from a service request, the evidence is shown to the tenant in the conversation.
3. Choose **Who Pays** for the job:
   - for a property, unit or room you manage, choose **Owner** or **Tenant**;
   - an **Outsider** job is always paid by the outsider, so it is filled in for you;
   - a job from a **Checkout Refund** is always paid by the tenant, who was already charged when it was added at check-out.
4. If the **Tenant** pays, check **Tenant's Lease** and the **Charge Amount (RM)**:
   - the lease is the one that was running on this property, unit or room (or the unit or property it is in) on the day the job was reported. If more than one was running, choose the lease that pays. If none was running, choose **Owner** instead;
   - the amount starts at the job's **Cost** (price × quantity, from the item's sale price). Change it if needed, or enter **0** to not charge.
5. If the **Owner** pays, check **Owner** and the **Charge Amount (RM)**:
   - the owner is the owner of the property, unit or room (a room with no owner of its own uses its unit's owner);
   - the amount starts at the job's **Cost**. Change it if needed, or enter **0** to not charge;
   - if the place has no owner recorded, or it belongs to your own account, there is no one to bill, so enter 0.
6. Click **Confirm completed**.

Completing a job only records who pays and how much. No invoice is created yet: the job shows **Not invoiced** in the Maintenance list until you create its invoice.

### Create one invoice for several jobs

Bill all the finished jobs of one tenant, or of one owner, on a single invoice:

1. In the Maintenance list, choose **Completed, not invoiced** in the status filter.
2. Tick the box in the **Actions** column of each job to bill. Jobs paid by someone else can't be ticked at the same time: one invoice bills one tenant lease, or the owner of one property, unit or room.
3. A bar appears above the list showing how many jobs are ticked, who pays and the total. It stays at the top of the screen while you scroll. Click **Clear** to start again.
4. Click **Create Invoice**, check the jobs and amounts, enter a **Remark on the invoice (optional)** such as "Deposit refund", then click **Create invoice**. If you leave the remark empty, the invoice prints the job numbers.

Maintenance invoices can have their own format. See [Manage document templates](handbook:staff/manage-agreement-templates).

The invoice has one line for each job, and each job records **Invoice created** under **Dates & Activity**. Creating invoices needs the **Complete** maintenance permission and the **Add Manual Invoice** permission; without them the boxes don't show.

If you billed the tenant, a **Maintenance** invoice is created on their lease for the total. Use **Record Payment** or **Void** on it straight from **Maintenance Details** (under **Invoice**) or from the Actions column of the Maintenance list. They work the same as on the lease page and need the **Record Payment** or **Void** invoice permission. If it is still unpaid when the tenant checks out, the checkout takes it from the deposit. If the tenant has already checked out, it is created as a post-refund adjustment and must be paid directly.

To see the invoice itself, click **Invoice** in the Actions column of the Maintenance list. It opens the invoice in a preview window, the same as on the lease page, where you can print it. After a payment is recorded, a **Receipt** button also shows (**Receipt 1**, **Receipt 2** and so on when the invoice was paid in parts). **Invoice** needs the **View Invoice** permission and **Receipt** needs the **View Receipt** permission.

If you billed the owner, a **Maintenance** owner invoice is created for that property, unit or room and billed to the owner. It shows on **Maintenance Details** and on the owner's page, with **Record Payment** and **Void**. If the owner has wallet credit and **Auto-pay Invoices from User Wallet** is on, the wallet pays it straight away.

### Invoice one job, or change who pays

A completed job with no invoice also shows a **Create Invoice** button on **Maintenance Details** (and a circular-arrow icon in the Actions column of the list). It opens **Who Pays** and **Charge Amount**, starting from what was chosen at completion. Use it to bill just this job, or to fix who pays or the amount (for example when it was left at 0). You can also enter a **Remark on the invoice (optional)**. Click **Create invoice** to bill the tenant or the owner. Outsider jobs and check-out jobs don't have this button.

### Fix a wrong charge

If the invoice was wrong (wrong amount, wrong tenant or a payment recorded by mistake), click **Void** on it first. Any money already paid on it goes to the payer's wallet (the tenant's or the owner's). A **Charge Again** button then shows on **Maintenance Details** (and a circular-arrow icon in the Actions column of the list). It opens the same **Who Pays**, **Tenant's Lease** or **Owner**, and **Charge Amount** fields as completing a job, starting from the voided charge. Click **Create invoice** to raise a new invoice. The voided invoice stays in the history, and the change is recorded under **Dates & Activity** as **Charged again**. When you record the payment on the new invoice, tick **Apply Wallet** to use the money from the voided one. You need the **Complete** maintenance permission.

In the Maintenance list, the **Source** column then shows who pays: the tenant and the charged lease, the owner of the place, or the outsider's name, with links. **Maintenance Details** shows **Who Pays**, the **Charge** and the **Invoice** with its status. In the Maintenance list, filter by **Completed, not invoiced** to find jobs still to bill, and by **Completed, not paid** to follow up unpaid jobs. If you void an invoice that billed several jobs, every job on it shows **Not invoiced** again.

A completed work order can't be reopened or edited.

## Maintenance history

Click **Maintenance History** on the Maintenance page to see all work orders with their activity and evidence. The property, unit and room pages have the same button, showing only that place.
