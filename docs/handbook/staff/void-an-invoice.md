---
book: staff
slug: void-an-invoice
title: Void an invoice
area: Billing
sort_order: 210
status: published
summary: Cancel an invoice that was wrong, and what happens to money already paid.
---

Void an invoice when it should not have been issued, for example the wrong amount or period. A void invoice can't be brought back and never becomes unpaid again. Issue a correct one afterwards.

## Void

1. Find the invoice on **Billing → Invoices** or on the lease page.
2. Click **Void**.
3. Enter the **Reason for Voiding**.
4. If the payment on the invoice was recorded wrongly, tick **Wrong payment received** and enter the **Actual Amount Received**. See [Wrong payment received](#wrong-payment-received) below.
5. Click **Confirm Void**.

The invoice stays in the list as **VOID**, crossed out, so the history is kept.

## Money already paid

If any of the invoice was paid, that amount goes back to the payer's wallet. It can pay other invoices or be refunded at checkout.

A credit invoice, with its total in brackets such as **RM (11.00)**, put money into the payer's wallet. Voiding it takes that money back out.

## Wrong payment received

Use this when the amount recorded is more than the payer really paid. For example, the tenant paid RM 17.00 but RM 288.00 was recorded.

1. In the **Void Invoice** box, tick **Wrong payment received**. The box shows how much was recorded.
2. Enter the **Actual Amount Received**, for example **17.00**. Enter **0** if nothing was received.
3. Click **Confirm Void**.

Only the actual amount goes to the wallet. Any extra that went to the wallet when the payment was recorded is taken back out. The wallet history shows a **Wallet Correction** line with both amounts. Money that was paid from the wallet itself goes back in full.

The tick box only shows when the invoice has a recorded payment. If the recorded payment was right, leave it unticked and the full amount goes to the wallet.

A late penalty or processing fee collected with the wrong payment has its own invoice. Void that invoice too if it is also wrong.

## When you can't void

- An invoice that is already void.
- A credit invoice whose credit is no longer in the wallet, because it was already used. Create a manual invoice for the difference instead.
- A wrong payment whose extra money was already used from the wallet. The message shows how much is missing. Check the wallet history to see which invoice it paid, void that invoice first, then try again.
- An invoice on a lease whose refund is approved. Revoke the approval first. See [Check out a tenant](handbook:staff/check-out-a-tenant).

To fix a utility invoice, use the correction on the utility charge instead. See [Generate water invoices](handbook:staff/generate-water-invoices).
