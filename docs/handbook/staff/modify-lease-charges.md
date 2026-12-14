---
book: staff
slug: modify-lease-charges
title: Modify a lease
area: Leases
sort_order: 306
status: published
summary: Correct the dates or agreement, add a missed deposit, change the rent or frequency, stop or remove a charge on the current term, with a reason.
---

Use **Modify Lease** to correct or change the current term: its dates, its agreement template and its charges, for example a deposit that was collected before you started using Anysio. Invoices already issued are never changed. To correct one, void it (see [Void an invoice](handbook:staff/void-an-invoice)).

You need the **Modify Lease** permission. The **Modify Lease** button shows on the right of **Back to Lease List** on the lease page, above **Lease Progression**, when the current term is selected.

## Open the window

1. Open **Leases** and click the lease, then click **Modify Lease** at the top right. Or, on the Leases list (or the leases on a tenant or room page), open **ACTIONS** on the lease's row and click **Modify Lease**: the same window opens without leaving the list.
2. **Lease Details** shows the dates and agreement. **Current Charges** lists every charge of the current term.

Nothing can be changed when the lease is cancelled, or when its check-out refund is past **Draft**. Once a lease is complete (checked out and the refund is paid), **Modify Lease** is no longer shown.

## Correct the start or end date

Change **Start Date** or **End Date** under **Lease Details**. This is for dates keyed in wrongly, so it is only allowed when:

- the term has no invoice that is not void (void them first, then they can be generated again with the right dates), and
- the agreement is not stamped yet.

The start date must be after the previous term ended. To extend a running lease use [Renew a lease](handbook:staff/renew-a-lease), and to end it early use [Check out a tenant](handbook:staff/check-out-a-tenant).

## Change the agreement

Choose another active agreement template under **Agreement**. This is only allowed before the stamping certificate is uploaded.

## Add a deposit collected before Anysio

1. Click **+ Add Deposit**.
2. Choose the deposit **Fee Type**, such as Security Deposit, and enter the **Amount (RM)**. Add a description if useful, such as the old receipt number.
3. Type the **Reason for Change**, then click **Save Changes**.

An invoice for the deposit is created today. If the tenant already paid it before you used Anysio, open that invoice and click **Record Payment**, choosing the **Payment Date** when the money was really received (see [Record a payment](handbook:staff/record-a-payment)). Once paid, the deposit is refunded at check-out like any other deposit.

## Change the rent or frequency

1. Under **Current Charges**, enter the new **Amount (RM)** or choose a new **Frequency** for the recurring charge.
2. If the charge was never invoiced, it is simply corrected.
3. If the charge already has invoices, enter **Effective From**. It must be the start of a billing period, for example the 15th when the rent is billed on the 15th. Periods from that date use the new amount and frequency, earlier periods keep the old ones.
4. Type the **Reason for Change** and click **Save Changes**.

The old charge ends the day before and a new charge starts on that date. The date cannot be a period that is already invoiced: void that invoice first, or choose a later date.

## Add a recurring or one-time charge

- **+ Add Recurring Charge**: choose the fee type, amount, **Frequency** and **Start Billing From**. Recurring invoices bill it from that date.
- **+ Add One-time Charge**: choose the fee type and amount. An invoice is created today.

## Stop or remove a charge

- **Stop this charge**: for a recurring charge, enter the date of the last billing period. Later periods are not billed.
- **Remove (never invoiced)**: only for a charge that is not on any invoice. A charge already on an invoice stays: void the invoice instead.

## Change history

Every save keeps who made it, when, the reason, and each change with its old and new value. Open **Change History** at the bottom of the window to see the last changes.
