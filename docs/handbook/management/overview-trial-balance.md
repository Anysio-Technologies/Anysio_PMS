---
book: management
slug: overview-trial-balance
title: Trial Balance overview
area: Billing
sort_order: 220
status: published
summary: What the daily Trial Balance shows, which account each record goes to, and how to use your own account numbers.
routes: admin.trial-balance.*
---

The Trial Balance shows all the money of one day, account by account. Every record is written twice, once as a debit and once as a credit, so the two totals must be the same. Staff use it to check each day. See [Check the Trial Balance every day](handbook:staff/check-the-trial-balance).

It reads the invoices, receipts, wallets and refunds you already have. Nobody has to enter anything twice.

## Where each record goes

| What happened | Debit | Credit |
|---|---|---|
| Invoice created | Receivable from Owners or Tenants | The account of each fee, or Deposits Held |
| Payment in cash | Cash on Hand | Receivable |
| Any other payment | Bank | Receivable |
| Payer paid too much | Cash on Hand or Bank | Wallet Credit Held |
| Paid from the wallet | Wallet Credit Held | Receivable |
| Invoice voided | The account of each fee | Receivable |
| Check-out refund paid | Deposits Held and Wallet Credit Held | Cash on Hand or Bank, and Check-out Deductions for what you kept |

Deposits and wallet money are not income. You hold them for somebody else.

## Use your own account numbers

1. Open **Billing → Trial Balance** and click **Accounts**.
2. Change the numbers to the ones your accountant uses. Each account needs its own number.
3. Under **Where each fee goes**, choose **Income**, **Deposits Held** or **Payable to Owners** for each fee. Choose **Payable to Owners** for rent you collect and pass to the owner.
4. Click **Save**.

The change applies to every day, also days in the past. Total debit and credit stay the same.

## What is not in it

- Expenses and supplier bills.
- Balances from before you started using Anysio.
- Your subscription to Anysio.

So the page checks the daily transactions. It does not replace your accounting system, and its Bank balance is not your bank statement balance.

## Permissions

Trial Balance has four permissions: tab, print, mark day as checked and manage accounts. See [Staff role permissions](handbook:management/staff-role-permissions).
