# Update 6: Simpler water readings, Undo Check Out and faster pages

Changes made after Update 5. Not on the server yet.

**Title:** Simpler water readings, Undo Check Out and faster pages
**Summary:** Water Reading Entry now shows one short line per meter, and Smart Scan can fill in only the digits you record. A lease checked out by mistake can be put back with Undo Check Out, owner auto invoices can have a price per property or join the water invoice, and pages open faster on older laptops and slow internet.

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

### 3. Smart Scan checks the photo when a meter has no number yet
- **Category:** Water & Utilities
- **Type:** Improved
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** When you take a photo in the row of a meter that has no meter number, and the photo shows the number of another of your meters, the row now shows **Wrong meter?** and nothing is filled in. Before, the reading was filled in without a warning. Also, a new photo is now kept with a saved reading when you click **Save Readings**, even when the reading is the same as before.

### 4. Remove a meter photo and type the reading
- **Category:** Water & Utilities
- **Type:** New
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** You can now take a photo out of a reading and type the number instead. Click the meter's line to open its details, then click **Remove Photo and Type**. The same button is in the **Walk Round** review window. The photo does not come back when you open the page again, and an invoiced reading keeps its photo. Also fixed: using the same photo in two rows stopped all readings from being saved. A photo now moves to the row where you last used it.
- **Before picture:** images/update-6/remove-meter-photo-before.png
- **After picture:** images/update-6/remove-meter-photo-after.png

### 5. Use a new water tariff for readings already saved
- **Category:** Water & Utilities
- **Type:** Improved
- **Page or module:** Utilities (Water Reading Entry, Preview Invoices)
- **Show to:** Management User
- **Details:** Saved readings keep the tariff they were saved with, so a tariff you set afterwards did not show in **Preview Invoices**. The page and the preview now tell you how many saved readings still use an earlier tariff. Click **Recalculate** to use the current one for all of them. The readings and their dates stay the same, and invoices already generated do not change.
- **Before picture:** images/update-6/water-tariff-recalculate-before.png
- **After picture:** images/update-6/water-tariff-recalculate-after.png

### 6. Undo a check-out made by mistake
- **Category:** Lease Check Out
- **Type:** New
- **Page or module:** Leases
- **Show to:** Management User
- **Details:** If a lease was checked out by mistake, for example when you meant to renew it, click **Undo Check Out** in its **ACTIONS** menu or on the lease page and enter a **Reason**. The lease goes back to **CURRENT** (or **END** if its end date has passed) and can be renewed again, and its draft refund is cancelled. It works while the refund is a draft or not started; a pending or approved refund must go back to Draft first, and a paid refund can't be undone. Maintenance and deduction charges already added stay invoiced to the tenant, and the window lists them so you can void any that are wrong.
- **Before picture:** images/update-6/undo-check-out-before.png
- **After picture:** images/update-6/undo-check-out-after.png

### 7. Pages open faster
- **Category:** General
- **Type:** Improved
- **Page or module:** All pages
- **Show to:** System Admin, Management User, Tenant, Owner
- **Details:** Pages now download much less, so they open sooner on older laptops and slow internet. The biggest difference is on **Leases**, the **Dashboard** and **Settings**. In the lease list, **View Agreement** now loads the agreement when you click it, so it may take a moment to appear.

### 8. Owner Auto Invoices: a price per property, and choose the day and month
- **Category:** Invoice
- **Type:** Improved
- **Page or module:** Settings (Payment, Owner Auto Invoices)
- **Show to:** Management User
- **Details:** A charge can now have a different price for some properties, for example a management fee of RM 50.00 per unit but RM 45.50 in two of your properties. Click **Add Property Price** in the charge and choose one or more properties. **Day** is now **Generate On**, which also has **Last day**, and the new **Invoice For** sets whether the invoice is for the **Same month** or the **Next month**. A line under each charge shows the next date and month. Each fee type is now billed once a month for a place, so changing the day does not bill the same month twice. Also fixed: two charges for the same kind of place, such as a management fee and a sinking fund for units, can now be saved together.
- **Before picture:** images/update-6/owner-auto-invoices-before.png
- **After picture:** images/update-6/owner-auto-invoices-after.png

### 9. Lower water readings are billed as a credit
- **Category:** Water & Utilities
- **Type:** Improved
- **Page or module:** Utilities (Water Reading Entry, Preview Invoices) and Invoices
- **Show to:** Management User
- **Details:** When the new reading is lower than the last one, Anysio now works out the usage as a minus and bills it as a credit, instead of leaving the amount empty. For example, 100 then 90 is -10 m³, and at RM 1.10 the invoice shows **RM (11.00)**. Brackets mean money back to the payer. The credit goes into the tenant's or owner's wallet and the invoice is marked **PAID**. The tariff's minimum charge is not applied to a credit. Until you save it, the reading shows **Lower than last** so you can check it, and **Preview Invoices** lists the credits before you generate. If a meter was replaced or went past its highest number, record a meter event instead.
- **Before picture:** images/update-6/water-credit-before.png
- **After picture:** images/update-6/water-credit-after.png

### 11. Water readings: whoever saves first is kept
- **Category:** Water & Utilities
- **Type:** Fixed
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** When two people or two browser tabs entered the same meter, saving failed with "Reload before saving", came back after every reload, and stopped all the other readings too. Now the reading saved first is kept, the old typed one is cleared, and your other readings are saved. If the number you typed was different, **Readings not saved** at the top shows both numbers, so you can correct the saved reading and save again. If a meter's previous reading or tariff changed but nothing is saved for it yet, your reading stays in the list to check and save again.
- **Before picture:** images/update-6/first-saved-reading-before.png
- **After picture:** images/update-6/first-saved-reading-after.png

### 12. Water and management fee on one invoice
- **Category:** Invoice
- **Type:** New
- **Page or module:** Settings (Payment, Owner Auto Invoices) and Utilities (Preview Invoices)
- **Show to:** Management User
- **Details:** Each charge in **Owner Auto Invoices** now has a **Mode**. **Auto generate** works as before. With **Manual generate**, choose **Utilities Reading** under **Link With**, and the charge is added when you generate the water invoices, so the owner gets one invoice with two items, for example Water RM 25.00 and Management Fee RM 45.50. **Preview Invoices** shows the water, the owner charges and the invoice total before you generate. If the tenant pays the water, or the place has no water to bill, the owner gets an invoice with the charge only. If a meter is not read yet, the charge waits for it. Each fee type is still billed only once a month for a place. Charges you already have stay on **Auto generate** until you change them.
- **Before picture:** images/update-6/combined-invoice-before.png
- **After picture:** images/update-6/combined-invoice-after.png
