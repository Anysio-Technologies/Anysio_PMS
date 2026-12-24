---
book: staff
slug: generate-water-invoices
title: Generate water invoices
area: Billing
sort_order: 230
status: published
summary: Turn saved water readings into invoices for tenants, or owners when a place has no lease.
---

After the readings for a billing month are saved, create the water invoices.

## Who is billed

- A place with a lease: the tenant of that lease.
- A place with no lease of its own: the owner of the place. Room leases inside a unit don't count for the unit's own meter.
- One invoice is made per payer per place. Charges for the same lease are combined.
- A charge set to **Manual generate** in **Settings → Payment → Owner Auto Invoices**, such as a management fee, is added to the owner's water invoice. See [Bill owners automatically](handbook:staff/bill-owners-automatically).

## Preview the invoices

1. Open **Billing → Utilities → Enter Readings** and choose the **Billing month**.
2. Save any readings you typed. The preview uses saved readings only.
3. Click **Manage meters**, then **Preview Invoices**.

The preview shows the number of **Invoices to generate**, **Meters included**, the **Total amount**, the invoice date and the payment due date (today plus the **Due Date Days** in **Settings → Invoice**). For each reading it lists:

- **Billed To**: the tenant or owner, labelled **Tenant** or **Owner**.
- **Property / Unit / Room** and the **Reading period**.
- **Amount**: hover over the icon for the tariff and calculation. A shared meter shows the share calculation.
- **Status**: **Ready**, **Generated** with the invoice number, or **Can't generate** with the reason.

When you have **Manual generate** charges, the preview also shows:

- **Water**, **Owner Charges** and **Invoice Total** for each invoice.
- Owners who get an invoice with the charge only, because the tenant pays the water or there is no water to bill.
- **Waits for this reading**: the charge is left out until this month's water reading is saved and ready. Preview again after you save it.

![Preview Water Invoices with the invoices to generate and the readings left out](invoice-preview.png)

## Generate the invoices

1. When the preview is correct, click the generate button.
2. The new invoices appear under **Billing → Invoices**.

Readings that already have an invoice show **Invoice generated** with the invoice number.

## Credits (amounts in brackets)

When the new reading is lower than the last one, the charge is a credit, shown in brackets such as **RM (11.00)**. The preview shows a yellow box with the number of credits and their total. Check those readings before you generate.

- If the invoice total is below zero, the credit is added to the tenant's or owner's wallet and the invoice is marked **PAID**. There is nothing to collect. The invoice list shows the amount as **To wallet**.
- If the same invoice has other water charges, the credit is taken off them first.
- The wallet can pay later invoices, or be refunded at checkout.

## Shared meters

When one meter is shared, open **Charge details** on the reading and approve how the charge is split before you generate. See [Check and adjust a water charge](handbook:staff/check-a-water-charge).
