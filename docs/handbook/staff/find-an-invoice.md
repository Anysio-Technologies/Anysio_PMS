---
book: staff
slug: find-an-invoice
title: Find and check invoices
area: Billing
sort_order: 200
status: published
summary: Search invoices, read their status and open the invoice, receipt or statement.
sections:
  - find-an-invoice: admin.invoices.index
---

The Invoices page lists every invoice you can see: tenant invoices from leases and utilities, and owner charges.

## Find an invoice

1. In the top menu, open **Billing → Invoices**.
2. Search by invoice number, tenant or owner name, place, status, amount, remarks or date.
3. Click **Invoice No**, **Tenant Details** or **Status** to sort by it.

![The Invoices list](invoices-list.png)

## Read the list

- **Invoice No**: a label under it shows a **Late penalty** or **Processing fee** invoice.
- **Documents**: click the invoice number to open the invoice, or a receipt number to open the receipt. **View Payment Proof** opens a slip a tenant uploaded.
- **Tenant Details**: who pays, and for what. A lease invoice shows the tenant and the property, unit or room. An owner invoice shows the owner and **Owner charge:** with the place. Click either to open it.
- **Period** and **Due Date**.
- **Amount Details**: the **Total**, what is **Paid** and the **Balance**.
- **Status**: see below.
- **Actions**: **Record Payment** and **Void**, if your role allows.
- **Remarks**.

Under an invoice, **Related charges** lists the penalty or processing fee invoices that came from it. Under a penalty invoice, **Original invoice** links back.

## Status

| Status | Meaning |
|---|---|
| **UNPAID** | Nothing paid yet |
| **PARTIAL** | Part paid. The balance is still owed |
| **OVERDUE** | Past the due date with a balance |
| **PAID** | Fully paid |
| **VOID** | Cancelled. Kept for the record, crossed out |

## Change the format of an invoice

An invoice keeps the template it was created with. To print it with another one:

1. Click the invoice number under **Documents** to open the invoice.
2. In **Invoice Format**, choose another template. It is saved right away, and the invoice shows in the new format. To go back, choose the old one again.

Only the format changes. The invoice number, amounts, items, dates, status and receipts stay the same. The tenant or owner also sees the new format.

- The list has the newest version of each of your invoice templates, and the format in use now. A **Maintenance Invoice** template shows only for maintenance invoices.
- If you see only one format, create another template first. See [Manage document templates](handbook:staff/manage-agreement-templates).
- You need the **view invoice** and **set active document** switches in your role.

## Print all invoices

Download the invoices of a period in one zip file, with one PDF for each invoice.

1. Click **Print All Invoices** at the top of the page.
2. Choose **Invoice Date From** and **Invoice Date To**. It starts with this month.
3. Check the list. Click an invoice number to see the invoice. Click **X** beside an invoice you do not want to print. **Put back** returns every invoice you removed.
4. Click **Download Zip**. Keep the page open until the file is saved. **Stop** ends it without saving a file.

- Each PDF uses the invoice's own format, the same as when you open the invoice. To print one in another format, change it first. See **Change the format of an invoice** above.
- Removing an invoice here only leaves it out of this download. The invoice itself does not change.
- Voided invoices are not listed. One download holds up to 1,000 invoices. For more, choose a shorter period.
- If an invoice could not be added, a message tells you its number.
- You need the **view invoice** switch, and the **print** switch of **document template**, in your role.

## View the statement

Click **View Statement** at the top. The **Invoice Statement** window lists every charge and payment, oldest first, with **Debit**, **Credit** and the running **Balance**.

- **Property / Unit / Room**: choose one to see only its account. The list has every place with invoices. A property or unit does not include its units or rooms, because each one has its own account.
- **Billed To**: **Everyone**, only the **Owner**, or only the **Tenant**. Choose **Owner** when the unit is rented out and the statement is for the owner, so the tenant's rent is not on it.
- **From** and **To**: the period. It starts on 1 January of this year. **Balance B/F** is what was still unpaid before the From date. Empty the **From** date to see everything from the beginning.
- **Clear** goes back to all places and the usual period.

How the amounts are counted:

- An invoice with several charges shows one line for each charge, on the date the invoice was created.
- A payment shows on its payment date with its receipt number. Only the part used for the invoice is counted. Any extra is in the wallet, shown as **Wallet balance**.
- A credit invoice shows a second line, **Credit moved to the wallet**.
- Voided invoices and their payments are left out.

### Print a statement

1. Choose a property, unit or room, and **Billed To** if you need it.
2. Click **PRINT**. The statement opens in the same preview window as an invoice or a receipt.
3. Choose the **Template** at the top. Every active statement template is listed. **Standard Statement** is ready to use.
4. Click **Print**, or **Close** to go back to the statement.

To add your bank details, a note or a different title, edit **Standard Statement** in **Templates**. See [Manage document templates](handbook:staff/manage-agreement-templates).

A lease has its own statement on the lease page. See [Invoices on a lease](handbook:staff/bill-a-lease).

## Invoices on other pages

The tenant, owner, property, unit and room pages also list their invoices. A property, unit or room shows the invoices billed to that exact place, not those of its units or rooms.
