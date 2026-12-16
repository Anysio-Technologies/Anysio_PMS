---
book: staff
slug: set-up-a-water-meter
title: Set up a water meter
area: Billing
sort_order: 218
status: published
summary: Check the list of utility services, configure a meter and record a meter replacement or reset.
sections:
  - configure-a-meter: admin.utilities.edit
---

Water meters are added on the property, unit or room form. This chapter covers checking and changing them afterwards.

## See all services

**Billing → Utilities** lists every utility service by place, with the current tenant, account, meter, the latest readings, usage and amount. Search, or click **Filters** to narrow the list. A super admin first chooses the **Management account**.

## Configure a meter

1. Open **Enter Readings** and click **Manage meters**.
2. Click the pencil icon on a meter. **Configure Utility Service** opens.
3. Set the **Service label**, **Billing method** (**Metered**, **Fixed** or **Shared**) and **Status**.
4. Choose the **Charge scope**: **Individual lease** bills one lease. **Shared source meter** must be split before invoicing.
5. Optionally enter the **Physical meter number**, the **Parent / shared service**, and the **Opening reading** with its date. With the **Smart Scan** add-on, the **Physical meter number** is required and each meter needs its own number, because meter photos are matched by it.
6. Click **Save Service**.

Saving marks the service active, unless you choose **Inactive**. Make services that don't apply **Inactive**: their history is kept.

## Replacement, reset or rollover

Record the event before you enter the reading it affects, so earlier readings and invoices stay correct.

1. On **Configure Utility Service**, open **Meter replacement, reset, rollover or correction**.
2. Choose the type and enter the **Event date**.
3. Enter the **Old meter closing reading** and **New meter opening reading**, or the **Meter capacity** for a rollover.
4. Enter the **New physical meter serial** if it changed, and the **Reason / evidence**.
5. Click **Record Meter Event**.

## Delete meters

- On the Utilities list, click the bin icon and **Delete Service**.
- On **Enter Readings**, under **Manage meters**, tick meters and click **Delete Selected**.

Existing readings and invoices are kept.
