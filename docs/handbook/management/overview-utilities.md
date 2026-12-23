---
book: management
slug: overview-utilities
title: Utilities overview
area: Billing
sort_order: 210
status: published
summary: How water meters, readings, tariffs and utility invoices fit together, and who pays.
routes: admin.utilities.*
---

Utilities turns monthly water meter readings into invoices. Recording staff enter readings; reviewers check charges and generate invoices.

## How it fits together

1. **Meter**: a water meter belongs to a property, unit or room. See [Set up a water meter](handbook:staff/set-up-a-water-meter).
2. **Readings**: staff enter the current reading each billing month. See [Enter water meter readings](handbook:staff/enter-water-meter-readings).
3. **Charges**: Anysio works out usage and the charge from the tariff assigned to the meter. See [Set up water tariffs](handbook:staff/set-up-water-tariffs).
4. **Invoices**: reviewed charges become invoices. See [Generate water invoices](handbook:staff/generate-water-invoices). Owner charges set to **Manual generate**, such as a management fee, are added to the owner's water invoice. See [Bill owners automatically](handbook:staff/bill-owners-automatically).

## Who pays

The payer is decided when invoices are generated, not when the meter is set up.

| Situation | Billed to |
|---|---|
| The metered place has a lease | The tenant |
| The metered place has no lease of its own | The owner of the place |
| The owner is your own management account | Not billed |
| A tenant changed during the period | Split it by hand on the charge |

## Tariffs

Accounts without their own tariff use the published default domestic schedule. Editing rates creates a new version. Saved charges and issued invoices keep the rates they were calculated with.

## Shared meters

A shared source meter is split between tenants and vacant spaces by equal shares, occupant days, percentages, submeter usage or manual amounts. The split needs a reason and must be saved before invoicing. See [Check and adjust a water charge](handbook:staff/check-a-water-charge).

## Corrections

An issued water invoice is corrected from its charge: the invoice is voided and replaced, and any payment goes to the payer's wallet. Wrong physical readings are fixed with a meter event, so history stays intact.

A reading lower than the last one is billed as a credit, shown in brackets, and the credit goes to the payer's wallet. A replaced meter, or one that went past its highest number, needs a meter event instead.

## Permissions

Utilities has its own permissions: tab, enter readings, manage meters, reading history, generate invoices, manage charges, correct invoices, tariff tab and edit tariffs.

## Pages

| Page | What it is for |
|---|---|
| Utilities | All utility services by place |
| Water Reading Entry | Enter readings, manage meters, preview and generate invoices |
| Configure Utility Service | One meter's setup and meter events |
| Water Charge Details | One reading's calculation, split, adjustment and correction |
| Utility Reading History | All saved readings |
| Settings → Utility | Tariffs and tariff assignment |
