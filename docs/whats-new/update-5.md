# Update 5: Owner invoices for maintenance, and Smart Scan for water meters and rent receipts

Changes made after Update 4. Not on the server yet.

**Title:** Owner invoices for maintenance, and Smart Scan for water meters and rent receipts
**Summary:** Maintenance paid by the owner now creates an owner invoice, and a completed job without an invoice can be invoiced later. With the Smart Scan add-on, water readings can be filled from meter photos, and payments from tenants' receipts.

**Show to**: "System Admin" is the platform super admin; "Management User" means agent and owner admins and their staff.

---

### 1. Owner invoices for maintenance
- **Type:** New
- **Page or module:** Maintenance (Complete)
- **Show to:** Management User
- **Details:** When you complete a job and choose **Owner** under **Who Pays**, the window now shows the **Owner** and a **Charge Amount (RM)** that starts at the job's cost. Click **Confirm completed** to create an owner invoice for the property, unit or room, billed to its owner. It shows on **Maintenance Details** and the owner's page with **Record Payment** and **Void**, and the owner's wallet pays it when auto-pay is on. Enter 0 to not charge. If the place has no owner or belongs to your own account, no owner invoice can be created.
- **Before picture:** images/update-5/maintenance-owner-invoice-before.png
- **After picture:** images/update-5/maintenance-owner-invoice-after.png

