---
book: management
slug: overview-invoices
title: Invoices overview
area: Billing
sort_order: 200
status: published
summary: Where invoices come from, how they are paid and corrected, and the settings behind them.
routes: admin.invoices.*, admin.fee-types.*
---

Every charge in Anysio is an invoice. Staff follow up balances and record payments; the settings decide what is created automatically.

## Where invoices come from

| Source | Billed to | How |
|---|---|---|
| Lease charges and deposits | Tenant | When the lease is created or renewed |
| Recurring rent and charges | Tenant | Automatically, or with **Auto Generate Invoice** on the lease |
| Manual invoice | Tenant | **Add Manual Invoice** on the lease |
| Water | Tenant, or the owner when the place has no lease | From meter readings in Utilities |
| Owner auto invoices | Owner | Monthly, from **Owner Auto Invoices**, or together with the water invoice when the charge is set to **Manual generate** |
| Late penalty and processing fee | Tenant | When a late payment, or a payment by certain methods, is recorded |

Step by step: [Invoices on a lease](handbook:staff/bill-a-lease), [Bill owners automatically](handbook:staff/bill-owners-automatically), [Generate water invoices](handbook:staff/generate-water-invoices).

## Payments and the wallet

- Each payment reduces the balance and creates a receipt. See [Record a payment](handbook:staff/record-a-payment).
- Tenants and owners each have a **wallet**. Overpayments and money from voided invoices go there.
- **Auto-pay Invoices from User Wallet** (Settings → Payment) uses wallet credit to pay new invoices, and after an overpayment pays older unpaid invoices on the same lease, oldest first. Money held for a refund is protected.
- **Pay Older Invoices First** (Settings → Invoice) picks, in the **Invoice Types Paid Oldest First** box, which invoice types are paid in date order (Rent, Deposit, One-time charges, Water bills, Manual invoices, Maintenance, Post-refund adjustments). A selected invoice cannot be paid while an older unpaid selected invoice on the same lease is still open; staff see "Earlier outstanding invoices must be settled first." Types not selected can be paid at any time. All are selected until you change it. For example, keep only **Rent** so rent is collected month by month while maintenance, deposit and water invoices are paid separately.

## Statement of account

Every property, unit and room with an owner has a statement: all charges billed to the owner and all payments, oldest first, with a running balance. Staff open it with **View Statement** in the **Invoices** card and can print it. It prints your company logo and address from your company profile. See [Find and check invoices](handbook:staff/find-an-invoice#statement-of-one-property-unit-or-room).

## Corrections

- **Void** cancels a wrong invoice; any amount paid goes back to the wallet. See [Void an invoice](handbook:staff/void-an-invoice).
- Utility invoices are corrected from the utility charge.
- Once a checkout refund is approved, the lease's invoices are locked until the approval is revoked.

## Settings that shape invoices

In **Settings**:

- **Payment → Late Payment Penalty**: grace period, amount, frequency, maximum, and which fee categories it applies to.
- **Payment → Processing Fee**: an extra charge for chosen payment methods.
- **Payment → Payment Collection & Wallet Policy**: wallet auto-pay.
- **Payment → Owner Auto Invoices**: the monthly charges for owners, their price (with a different price for some properties), and whether they are generated on a chosen day or added to the water invoice.
- **Invoice → Recurring Invoice Settings**: auto or manual recurring invoices.
- **Invoice → Due Date**: **Due Date Days**, used by every invoice. See below.
- **Invoice → Pay Older Invoices First**: which invoice types must be paid in date order.
- **Invoice → Statement of Account**: the **Statement Note** printed under every statement of a property, unit or room.
- **Fee Types**: what can be charged. See [Set up fee types](handbook:staff/set-up-fee-types).

## Due dates

Every invoice gets its due date from one setting: **Settings → Invoice → Due Date → Due Date Days**. If it has never been saved, it is 7 days. The days are counted from:

| Invoice | Counted from |
|---|---|
| Recurring rent and charges | The invoice period date |
| First invoices of a new lease | The lease start date |
| Manual invoice on a lease | Today, as the default; staff can change it in the form |
| Water bills | The day you generate them |
| Owner auto invoices | The day the invoice is generated |
| Water correction invoices | The day the correction is confirmed |
| Late payment penalty | The day the payment is recorded |
| Processing fee | The payment date (it is already paid) |

The setting of the account that manages the lease or place is used. Anysio subscription invoices do not use this setting.

The look of invoices and receipts comes from document templates. See [Manage document templates](handbook:staff/manage-agreement-templates).

## Permissions

The **Invoice** module has: tab, view invoice, view receipt, view payment proof, void, and record payment (with edit or remove penalty and processing fee). **Fee types** has: view, create, edit, change status, delete, and one permission per category.
