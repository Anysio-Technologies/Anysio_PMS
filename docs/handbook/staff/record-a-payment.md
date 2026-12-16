---
book: staff
slug: record-a-payment
title: Record a payment
area: Billing
sort_order: 205
status: published
summary: Record money a tenant or owner has paid against an open invoice, and fill it from the tenant's receipt with Smart Scan.
---

Recording a payment updates the invoice in Anysio. It does not collect money from anyone.

## Find the invoice

Open **Billing → Invoices**, or the **Payment Overview** on the lease page, and find the invoice. See [Find and check invoices](handbook:staff/find-an-invoice).

**Record Payment** appears only on invoices that are unpaid, part paid or overdue and still have a balance.

## Enter the payment

1. Click **Record Payment**.
2. Check the **Payment Breakdown**. If part was paid before, it shows the **Invoice total**, **Previously paid** and the **Remaining invoice balance**.
3. Enter the **Amount Paid (RM)** and the **Payment Date**. The date can't be in the future.
4. Choose the **Payment Method**. Fill in what it asks for:
   - **Cheque**: the **Cheque Number**
   - **Bank Transfer**, **e-Wallet / Digital Wallet** or **Digital Bank**: the **Reference Number (Ref ID)**
   - **Credit Card** or **Debit Card**: the **Last 4 Digits / Auth Code**
   - **Cash**: nothing
5. Add **Remarks** if your team needs a note.
6. Click **Confirm Payment**.

![The Record Payment window with the payment breakdown and payment details](record-payment.png)

## Fill it from the tenant's payment proof (Smart Scan)

If the tenant uploaded a payment proof, the window shows it under **Tenant's payment proof**. Click it to see it larger.

With the **Smart Scan** add-on, Anysio reads the proof when the window opens. It fills in the **Payment Date**, **Payment Method** and **Reference Number**, and checks:

- that the amount on the receipt equals what the window collects: the invoice balance plus any **Late Penalty** and **Processing Fee** shown in the **Payment Breakdown**
- that the transfer was successful, not pending or failed
- the payment date
- that the same receipt was not sent before for another payment

A check that fails is marked **!** in red. If the receipt shows a different amount, click **Use RM … from the receipt** to fill it in. Smart Scan can misread, so compare the values with the proof before you click **Confirm Payment**. Smart Scan reads what the receipt says; it can't tell an edited or fake receipt from a real one. Check that the money has reached your bank account. Accounts without the add-on see Smart Scan locked and type the details themselves.

![Smart Scan filled the payment details from the tenant's receipt](record-payment-smart-scan.png)

## Pay from the wallet

If the payer has wallet credit, **Tenant Wallet Available** shows the balance. Tick **Apply Wallet** to use it. The window shows how much wallet is used and the balance left.

## More than the balance

If the amount paid is more than the balance, the extra goes to the payer's wallet. Depending on your settings, Anysio then uses it for other unpaid invoices on the same lease, oldest first, and shows a summary.

## Older invoices first

If you see **Earlier outstanding invoices must be settled first.**, the lease has an older unpaid invoice that must be paid before this one. Pay the older invoice first. Which invoice types follow this rule is set in **Settings → Invoice → Pay Older Invoices First**.

## Penalty and processing fee

- A late invoice may show a **late penalty**, with how it was calculated.
- Some payment methods add a **Processing Fee**.

Depending on your role, you can change the amount or remove it with the **×** button, and **Restore** it before you confirm. Each is saved as its own invoice, linked to the original.

## Receipt

Each payment creates a receipt. Open it from the **Documents** column.