### 2. Create an invoice for a completed job
- **Type:** New
- **Page or module:** Maintenance (list and Maintenance Details)
- **Show to:** Management User
- **Details:** A completed job that has no invoice now shows a **Create Invoice** button on **Maintenance Details** (and an icon in the list's **Actions** column). Choose **Who Pays** and the **Charge Amount** to bill the tenant or the owner, for example when the amount was left at 0 by mistake. After a void, the same button reads **Charge Again**.
- **Before picture:** images/update-5/maintenance-create-invoice-before.png
- **After picture:** images/update-5/maintenance-create-invoice-after.png

### 3. Fill water readings from meter photos (Smart Scan)
- **Category:** Water & Utilities
- **Type:** New
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** Accounts with the **Smart Scan** add-on see a **Fill readings from meter photos** box above the readings. Drop this month's meter photos there (one photo per meter), and each photo is matched to its meter by the meter number printed on it. Or use the camera button in a meter's row to take that meter's photo. The reading fills in for you to check, marked **From photo**. A digit that can't be read is marked **Digit unclear** and nothing is filled in. Very high usage, or a reading lower than or the same as last month's, is marked **Check usage**; a photo already saved with another month's reading is marked **Photo used before** and nothing is filled in; and a photo of a different meter is marked **Wrong meter?**, with a button to fill the reading into the right meter's row. Click **Show photo** to compare; photos open in a window on the same page. Nothing is saved until you click **Save Readings**, and the photo stays with the saved reading. With Smart Scan, every water meter needs its own meter number. Accounts without the add-on see the box locked.
- **Before picture:** images/update-5/smart-scan-meter-photos-before.png
- **After picture:** images/update-5/smart-scan-meter-photos-after.png

### 4. Smart Scan add-on switch
- **Category:** Settings
- **Type:** New
- **Page or module:** Administration (Edit Manager)
- **Show to:** System Admin
- **Details:** **Edit Manager** has a new **Smart Scan Add-on** setting. Choose **On** for a customer who pays for Smart Scan: they can then fill water readings from meter photos and payments from tenants' receipts, and their water meter numbers become required. Choose **Off** and they see Smart Scan locked.
- **Before picture:** images/update-5/smart-scan-add-on-switch-before.png
- **After picture:** images/update-5/smart-scan-add-on-switch-after.png

### 5. Fill payments from tenants' receipts (Smart Scan)
- **Category:** Payment & Wallet
- **Type:** New
- **Page or module:** Billing (Record Payment)
- **Show to:** Management User
- **Details:** When a tenant has uploaded a payment proof, **Record Payment** now shows it beside the payment details. Accounts with the **Smart Scan** add-on also get the details read from it: the payment date, method and reference number are filled in, and Anysio checks that the amount equals the invoice balance, that the transfer was successful, the payment date, and that the same receipt was not sent before for another payment. Failed checks are marked in red. Compare the values with the proof before you click **Confirm Payment**. Smart Scan can't tell an edited or fake receipt from a real one, so still check that the money has reached your bank account. Accounts without the add-on see Smart Scan locked.
- **Before picture:** images/update-5/smart-scan-receipts-before.png
- **After picture:** images/update-5/smart-scan-receipts-after.png

### 6. Safer registration for tenants and owners
- **Category:** Account
- **Type:** Fixed
- **Page or module:** Register
- **Show to:** Management User, Tenant, Owner
- **Details:** Anyone who knew a tenant's or owner's IC number could sign up with it on **Register** and take over their account. Tenants, and owners with an agent, no longer enter an IC number there: the page asks them to get an invite link from their agent or owner.
- **Before picture:** images/update-5/register-ic-number-before.png
- **After picture:** images/update-5/register-ic-number-after.png

### 7. Share an invite link with a tenant or owner
- **Category:** Account
- **Type:** New
- **Page or module:** Tenant Details, Owner Details
- **Show to:** Management User
- **Details:** Don't know a tenant's or owner's email? Click **Share invite link** on their page, then **Send on WhatsApp** or **Copy link**. They open the link, enter their own email, and get an email to set their password. The link works once and expires after 7 days; making a new link cancels the old one.
- **After picture:** images/update-5/share-invite-link-after.png

### 8. Invite tenants and owners to log in when you add them
- **Category:** Account
- **Type:** New
- **Page or module:** Add Tenant, Add Owner, Bulk Edit Tenants, Bulk Edit Owners
- **Show to:** Management User
- **Details:** When you add a tenant or owner with their real email, tick **Send login invite now** and they get an email to set their Anysio password. In **Bulk Edit**, the tick is next to **Save Changes** and invites only the new people in that save. Made-up emails are skipped, and if an invite cannot be sent the person is still saved: use **Resend login invite** on their page.
- **After picture:** images/update-5/send-login-invite-after.png

### 9. Subscription receipts are checked by Anysio
- **Category:** Subscription
- **Type:** Improved
- **Page or module:** Subscription payment window
- **Show to:** Management User
- **Details:** Your subscription invoices now come from your Anysio account and show in PMS as before, including the ones you already paid. Pay and upload your receipt in the PMS payment window as usual: it goes straight to Anysio for checking. Once it is approved, the invoice turns **Paid** and your subscription is renewed by itself. If a receipt cannot be sent, PMS tells you and you can try again.

### 10. Anysio prints subscription documents with your templates
- **Category:** Subscription
- **Type:** Improved
- **Page or module:** Document Templates
- **Show to:** System Admin
- **Details:** The active **Invoice** and **Receipt** templates of admin@anysio.com are now also used by the Anysio account, so a subscription invoice or receipt looks the same in PMS and in Anysio. When you save or activate one of these templates, Anysio gets the new version by itself. Invoices and receipts already issued keep the layout they were issued with.

### 11. Walk Round: photograph water meters without waiting (Smart Scan)
- **Category:** Water & Utilities
- **Type:** New
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** The **Smart Scan** box has a new **Start Walk Round** button for reading meters on foot with your phone. Choose the building, check the **Walking order** (hold a meter's handle and drag it up or down with your finger or the mouse, or use the arrows; the order is kept for next month) and click **Start Walk**. Each screen shows one meter with its last reading: click **Take Photo** and the next meter opens straight away, while the photo is read in the background. You can also **Type Reading** or **Skip**. Each reading that passes the checks is saved at once, and a meter with no meter number gets the number read from its photo. Photos and typed readings stay on your phone until Anysio has them, so nothing is lost with no signal or if the page closes: click **Continue Walk Round** to carry on. At the end you see only the meters that need a look: click a picture to open it large, correct the reading and click **Save Reading**, or **Retake Photo**. **Save All** saves the rest, and **Finish** closes the walk. A photo that was read but not saved yet now also comes back in its meter's row when you open the page again.
- **Before picture:** images/update-5/smart-scan-walk-round-before.png
- **After picture:** images/update-5/smart-scan-walk-round-after.png

### 12. Choose which digits Smart Scan fills in (Meter Reading Format)
- **Category:** Water & Utilities
- **Type:** New
- **Page or module:** Settings (Utility tab)
- **Show to:** Management User
- **Details:** The **Utility** tab in **Settings** has a new **Meter Reading Format** section for accounts that record fewer digits than their meters show. Choose **Whole digits to keep** (**All digits**, or only the last few, counted from the right) and **Decimal places** (**None** to 3; extra decimals are cut, not rounded). Type a number in **Try it: number on the meter** to see what will be filled in, then click **Save Reading Format**. For example, with **Last 3 digits** and **None**, a meter photo showing 1234.902 fills in 234. The full number read from the photo still shows in the row, and readings you type are not changed.
- **Before picture:** images/update-5/meter-reading-format-before.png
- **After picture:** images/update-5/meter-reading-format-after.png

### 13. Simpler Water Reading Entry: one line per meter
- **Category:** Water & Utilities
- **Type:** Design change
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** **Water Reading Entry** is easier to read. Property, **Billing month**, **Reading date** and progress now sit in one bar at the top. Each meter is one short line with its **Last reading**, this month's reading, **Usage** and a **Status** (**To do**, **Not saved**, **From photo**, **Saved**, **Invoiced**, or what to check), so lines no longer grow when a reading needs checking. Click the arrow at the end of a line (on a phone, tap the meter's name) to open its details: the photo, the reason to check it, the readings of the two months before, the meter event and the provider bill. Use **To do**, **Needs check** and **Done** above the list to see only those meters, and **Next to check** in the details to go through them one by one. With Smart Scan, **Upload Photos** and **Start Walk Round** are at the top of the page.
- **Before picture:** images/update-5/water-reading-entry-before.png
- **After picture:** images/update-5/water-reading-entry-after.png
