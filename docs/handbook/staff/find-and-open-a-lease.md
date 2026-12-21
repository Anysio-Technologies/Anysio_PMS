---
book: staff
slug: find-and-open-a-lease
title: Find and open a lease
area: Leases
sort_order: 302
status: published
summary: Search and filter leases, read their status, and use the lease page.
sections:
  - find-a-lease: admin.leases.index
  - open-a-lease: admin.leases.show
---

## Find a lease

1. In the top menu, open **Leases**.
2. Type a tenant, unit or property name in the search box and click **Search**.
3. For more, click **Filters**. You can filter by **Tenant**, **Owner**, **Pending Renewal**, **Property / Unit / Room**, **Jalan** (road number, when turned on in Settings), **Leaseable Name**, **Status** (**Current**, **Pending Action**, **End** or **Check Out**, the same as the status column), **Refund Status** (the refund stage of a checked-out lease, or **Not Started** when no refund was saved yet), **Stamping Status**, **Charges (RM)** and **Lease Duration**. Click **Apply Filters**, or **Reset** to clear them.
4. Click a column title, such as **Tenant**, **Duration** or **Status**, to sort by it.

Click a property, unit, room, owner or tenant name in the list to open that record.

## Read the status

| Status | Meaning |
|---|---|
| **CURRENT** | The lease is running |
| **PENDING ACTION** | The lease ends soon. Renew it or check the tenant out |
| **END** | The end date has passed and nothing was done yet |
| **CHECK OUT** | The tenant has checked out. The refund stage shows below it |
| **CANCELLED** | The lease was cancelled |

The **Stamping** column shows a **VIEW STAMPING** button when the stamping certificate is uploaded (it opens the certificate in a preview window), **Pending Stamping** when it is still needed, and **NO STAMPING NEEDED** for ended leases.

The **ACTIONS** menu on each row has the same actions as the lease page: **Upload Stamping**, **View Agreement**, **View Refund Statement**, **Renew Lease**, **Modify Lease**, **Check Out Lease** (or **Continue Refund**), **Undo Check Out** (while the refund is a draft or not started) and **Cancel Lease**. **Modify Lease** opens the Modify Lease window right there. A paid refund is opened with **View Refund Statement**. You only see the ones your role allows.

## Open a lease

Click the lease row. The lease page shows:

- **Lease Progression**: every term of this tenancy, newest first, with its dates and status. Click a term to show its details. The buttons above it are **RENEW LEASE**, **CHECK OUT**, **UNDO CHECK OUT** and **CANCEL LEASE**.
- **Lease Profile**: the place, with **VIEW AGREEMENT**, **VIEW STAMPING**, **VIEW REFUND STATEMENT** and **UPLOAD STAMPING**.
- **Financials & Term**: the **Term Type**, **Total Rent** and **Duration**.
- **Tenant Details**: the name, IC and the tenant's **Wallet Amount**. Click the name to open the tenant's page.
- **Owner & Compliance**: the owner and whether the lease is stamped. Click the owner's name to open the owner's page.
- **Property Address**.
- **Additional Charges Breakdown**: each lease charge with its amount and **Next Billing Date**.
- **Payment Overview**: the invoices of this lease. See [Invoices on a lease](handbook:staff/bill-a-lease).

Click **Back to Lease List** to return.

## Agreement

Click **VIEW AGREEMENT** to see the tenancy agreement filled in from the lease. You can print it from the preview.
