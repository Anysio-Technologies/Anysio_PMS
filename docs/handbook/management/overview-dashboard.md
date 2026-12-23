---
book: management
slug: overview-dashboard
title: Dashboard overview
area: Getting started
sort_order: 100
status: published
summary: How the dashboard decides what to list and count, and how to control who sees it.
routes: dashboard
---

The dashboard holds no data of its own. Each panel is a live view of another module, filtered to what needs attention today. This chapter explains the rules behind the panels. To work through them step by step, see [Use the dashboard](handbook:staff/use-the-dashboard).

## Rules behind each panel

| Panel | Module | Listed when | Leaves the list when |
|---|---|---|---|
| Leases Needing Attention | Leases | A current lease is flagged for renewal, or has ended | It is renewed, checked out or cancelled |
| Leases Not Yet Stamped | Leases | A current lease is New or Renew and has no stamping certificate | The certificate is uploaded, or the lease ends, is checked out or cancelled |
| Leases Pending Refund | Refunds | The lease's latest refund is Draft, Pending, Approved or Rejected | The refund reaches Processing, Paid or Cancelled |
| Ongoing Maintenance | Maintenance | A work order is Pending or Maintaining | It is completed |
| Overdue Invoices | Invoices | An invoice is fully unpaid and past its due date | It is paid, partly paid or voided |

Lists are sorted with the most urgent first: earliest end date, oldest start date, oldest work order, oldest due date. Staff can click a column heading to sort a list another way; clicking it a third time brings back this order. Each list keeps its own sort. A list with nothing in it shows one short line, such as **No overdue invoices found.**, instead of an empty table.

## How Lease Activity is counted

The chart covers the last 12 months, ending with the current month, unless a user picks a **Start Year** and **End Year** (January to December, up to 5 years). Each lease is counted once per event, in the month the event happened:

| Line | Counted when | Date used |
|---|---|---|
| New | A first lease (not a renewal) starts | Start date |
| Renew | A renewal term starts | Start date |
| End | A lease has status End: it ended and was not yet renewed or checked out | End date |
| Check Out | A tenant was checked out | Check-out date |

Cancelled leases are never counted. Once an ended lease is renewed or checked out it moves out of **End**, so past months can change as staff catch up. The chart only counts leases your account can see, and shows to roles with **Lease list**.

## When a lease is flagged for renewal

Anysio checks every lease once a day:

- A current lease is flagged **PENDING ACTIONS** when its end date falls within the **Pending Renewal Notice Period** in **Settings**. If none is set, 90 days is used.
- A lease becomes **END** once its end date has passed and it has not been renewed or checked out.

To give staff more warning before leases end, lengthen the notice period. See [Settings overview](handbook:management/overview-settings).

## What the dashboard does not show

- **Partly paid invoices.** An invoice with part of its balance paid is not in Overdue Invoices, even after its due date. Follow these up in **Billing → Invoices**.
- **Refunds being paid out.** A refund leaves Leases Pending Refund at Processing, before the money reaches the tenant. Follow it on the lease.
- **Cleaning.** Places marked Cleaning are counted in the occupancy **Total Count** but have no figure of their own. So the total can be more than Vacant, Occupied and Maintenance added together.

## How occupancy is counted

- **Units** and **Rooms** are counted by their own status.
- A **Property** has no status of its own. It is counted under a status when at least one of its units has that status, so one property can be counted as both Vacant and Occupied.
- An owner account counts the properties and units it owns. An agent account counts its own and those of the owners it manages.

## Control who sees what

Grant the dashboard under **Dashboard** in **Settings → Staff Role Permissions**:

| Permission | Gives |
|---|---|
| Tab | The dashboard page. Without it, the user starts on another page they can open. |
| Lease list | Lease Activity chart, Leases Needing Attention and Leases Not Yet Stamped |
| Pending refund list | Leases Pending Refund |
| Ongoing maintenance list | Ongoing Maintenance. The user also needs to be able to open and view Maintenance. |
| Invoice list | Overdue Invoices |
| Property analysis, Unit analysis, Room analysis | The Properties, Units and Rooms cards |

A panel permission only shows the list. The buttons in it follow each module's own permissions:

- **Renew**, **Check Out** and **Upload Stamping** follow the Leases permissions.
- **Record Payment** and **Void** follow the Invoice permissions.
- **Assign Contractor** and **Complete Maintenance** follow the Maintenance permissions.

For example, a staff member can see overdue invoices to chase tenants without being able to record payments.

The page adjusts to what a role can see. With both lists and cards, the lists take the left and the cards the right. With only lists, the lists use the full width. With only cards, the Properties, Units and Rooms cards sit side by side across the page.

## A new account

A new account sees a **Getting Started** box until it has at least one tenant, owner, property and agreement template. These are the minimum records needed to create a lease.

## Super admin tools

A super admin also sees **Run Seeders** and **Run Migrations** at the top of the dashboard. They change the database of the site you are signed in to, including production. Use them only when you are deploying an update. **Run Migrations** brings the database up to date, then reloads the Handbook chapters and the What's New updates from their files. Published What's New updates are never changed.

Related: [Invoices overview](handbook:management/overview-invoices), [Leases overview](handbook:management/overview-leases), [Service requests overview](handbook:management/overview-service-requests), [Maintenance overview](handbook:management/overview-maintenance), [Properties overview](handbook:management/overview-properties).
