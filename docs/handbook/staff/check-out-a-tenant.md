---
book: staff
slug: check-out-a-tenant
title: Check out a tenant
area: Leases
sort_order: 320
status: published
summary: End a lease and settle the deposit refund.
---

Checking out ends the lease and settles the deposit refund. The refund moves through **Draft**, **Pending**, **Approved** and **Refunded**. Each step may need a different role.

## Start the checkout

1. Open **Leases** and click the lease.
2. Under **Lease Progression**, click **CHECK OUT**. If a refund was already started, the button reads **CONTINUE REFUND**. Once the refund is paid, the button is hidden: open the statement with **VIEW REFUND STATEMENT** at the top of the lease page.
3. Enter the **Check Out Date**.
4. Choose the **Refund Agreement Template**. Click **Preview Refund Template** to check it.

![The Check Out Lease window with the refund workflow and settlement items](checkout-form.png)

## Check the settlement

The **Refund Settlement Items** show:

- **Total Deposit Collected**;
- the **Wallet Balance to Refund**, if the tenant has wallet credit;
- **Auto-Detected Unpaid Invoices**, which are deducted (maintenance and deduction invoices are listed in their own sections instead);
- **Maintenance Jobs** you add with **+ Add Charge** → **Maintenance**, for repairs or cleaning. Each job shows its invoice, and an unpaid amount in red is deducted too;
- **Deductions** you add with **+ Add Charge** → **Deduction**, for charges that are not repair work, such as TNB, a water bill, a lost key or a notice fee. Each one shows its invoice, and an unpaid amount in red is deducted too;
- **Custom Deductions & Charges**, only on refunds started before deductions became invoices.

The **Nett Refund Amount** is the deposit and wallet balance less all deductions.

## Add a charge

Click **+ Add Charge** while the refund is a draft. In **Charge For**, choose:

- **Maintenance** for damage or cleaning found at check-out. A work order is created.
- **Deduction** for any other charge, such as the last TNB or water bill, a lost key or a notice fee.

Either way the tenant is invoiced at once and the amount is taken from the deposit. Maintenance uses **Item** fee types (click **Add Item** for a new one). Deductions use **Invoice** fee types, the same list as **Add Manual Invoice** (click **Add Fee Type** for a new one).

### Damage found at check-out

1. Click **+ Add Charge** and choose **Maintenance**.
2. Choose the **Item**, the **Quantity** and the **Price (RM)**. The price starts at the item's sale price. Enter the **Problem description** and, if you like, the **Exact location** and a **Remark on the invoice**.
3. Click **Add and Charge Tenant**.

The work order is created for the lease's room, unit or property, and its total is invoiced to the tenant at once. The job and its invoice are listed under **Maintenance Jobs**. An unpaid amount shows in red, is counted in Total Deductions and is taken from the deposit. Click its number to open it. Assign, add photos and complete the job later in **Maintenance**. You don't need to wait for the repair before paying out the refund. See [Create a work order](handbook:staff/create-a-work-order).

Charging the tenant needs the **Add Manual Invoice** permission. Without it, enter a price of 0. Jobs can't be added once the refund is **Pending** or later: click **Return to Draft** first.

### Other charges (TNB, water, lost key)

1. Click **+ Add Charge** and choose **Deduction**.
2. Choose the **Fee Type** and enter the **Amount (RM)**, such as the last TNB bill. Add a **Note on the invoice** if you like, such as the bill period.
3. Click **Add and Charge Tenant**.

An invoice is created for the tenant at once and listed under **Deductions**. An unpaid amount shows in red, is counted in Total Deductions and is taken from the deposit. The invoice also shows on the lease's invoices, so it is part of your income records.

To void any invoice in the settlement (an unpaid invoice, a maintenance job's invoice or a deduction), click the **x** beside it, enter the **Reason for Voiding** and click **Confirm Void**. The invoice is voided and no longer taken from the deposit; anything already paid on it goes back to the tenant's wallet. If the payment was recorded wrongly, tick **Wrong payment received** and enter the **Actual Amount Received** (see [Void an invoice](handbook:staff/void-an-invoice)). Voiding a deduction needs the deduction permissions or **Void Invoice**; voiding any other invoice needs **Void Invoice**. The **x** only shows while the refund is a draft.

Adding or removing deductions needs both the **Add Deduction Item** and **Add Manual Invoice** permissions.

Deductions can only be changed while the refund is a draft. Final charges after checkout are added with **Add Manual Invoice** while the refund is a draft. See [Invoices on a lease](handbook:staff/bill-a-lease).

## Move the refund forward

1. **Save as Draft** while you are still working on it.
2. **Confirm & Set as Pending** when it is ready for approval.
3. The approver clicks **Approve Refund**, or **Return to Draft** with a reason.
4. After approval, invoices on this lease can't be added or voided. **Revoke Approval** (with a reason) reopens it.
5. Pay the tenant from your bank. Then choose the **Refund Bank Account**, enter the **Payment Reference** and click **Proceed to Refund**.

When the refund is complete the window shows **Refund Completed**. Check-out does not create work orders. Raise repairs in **Maintenance** as described above.

Recording the refund in Anysio does not transfer the money. Make the bank transfer yourself.

## Undo a check-out

Use this when a lease was checked out by mistake, for example when you meant to renew it. Opening the Check Out window changes nothing: the lease becomes **CHECK OUT** only when the refund is saved as a draft or set as pending.

1. Open the lease and click **UNDO CHECK OUT** under **Lease Progression**. You can also use **ACTIONS → Undo Check Out** on the Leases list.
2. Read what will happen, enter the **Reason** and click **Undo Check Out**.

The lease goes back to **CURRENT** (or **END** if its end date has passed) with the same dates and charges, and you can renew it as usual. The draft refund is cancelled and kept in the records with your reason.

- The button shows only while the refund is a draft or not started. If the refund is pending, use **Return to Draft** first; if it is approved, use **Revoke Approval** first. A paid refund can't be undone.
- Maintenance and deduction charges you added stay invoiced to the tenant. The window lists them. Void any that are wrong. See [Invoices on a lease](handbook:staff/bill-a-lease).
- Automatic recurring invoices are not created while a lease is checked out. If a billing date passed in that time, check the lease's invoices for a missing one.
- It can't be undone if the place already has another current lease, or if your package has no lease left.

It needs the same permission as **CHECK OUT**.

## Refund statement

Click **VIEW REFUND STATEMENT** on the lease to see or print the settlement for the tenant.
