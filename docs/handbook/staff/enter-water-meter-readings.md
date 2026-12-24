---
book: staff
slug: enter-water-meter-readings
title: Enter water meter readings
area: Billing
sort_order: 220
status: published
summary: Record this month's water meter readings for every property, unit and room.
sections:
  - open-water-reading-entry: admin.utilities.index
  - enter-the-readings: admin.utilities.readings
---

Each month, enter the current reading of every water meter. Anysio uses the readings to work out usage and the water charge.

## Before you start

- Only places with a water meter appear. Meters are added in the **Water Meter** section of the property, unit or room form.
- The opening reading is part of the meter setup. See [Set up a water meter](handbook:staff/set-up-a-water-meter).

## Open Water Reading Entry

1. In the top menu, open **Billing → Utilities**.
2. Click **Enter Readings**.

![The Utilities page with the Enter Readings button](utilities.png)

## Enter the readings

1. Choose the **Billing month**. This is the invoice cycle the readings belong to.
2. Set the **Reading date**: the day the meters were actually read. It can fall in another month, but not in the future.
3. Optionally choose a **Property** to see only its meters, in meter order.
4. Each meter is one line: its **Last reading**, a box for this month's reading, the **Usage** and a **Status**. Type the reading in **Enter reading**; the usage and amount appear as you type. Press Enter to move to the next meter.
5. Click a meter's line (anywhere except the reading box and camera button) to open its details: the readings of the two months before with their dates, the photo, the meter event and, for a meter billed from the provider's bill, the **Provider bill amount (RM)** and **Provider bill reference**.
6. Click **Save Readings**.

You can save some readings now and finish the rest another day. Blank meters stay open. The bar at the top shows how many meters have a reading, for all meters or for the chosen property.

### Find the meters that need you

The buttons above the list show how many meters are in each group. Click one to see only those meters:

- **To do**: no reading yet, or a provider bill still to enter.
- **Needs check**: a reading that is lower than the last one, or a photo reading Anysio wants you to look at.
- **Done**: readings entered, saved or already invoiced.

A meter you type in stays in the list until you click the button again. In a meter's details, **Next to check** opens the next meter that needs a look. The **Status** says where each meter stands: **To do**, **Not saved**, **From photo**, **Saved**, **Invoiced**, or what to check.

![Water Reading Entry with the billing month, reading date and meter list](reading-entry.png)

## Missing previous dates

If some meters have no date for their previous reading, open **Missing previous reading dates** and enter the **Previous date (where not set)**. Dates already recorded are not changed.

## If you leave the page before saving

Your typing is kept in this browser tab as a draft, even after a refresh. The bar at the bottom shows how many **readings not saved yet** and **Kept in this tab until you save**. Nothing is saved for others until you click **Save Readings**. **Discard draft** goes back to the saved values.

## If someone else saved the same meter first

The reading saved first is kept, and your old typed one for that meter is cleared. Your other readings are still saved. If your number was different, **Readings not saved** at the top of the page shows both numbers. Click the meter's name there to open it. If yours is the right one, type it again and click **Save Readings**.

- If the meter is already invoiced, shared between tenants or has a later reading, it can't be changed on this page.
- If its previous reading, meter event or tariff changed but nothing is saved for this month yet, your reading stays in the list. Check it, then save again.

## When a reading looks wrong

A reading lower than the previous one shows **Lower than last** until you save it, in case it was typed wrong. Its usage is below zero and it is billed as a credit. For example, 100 last month and 90 this month is -10 m³. At RM 1.10 per m³ the invoice shows **RM (11.00)**: an amount in brackets is money back to the payer.

- The credit uses the same rates as normal usage. The tariff's minimum charge is not applied to it. A fixed monthly charge, if the tariff has one, is still added.
- If the meter was replaced, reset or went past its highest number (for example 995 to 005), don't bill it as a credit. Record a meter event first and choose it under **Meter event** in the meter's details, so the real usage is billed.
- Lower readings saved before this change have no amount yet. A yellow box at the top offers to **Recalculate** them. Check them first.

## Fill readings from meter photos (Smart Scan)

