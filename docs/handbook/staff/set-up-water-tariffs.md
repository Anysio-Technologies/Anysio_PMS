---
book: staff
slug: set-up-water-tariffs
title: Set up water tariffs
area: Billing
sort_order: 215
status: published
summary: Create the water rates your account charges and choose which meters use them.
routes: admin.utilities.tariffs
---

A tariff is the price list used to turn water readings into charges.

To open tariffs, click your name at the top right, then **Settings**, and open the **Utility** tab. You can also click the tariff link at the top of **Water Reading Entry**.

## Official provider tariffs

**Official Provider Tariffs** are reference schedules from the water provider. Only the platform Super Admin can publish them. They are for reference and are kept separate from what you charge.

## Create a custom tariff

**Custom Tariffs** are the charges your account bills to tenants.

1. Under **Custom Tariffs**, click **Create Custom Tariff**.
2. Enter the **Tariff Name**, **State**, **Customer Category** and **Rates Effective From**.
3. Choose the **Calculation Method**:
   - **Custom tiered / progressive blocks**: under **Meter Rate Blocks (RM / m3)**, click **Add Block** for each tier and enter its **Cumulative Upper Limit (m3)** and **Rate per m3 (RM)**. Leave the last block with no upper limit.
   - **Custom flat rate per m3**: one rate for all usage.
   - **Fixed monthly water charge**: the same amount every month.
   - **Actual provider bill for allocation**: share the real provider bill.
4. Choose the **Minimum Charge Policy** and, if needed, the **Minimum Monthly Charge (RM)**.
5. Tick **I confirm these landlord charges follow the tenancy billing policy.** Tick **Use this tariff as the account default for new charges.** if it should be the default.
6. Enter a **Reason / Change Note** and click **Save Tariff Version**.

![The custom tariff form](custom-tariffs.png)

## Change a tariff

Click **Edit / New Version** on the tariff. Saving creates a new version; charges already saved and invoices already issued are not recalculated. **Modification history** lists the earlier versions. Use **Disable** or **Enable** to control whether a tariff can be used.

### Use a new tariff for readings already saved

A saved reading keeps the tariff it was saved with. If you change the tariff afterwards, **Water Reading Entry** and **Preview Invoices** show how many saved readings of that month still use an earlier tariff. Click **Recalculate** there to use the current one. The readings and their dates stay the same. Readings that are invoiced or locked, or that have their own typed rate, are not changed. The tariff's effective date must not be later than the reading's previous date.

## Assign a tariff to meters

1. Under **Assign Tariff to Properties / Meters**, choose the **Tariff**.
2. Choose **Properties (all current water meters)** or **Individual Meters**.
3. Enter the **Effective From** date and a **Reason**.
4. Click **Save Assignments**.

Existing invoices are not recalculated.

## Try a tariff

Use **Price Calculation Preview** to choose a tariff and enter readings to see the charge. It is a preview only; nothing is saved.
