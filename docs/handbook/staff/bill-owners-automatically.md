---
book: staff
slug: bill-owners-automatically
title: Bill owners automatically
area: Billing
sort_order: 250
status: published
summary: Set monthly charges, such as a management fee, that are invoiced to owners automatically or together with the water.
---

Owner auto invoices bill the owner of each property, unit or room every month, for example a management fee or a maintenance fee. Each charge has a **Mode**:

- **Auto generate**: Anysio creates the invoice by itself on the day you choose.
- **Manual generate**: the charge is added when you generate the water invoices, so water and the management fee are two items on one invoice.

## Open the setting

1. Click your name at the top right, then **Settings**.
2. Open the **Payment** tab and go to **Owner Auto Invoices**.
3. Click **Enable Edit**.

## Add a charge

1. Make sure **Auto-generate Owner Invoices** is on. The switch is for **Auto generate** charges only.
2. Click **Add Charge** and keep **Mode** on **Auto generate**. For **Manual generate**, see the next section.
3. Under **Generate For**, choose **Property**, **Unit** or **Room**. You can choose more than one.
4. Choose the **Fee Type**.
5. Enter the **Price (RM)**. Every property pays this price, unless you give it its own price (see below).
6. Under **Generate On**, choose the day the invoice is generated: **Day 1** to **Day 28**, or **Last day**.
7. Under **Invoice For**, choose which month the invoice is for: **Same month** or **Next month**.
8. Check the line under the charge. It shows the next date an invoice is generated and the month it is for.
9. Click **Save Owner Auto Invoices**.

Click **Remove Charge** to delete a charge. The same fee type can only be charged once for each kind of place.

| You want | Generate On | Invoice For |
|---|---|---|
| The January invoice on 1 January | **Day 1** | **Same month** |
| The January invoice on 31 December | **Last day** | **Next month** |

## Put the charge on the water invoice

1. Click **Add Charge** and set **Mode** to **Manual generate**.
2. Under **Link With**, choose the generate invoice button that adds the charge: **Utilities Reading**.
3. Fill in **Generate For**, **Fee Type** and **Price (RM)**. **Generate On** and **Invoice For** are not needed, because the charge is for the billing month you generate.
4. Click **Save Owner Auto Invoices**.
5. Each month, save the water readings, then open **Manage meters → Preview Invoices** and generate. See [Generate water invoices](handbook:staff/generate-water-invoices).

What the owner gets for each place:

| Water for the month | Invoice |
|---|---|
| The owner pays the water | One invoice with the water and the charge |
| The tenant pays the water | The tenant's water invoice, and the owner's invoice with the charge only |
| No water meter, or no water to bill | The owner's invoice with the charge only |
| The reading is not saved yet, or can't be billed yet | Nothing yet. The charge waits and is offered again in the next preview |

A month whose water reading was imported as past history is not charged, because it was billed before you used Anysio.

## Charge some properties a different price

For example, the management fee is RM 50.00 per unit, but RM 45.50 per unit in Property A and Property C.

1. Enter 50.00 as the **Price (RM)** of the charge.
2. Click **Add Property Price** in that charge.
3. Choose Property A and Property C in the same box and enter 45.50.
4. To set another price for other properties, click **Add Property Price** again.
5. Click **Save Owner Auto Invoices**.

A property can only have one price in each charge.

The property price is used for the property itself and for its units and rooms, whichever you chose under **Generate For**. A new price is used from the next invoice; invoices already generated do not change.

## What happens

- For an **Auto generate** charge, on the chosen day every active place of the chosen kinds gets an invoice billed to its owner. A room without its own owner is billed to the unit owner.
- Charges due on the same day, for the same place and the same month, go on one invoice.
- A place is billed once a month for each fee type, even if the invoice was voided, or you change the day or the mode later.
- If you change to an earlier day that has already passed this month, or from **Same month** to **Next month** before this month's invoice was generated, this month is not billed. Change the setting after this month's invoices are generated.
- The due date is the day the invoice is generated plus the **Due Date Days** in **Settings → Invoice → Due Date**.

Owner invoices show on **Billing → Invoices**, on the owner's page under **Outstanding Owner Invoices**, and on the place's invoice list. Record payments on them as usual. See [Record a payment](handbook:staff/record-a-payment).
