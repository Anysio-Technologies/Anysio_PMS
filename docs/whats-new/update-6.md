# Update 6: Simpler Water Reading Entry and Meter Reading Format

Changes made after Update 5. Not on the server yet.

**Title:** Simpler Water Reading Entry and Meter Reading Format
**Summary:** Water Reading Entry now shows one short line per meter, with details in a side panel. With Smart Scan, you can choose which digits of a meter reading are filled in.

**Show to**: "System Admin" is the platform super admin; "Management User" means agent and owner admins and their staff.

---

### 1. Choose which digits Smart Scan fills in (Meter Reading Format)
- **Category:** Water & Utilities
- **Type:** New
- **Page or module:** Settings (Utility tab)
- **Show to:** Management User
- **Details:** The **Utility** tab in **Settings** has a new **Meter Reading Format** section for accounts that record fewer digits than their meters show. Choose **Whole digits to keep** (**All digits**, or only the last few, counted from the right) and **Decimal places** (**None** to 3; extra decimals are cut, not rounded). Type a number in **Try it: number on the meter** to see what will be filled in, then click **Save Reading Format**. For example, with **Last 3 digits** and **None**, a meter photo showing 1234.902 fills in 234. The full number read from the photo still shows in the row, and readings you type are not changed.
- **Before picture:** images/update-6/meter-reading-format-before.png
- **After picture:** images/update-6/meter-reading-format-after.png

### 2. Simpler Water Reading Entry: one line per meter
- **Category:** Water & Utilities
- **Type:** Design change
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** **Water Reading Entry** is easier to read. Property, **Billing month**, **Reading date** and progress now sit in one bar at the top. Each meter is one short line with its **Last reading**, this month's reading, **Usage** and a **Status** (**To do**, **Not saved**, **From photo**, **Saved**, **Invoiced**, or what to check), so lines no longer grow when a reading needs checking. Click a meter's line to open its details: the photo, the reason to check it, the readings of the two months before, the meter event and the provider bill. Use **To do**, **Needs check** and **Done** above the list to see only those meters, and **Next to check** in the details to go through them one by one. With Smart Scan, **Upload Photos** and **Start Walk Round** are at the top of the page.
- **Before picture:** images/update-6/water-reading-entry-before.png
- **After picture:** images/update-6/water-reading-entry-after.png
