---
book: staff
slug: check-a-water-charge
title: Check and adjust a water charge
area: Billing
sort_order: 232
status: published
summary: See how a water charge was calculated, split a shared meter, adjust or correct it.
sections:
  - open-the-charge: admin.utilities.charges.show
  - reading-history: admin.utilities.history
---

## Open the charge

On **Water Reading Entry**, the Utilities list or **Reading History**, click **Charge details** on a reading. **Water Charge Details** shows the place, meter, reading dates, previous and current reading, consumption, and how the amount was calculated with the tariff.

## Split a shared meter

A shared source meter must be split before it can be invoiced. Under **Allocate Shared Charge**:

1. Choose the **Allocation method**:
   - **Equal shares**: one share each.
   - **Occupant count × days**.
   - **Configured percentage**: must total 100%.
   - **Submeter consumption**: from each connected submeter reading.
   - **Authorized manual amounts**: must total the charge exactly.
2. Click **Use eligible leases** to fill in the leases for the period, or **Add lease** and **Add vacancy share** one by one. Set the **From** and **To** dates of each.
3. Enter the **Allocation reason / contractual basis**.
4. Tick that you reviewed all occupied and vacant spaces and tenant changes.
5. Click **Save Allocation**.

Before it is invoiced, an allocation can be removed with **Revoke Unbilled Allocation** and a reason.

## Adjust a charge

Under **Authorized Adjustment**, enter a **Signed amount (RM)**, minus for a discount, and a **Reason**. Click **Save Adjustment**.

## Correct an issued charge

When the invoice is already issued:

1. Under **Correct Issued Charge**, enter the **Corrected final amount (RM)** and the **Correction reason and calculation evidence**.
2. Click **Preview Correction**. The preview shows the old and new amount and the difference.
3. Tick **Void the current invoice and issue this replacement.** and click **Confirm Correction**.

The old invoice is voided and replaced. Any amount already paid goes to the payer's wallet. For a credit, enter a minus amount such as -11.00. The old credit is taken out of the wallet and the new one is added. The original readings stay in the history.

## Reading history

On **Billing → Utilities**, click **Reading History** to see every saved reading with its place, owner, tenant, usage, amount and invoice.
