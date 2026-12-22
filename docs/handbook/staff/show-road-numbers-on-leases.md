---
book: staff
slug: show-road-numbers-on-leases
title: Show road numbers on leases
area: Leases
sort_order: 330
status: draft
summary: Add the road (Jalan) number from the address after the unit number, for example 23-1-1(10).
sections:
  - turn-it-on: admin.settings.index
---

Some places use the same unit numbers on different roads. Turn on the road number so a lease shows which road it is on. For example, unit 23-1-1 at JALAN KAMPAR BARAT 10 shows as **23-1-1(10)**.

It is off at first, so names show as normal (23-1-1).

## Turn it on

1. Click your name at the top right, then **Settings**.
2. Open the **Lease** tab.
3. In **Lease Display**, click the edit button.
4. Turn on **Show road (Jalan) number**.
5. Under **Show it for**, tick **Units**, **Rooms** or **Whole properties**. Units is ticked at first.
6. Click **Save Lease Display**.

## Where the number comes from

- Anysio reads the unit's **Address**. If the unit has no address, it uses the property's **Address**. For a room, it uses the room's unit, then the property.
- It takes the first number after **Jalan**, **Jln**, **Lorong**, **Lrg**, **Persiaran** or **Lebuh**:
  - JALAN KAMPAR BARAT 10, TAMAN KAMPAR BARAT, 31900 KAMPAR shows **(10)**
  - Jalan SS 2/24 shows **(2/24)**
  - Lorong 3A shows **(3A)**
- If the address has no road number (for example Jalan Mawar), the plain unit number shows.
- Postcodes are never used.

To change the number a place shows, update its address on the unit or property page.

## Where you see it

Leases, the lease lists on the Leases, Tenant and Room pages, the lease you pick when creating a lease, invoice and service request lists, and the tenant's own lease pages. Agreements and printed invoices keep the plain unit number.
