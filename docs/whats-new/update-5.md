# Update 5: Owner invoices for maintenance, and Smart Scan for water meters and rent receipts

Changes made after Update 4. Not on the server yet.

**Title:** Owner invoices for maintenance, and Smart Scan for water meters and rent receipts
**Summary:** Maintenance paid by the owner now creates an owner invoice, and a completed job without an invoice can be invoiced later. With the Smart Scan add-on, water readings can be filled from meter photos, and payments from tenants' receipts. The new Anysio Assistant answers questions on any page.

**Show to**: "System Admin" is the platform super admin; "Management User" means agent and owner admins and their staff.

---

### 1. Owner invoices for maintenance
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Maintenance (Complete)
- **Show to:** Management User
- **Details:** When you complete a job and choose **Owner** under **Who Pays**, the window now shows the **Owner** and a **Charge Amount (RM)** that starts at the job's cost. Click **Confirm completed** to create an owner invoice for the property, unit or room, billed to its owner. It shows on **Maintenance Details** and the owner's page with **Record Payment** and **Void**, and the owner's wallet pays it when auto-pay is on. Enter 0 to not charge. If the place has no owner or belongs to your own account, no owner invoice can be created.
- **Before picture:** images/update-5/maintenance-owner-invoice-before.png
- **After picture:** images/update-5/maintenance-owner-invoice-after.png

### 2. Create an invoice for a completed job
- **Category:** Maintenance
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

### 11. Clearer message when cancelling a checked-out lease
- **Category:** Lease
- **Type:** Fixed
- **Page or module:** Leases → Cancel Lease
- **Show to:** Management User
- **Details:** If you try to cancel a lease that has already been checked out, the message now reads "This lease is checked out and cannot be cancelled." instead of "This lease is check out and cannot be cancelled."
- **Before picture:** images/update-5/cancel-checked-out-lease-message-before.png
- **After picture:** images/update-5/cancel-checked-out-lease-message-after.png

### 12. Change Product in the user menu
- **Category:** Account
- **Type:** New
- **Page or module:** User menu (your name at the top right)
- **Show to:** Management User, Tenant, Owner
- **Details:** If your Anysio account can open more than one Anysio product, the menu under your name now has **Change Product**. Click it to see your Anysio products, with a tick on the one you are in, and click another product to open it without signing in again. A product you are given later shows in the list within a few minutes. If you only use Anysio PMS, the menu stays the same.
- **Before picture:** images/update-5/change-product-menu-before.png
- **After picture:** images/update-5/change-product-menu-after.png

### 13. PMS label beside the Anysio logo
- **Category:** General
- **Type:** Design change
- **Page or module:** Top menu
- **Show to:** Management User, Tenant, Owner
- **Details:** The top menu now shows **PMS** beside the Anysio logo, so you can tell at a glance which Anysio product you are in.
- **Before picture:** images/update-5/pms-logo-label-before.png
- **After picture:** images/update-5/pms-logo-label-after.png

### 14. Users and Packages moved to your Anysio account
- **Category:** Account
- **Type:** Improved
- **Page or module:** Administration → Users and Packages
- **Show to:** System Admin
- **Details:** **Users** and **Packages** are no longer in the PMS **Administration** menu. Manage them in Anysio instead: **Admin → Users** has **Add user** (with a plan, account type, an optional made-up email and a temporary password shown once), plus **Email verified**, **Status** and **Email password link** on each person. **Admin → Products & plans** replaces Packages, and each subscription now has an **Add-ons** box where you switch **Smart Scan** on or off. Changes reach PMS by themselves, and a new Anysio admin becomes a PMS system admin the first time they sign in.
- **Before picture:** images/update-5/remove-users-packages-menu-before.png
- **After picture:** images/update-5/remove-users-packages-menu-after.png