**Smart Scan** is a paid add-on. Without it, the **Smart Scan** box on this page is shown locked: ask Anysio to turn it on. With it, there are three ways to use photos. Take one photo per meter, close and straight, with the numbers in good light.

- **All photos at once:** click **Upload Photos** at the top, then drop this month's photos on **Drop this month's meter photos here**, or click **choose photos**. Smart Scan reads each photo's meter number and fills the reading into that meter's row.
- **One meter at a time:** click the camera button beside a meter's **Enter reading**. On a phone this opens the camera. The reading goes into that row.
- **Walking the building:** click **Start Walk Round** at the top to photograph meters one after another on your phone, without waiting for uploads. Each reading is saved as soon as it is read. See [Walk a building and photograph water meters](handbook:staff/walk-round-water-meters).

Readings from photos have a blue box and the status **From photo**. A reading Smart Scan wants you to check shows its reason as the status and is listed under **Needs check**. Open the meter's details to see the enlarged numbers next to the reading; a photo taken with a row's camera opens them straight away.

- **Digit unclear**: a digit could not be read, so the reading is left blank. Look at the enlarged numbers in the details and type the reading. If the previous reading points to a likely value, click **Use** to fill it in.
- **Check usage**, **Lower than last** or **Same as last**: the reading is much higher than the month before, lower than the previous one, or exactly the same as the previous one. Compare it with the photo. The same reading is right when no water was used; otherwise check that the photo is new, not last month's.
- **Photo used before**: this very photo was already saved with another month's reading. Nothing is filled in. Take a new photo of the meter.
- **Wrong meter?**: a photo taken from a row shows another meter's number. This is also checked when the row has no meter number yet but the number belongs to another of your meters. Nothing is filled in. If that number belongs to another of your meters, the message names it: click **Fill (that meter) instead** to put the reading in its row. If no meter in your list has that number, check that you photographed the right meter. If you did, the row's meter number may be typed wrong: click **It is this meter, fill it in**, and correct the number under **Manage Meters**.
- A photo whose number matches none of your meters is listed under the box. Choose the meter in **Choose meter…** and click **Use for this meter**, or click **Remove** to leave the photo out.

### Remove a photo and type the reading

If a photo is wrong or you would rather type the number, click the meter's line to open its details and click **Remove Photo and Type**. The reading that came from the photo is cleared and you can type it in; a number you already typed stays. The photo does not come back when you open the page again. Then click **Save Readings**.

For a reading that is already saved, Anysio asks first. Only the photo is removed: the saved reading stays until you type another one. An invoiced reading keeps its photo. If the photo was of the wrong meter and its number was filled in as this meter's number, correct the number under **Manage Meters**.

One photo belongs to one meter. If you use the same photo in another row, it moves there and leaves the first row. You never need a photo to save a reading: just type the number.

### Keep only part of the number (Meter Reading Format)

If you record fewer digits than the meter shows, set the **Meter Reading Format** so Smart Scan fills in the same digits. Click your name at the top right, then **Settings**, open the **Utility** tab and click the edit button on **Meter Reading Format**:

- **Whole digits to keep**: **All digits**, or only the last few, counted from the right. For example, **Last 3 digits** turns 1234 into 234.
- **Decimal places**: **None** to 3. Extra decimals are cut, not rounded.

Type a number in **Try it: number on the meter** to see what will be filled in, then click **Save Reading Format**. With **Last 3 digits** and **None**, a photo showing 1234.902 fills in 234. When you keep only some digits, the reading starts again from zero after the highest number (999 to 000). That looks like a lower reading, so record a rollover meter event for that month instead of billing a credit. The details still show the full number under **Read:**, and the photo is kept as before. Readings you type are not changed. A digit that could not be read only matters when it is one of the digits kept.

Photos from the drop box or a row's camera button are not saved until you click **Save Readings** (Walk Round saves each reading as it goes). A photo that was read but not saved yet comes back in its row when you open the page again. The photo is kept with the saved reading: click **Meter photo** in the meter's details to see it. Photos open in a window on the same page; close it to go back to the readings. A meter with no number gets the number read from a photo taken in its own row when you save.
