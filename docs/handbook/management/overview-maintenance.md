---
book: management
slug: overview-maintenance
title: Maintenance overview
area: Operations
sort_order: 410
status: published
summary: Where work orders come from, their stages, and who can create, assign and complete them.
routes: admin.maintenance.work-orders.*, admin.maintenance.history.*, admin.maintenance.history
---

Maintenance tracks repair and cleaning work as work orders, from report to completion, with evidence at each end.

Step by step: [Create and follow a work order](handbook:staff/create-a-work-order).

## Where work orders come from

| Source | How |
|---|---|
| Service request | Staff click **Create Maintenance** in the tenant's conversation. One work order per conversation |
| Checkout refund | Staff click **+ Add Charge** and choose **Maintenance** in the Check Out window. The job's total is invoiced to the tenant at once and taken from the deposit. Older jobs were made from deduction items when the refund was paid out |
| Manual | Staff add one for any property, unit or room, with or without a lease |
| Manual, Outsider | Staff add one for someone whose place you do not manage, for example a neighbour who asks you to fix a light bulb. It records the customer's name, phone and address instead of a property |

Outsider jobs belong to your account like any other work order: only your account sees them, and they are assigned and completed the same way. They do not change any property, unit or room's status and do not show in a property's own **Maintenance History**.

## Stages

| Status | Meaning |
|---|---|
| PENDING | Recorded, nobody assigned yet |
| MAINTAINING | Assigned to a staff member |
| COMPLETED | Done. Can't be reopened or edited |

When staff complete a job they record **Who Pays** and the **Charge Amount**: the **Owner** or the **Tenant** for a managed place, the **Outsider** for an outsider job, and the tenant for checkout refund jobs. Completing does not create the invoice. Staff later tick the finished jobs of one payer in the Maintenance list (filter **Completed, not invoiced**) and click **Create Invoice**, so one invoice bills several jobs, one line each. When the tenant pays, the **Maintenance** invoice is created on the tenant's lease (the lease that was running on that place on the day the job was reported). It is paid or voided like any invoice, and an unpaid one is taken from the deposit at checkout. When the owner pays, an owner invoice is created for the property, unit or room and billed to its owner (the unit owner for a room with no owner); the owner's wallet pays it when auto-pay is on. No owner invoice is created when the place has no owner or belongs to your own account. One invoice covers one tenant lease, or the owner of one property, unit or room. A single job can also be invoiced on its own with **Create Invoice** on the job; if an invoice was a mistake, void it (every job on it becomes not invoiced again) and use **Charge Again** or tick the jobs again. The voided invoice stays in the history. Outsider jobs are recorded only for now, with no invoice.

For a work order from a service request, the conversation's status follows these stages and the tenant sees the completion evidence.

## Contractors

Work is assigned to staff of your account. Add external contractors as staff so they can be assigned. Inactive staff can't be assigned. See [Staff overview](handbook:management/overview-staff).

## Items

Each work order names an **Item**, quantity and price from **Fee Types** (category Item). The price starts at the item's sale price and staff can change it per job. Price × quantity is saved as the job's **Cost**, and that is the starting Charge Amount when the tenant pays (staff can change it on completion). Keep the item list tidy so history can be compared. See [Set up fee types](handbook:staff/set-up-fee-types).

## History

**Maintenance History** shows past work for all places, or for one property, unit or room from its page. Use it to spot repeated problems.

## Check another account (System Admin)

The system admin sees a **Select Management User** box at the top of the Maintenance page. Choosing an agent or owner admin shows that account's jobs, details and **Maintenance History**. They are view only: creating, editing, assigning, completing and invoicing stay with the account itself. Choose **My own account** to go back. Management users and their staff don't see this box and only ever see their own account's jobs.

## Permissions

The **Maintenance** module has: tab, view, create, edit, assign and complete. Separate permissions let one person record work and another sign it off.

Related: [Service requests overview](handbook:management/overview-service-requests).