### 15. Walk Round: photograph water meters without waiting (Smart Scan)
- **Category:** Water & Utilities
- **Type:** New
- **Page or module:** Utilities (Water Reading Entry)
- **Show to:** Management User
- **Details:** The **Smart Scan** box has a new **Start Walk Round** button for reading meters on foot with your phone. Choose the building, check the **Walking order** (hold a meter's handle and drag it up or down with your finger or the mouse, or use the arrows; the order is kept for next month) and click **Start Walk**. Each screen shows one meter with its last reading: click **Take Photo** and the next meter opens straight away, while the photo is read in the background. You can also **Type Reading** or **Skip**. Each reading that passes the checks is saved at once, and a meter with no meter number gets the number read from its photo. Photos and typed readings stay on your phone until Anysio has them, so nothing is lost with no signal or if the page closes: click **Continue Walk Round** to carry on. At the end you see only the meters that need a look: click a picture to open it large, correct the reading and click **Save Reading**, or **Retake Photo**. **Save All** saves the rest, and **Finish** closes the walk. A photo that was read but not saved yet now also comes back in its meter's row when you open the page again.
- **Before picture:** images/update-5/smart-scan-walk-round-before.png
- **After picture:** images/update-5/smart-scan-walk-round-after.png

### 16. One invoice for several maintenance jobs
- **Category:** Maintenance
- **Type:** Improved
- **Page or module:** Maintenance (list and Complete)
- **Show to:** Management User
- **Details:** **Confirm completed** now only saves **Who Pays** and the **Charge Amount**; the job shows **Not invoiced** in the list. To bill, choose **Completed, not invoiced** in the status filter and tick the box in the **Actions** column of each job of the same tenant lease (or the same owner's property, unit or room). A bar with the total and a **Create Invoice** button appears and stays at the top of the screen while you scroll; click **Create Invoice**. One invoice is created with one line per job. Jobs paid by someone else can't be ticked together. If you void that invoice, every job on it shows **Not invoiced** again. You can still invoice a single job with **Create Invoice** on the job.
- **Before picture:** images/update-5/maintenance-one-invoice-before.png
- **After picture:** images/update-5/maintenance-one-invoice-after.png

### 17. Void any invoice from the check-out window
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases → Check Out Lease
- **Show to:** Management User
- **Details:** Every invoice in the refund settlement now has an **x**: the **Auto-Detected Unpaid Invoices**, the invoices of **Maintenance Jobs**, and **Deductions**. Click it, enter the **Reason for Voiding** and click **Confirm Void**. The invoice is voided, is no longer taken from the deposit, and the totals update straight away. Anything already paid on it goes back to the tenant's wallet. The **x** shows only while the refund is a draft, and needs the **Void Invoice** permission (deductions can also be voided with the deduction permissions).
- **Before picture:** images/update-5/checkout-void-invoices-before.png
- **After picture:** images/update-5/checkout-void-invoices-after.png

### 18. Company letterhead on invoices
- **Category:** Invoice
- **Type:** New
- **Page or module:** Document Templates → Invoice
- **Show to:** Management User
- **Details:** Invoices can now show your company letterhead at the top: your logo on the left and your company name, SSM number, address, phone and email on the right. In the invoice template editor, drag the new **Company Letterhead** block to the top and click **Save New Version**. The details come from your **Company Information** in your profile, so update your logo and address there. New invoices use the new version; invoices created before keep their old look.
- **Before picture:** images/update-5/invoice-letterhead-before.png
- **After picture:** images/update-5/invoice-letterhead-after.png

### 19. View the invoice and receipt from the Maintenance list
- **Category:** Maintenance
- **Type:** Improved
- **Page or module:** Maintenance list
- **Show to:** Management User
- **Details:** Jobs that have been invoiced now show an **Invoice** button in the **Actions** column. Click it to open the invoice in the preview window, the same as on the lease page, and print it if you need to. Once a payment is recorded, a **Receipt** button shows too (**Receipt 1**, **Receipt 2** and so on when the invoice was paid in parts). You need the **View Invoice** and **View Receipt** permissions.
- **Before picture:** images/update-5/maintenance-invoice-receipt-before.png
- **After picture:** images/update-5/maintenance-invoice-receipt-after.png

### 20. Ask the Anysio Assistant
- **Category:** General
- **Type:** New
- **Page or module:** All pages after signing in
- **Show to:** System Admin, Management User, Tenant, Owner
- **Details:** A new chat box, the **Anysio Assistant**, answers your questions about Anysio. Click the round chat button at the bottom right, type your question and click **Send**. It answers from the handbook chapters you may read. Management users and tenants can also ask what is still owed on a lease or about its deposit; it only finds records you may see. It can't change anything for you. You can ask 50 questions a day, unless your system uses another limit. Answers come from AI, so check important amounts on the page.
- **Before picture:** images/update-5/anysio-assistant-before.png
- **After picture:** images/update-5/anysio-assistant-after.png

### 21. Chatbot Stats
- **Category:** General
- **Type:** New
- **Page or module:** Administration → Chatbot Stats
- **Show to:** System Admin
- **Details:** See how people use the Anysio Assistant in the last 7, 30 or 90 days: the questions asked, the ones it could not answer, the most asked questions, the records it looked up and the tokens used. Click a question to read the full answer. Questions are kept for 90 days.
- **After picture:** images/update-5/chatbot-stats-after.png

### 22. The Anysio Assistant answers faster and shows where each answer comes from
- **Category:** General
- **Type:** Improved
- **Page or module:** All pages after signing in
- **Show to:** System Admin, Management User, Tenant, Owner
- **Details:** Answers now appear word by word while the assistant writes them, and a **Stop** button ends an answer you no longer need. Each answer marks the handbook chapters it used with numbers such as [1]; click a chapter name under the answer to open it. Click the thumbs up or thumbs down under an answer to say whether it helped. Follow-up questions such as "and the deposit?" now find the right chapter. The chat box shows its buttons in English, Chinese or Malay, following your language setting, and keeps your conversation when you move between pages.
- **Before picture:** images/update-5/anysio-assistant-v2-before.png
- **After picture:** images/update-5/anysio-assistant-v2-after.png

### 23. See answers people marked not helpful in Chatbot Stats
- **Category:** General
- **Type:** Improved
- **Page or module:** Administration → Chatbot Stats
- **Show to:** System Admin
- **Details:** Chatbot Stats now counts the answers marked helpful and not helpful, and lists the questions whose answers were marked not helpful. Click a question to read the answer, then fix or add the handbook chapter it should have used. Handbook chapters you publish or change are now updated in the assistant within a moment of saving.
- **After picture:** images/update-5/chatbot-stats-not-helpful-after.png
