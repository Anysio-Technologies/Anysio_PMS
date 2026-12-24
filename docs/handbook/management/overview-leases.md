---
book: management
slug: overview-leases
title: Leases overview
area: Leases
sort_order: 300
status: published
summary: The life of a lease, its statuses, the settings behind it and who can do what.
routes: admin.leases.*, admin.document-templates.*
---

A lease links a tenant to a property, unit or room for a period. It drives the invoices, the tenancy agreement and, at the end, the deposit refund.

## The life of a lease

1. **Create**: tenant, place, dates, agreement template and charges. See [Create a lease](handbook:staff/create-a-lease).
2. **Invoice**: the lease creates its first invoices. Recurring invoices follow the recurring invoice setting. See [Invoices on a lease](handbook:staff/bill-a-lease).
3. **Stamp**: upload the LHDN stamping certificate. See [Upload a stamping certificate](handbook:staff/upload-a-stamping-certificate).
4. **Renew**: a new term with deposits brought forward. See [Renew a lease](handbook:staff/renew-a-lease).
5. **Check out**: the lease ends and the refund is settled. See [Check out a tenant](handbook:staff/check-out-a-tenant).

To correct or change the current term (wrong dates or agreement before invoicing and stamping, a missed deposit, a rent or frequency change from a date, an extra or wrong charge), use **Modify Lease**. Invoices already issued are never changed, and every change needs a reason that is kept in the change history. See [Modify a lease](handbook:staff/modify-lease-charges).

A check-out made by mistake can be undone while its refund is a draft: the lease becomes current again and the draft refund is cancelled, with the reason kept. Anyone who can check out a lease can do this.

A lease that should never have started is cancelled instead. See [Cancel a lease](handbook:staff/cancel-a-lease).

## Statuses

| Status | How it is set |
|---|---|
| CURRENT | When the lease is created or renewed |
| PENDING ACTION | Automatically, a set number of days before the end date |
| END | Automatically, the day after the end date, if nobody renewed or checked out |
| CHECK OUT | When the checkout refund is first saved |
| CANCELLED | When the lease is cancelled |

## Refund stages

Draft → Pending → Approved → Refunded. Approval locks the lease's invoices so the settlement stays correct. Separate permissions control saving drafts, setting pending, approving, returning to draft, revoking approval and paying out, so one person can prepare and another approve.

## Settings that shape leases

In **Settings**:

- **Invoice → Recurring Invoice Settings**: **Auto** creates recurring invoices on schedule. Otherwise staff click **Auto Generate Invoice** on each lease. **Invoice → Due Date** sets the **Due Date Days** tenants have to pay.
- **Lease → Pending Renewal Settings**: how long before the end date a lease shows **PENDING ACTION**.
- **Lease → Agreement Fields**: choose the **Floors** and **Unit Types** that use **Use of Premises**, for example floor G for shop lots. A unit (or a room in it) uses it when it matches every list you filled in. Agreement templates that print Use of Premises are offered on Create Lease and Renew Lease only for those places, and the field shows when such a template is chosen. Choose an **Agreement Template** there to have it picked for you on Create Lease for those places (on Renew Lease the current lease's template is kept first); leave it empty to let staff choose. Leave Floors and Unit Types empty if no place uses it: the variable is then also hidden from the agreement template editor.
- **Payment → Late Payment Penalty** and **Processing Fee**: added when payments are recorded late or by certain methods.

Your package limits the number of active leases.

## Documents

Agreements, invoices, receipts, statements and refund statements come from document templates. Editing a template creates a new version; existing leases keep theirs. See [Manage document templates](handbook:staff/manage-agreement-templates).

## Permissions

The **Leases** module has: tab, show, lease controller (create), agreement template, upload stamping, view agreement, renew lease, check out lease (with its refund steps), cancel lease, auto generate invoice, add manual invoice and modify lease. **Document template** has: create, preview, print, edit and set active document.
