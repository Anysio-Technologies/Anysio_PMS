# Update 3: Road (Jalan) numbers

Changes made after Update 2. Not on the server yet.

**Title:** Road (Jalan) numbers
**Summary:** Show the road number after property, unit and room names on every page, and search by it.

**Show to**: "System Admin" is the platform super admin; "Management User" means agent and owner admins and their staff.

---

### 1. Show the road (Jalan) number after unit numbers
- **Category:** Property
- **Type:** New
- **Page or module:** Settings → System → Property, Unit and Room Names
- **Show to:** Management User, Tenant, Owner
- **Details:** You can now show the road number from the address after the name, for example **23-1-1(10)** for a unit at JALAN KAMPAR BARAT 10. Turn on **Show road (Jalan) number** in **Settings → System → Property, Unit and Room Names**, then choose **Property**, **Unit** and/or **Room** in **Apply to**. It then shows on every page: the dashboard, property, unit and room pages, leases, invoices, utilities, maintenance, service requests, and the owner and tenant pages. It is off at first. If an address has no road number, the plain name shows.
- **Pictures:** none

### 2. Search by road number
- **Category:** General
- **Type:** New
- **Page or module:** Search on every page, Leases → Filters
- **Show to:** Management User
- **Details:** When road numbers are turned on, search boxes also find places by road: type **23-1-1(10)** for unit 23-1-1 on road 10, or **(10)** or **10** for everything on road 10. On **Leases**, the **Filters** panel has a new **Jalan** field to show only leases on one road.
- **Pictures:** none

### 3. Modify Lease
- **Category:** Lease
- **Type:** New
- **Page or module:** Leases → lease page → beside Back to Lease List
- **Show to:** Management User
- **Details:** A new **Modify Lease** button lets you correct the current term, with a **Reason for Change** that is kept in the change history. Fix the **Start Date** and **End Date** while the term has no invoice and is not stamped, or choose another **Agreement** before stamping. Add a deposit that was missed, for example one collected before you started using Anysio: an invoice is created today, and if the tenant already paid, use **Record Payment** with the date it was really paid so it is refunded at check-out. You can also change the rent or **Frequency** from an **Effective From** date (invoices already issued keep the old amount), add a one-time or recurring charge, stop a recurring charge, or remove a charge that was never invoiced. Owners give staff access with the new **Modify Lease** permission.
- **Pictures:** none

### 4. Close reminders for the rest of your login
- **Category:** General
- **Type:** Improved
- **Page or module:** Reminders at the bottom of every page
- **Show to:** Management User, Tenant, Owner
- **Details:** This covers the **Install ANYSIO PMS APP**, **Enable notifications** and **Advance payment available** reminders. Clicking the **X** on a reminder now closes it on every page until you log in again. You no longer need to tick **Do not show again during this login** first, so that tick box has been removed. To keep a reminder nearby instead, use the arrow to minimize it to a small bar.
- **Pictures:** none

### 5. Faster page loading
- **Category:** General
- **Type:** Improved
- **Page or module:** All pages
- **Show to:** Management User, Tenant, Owner
- **Details:** Moving from page to page is now faster, most of all for staff accounts. The menu checks what you are allowed to see once per page instead of again for every menu item, and pages no longer download tools they do not use.
- **Pictures:** none

### 6. View Stamping in a preview window
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases list (Stamping column) and lease page, beside View Agreement
- **Show to:** Management User
- **Details:** After you upload the stamping certificate, a **VIEW STAMPING** button appears beside **VIEW AGREEMENT** on the lease page, and replaces **View Cert** on the Leases list. It opens the certificate in a preview window with the reference number and stamping date, the same way payment proofs open on invoices. Use **Open Full File** to open it in a new tab.
- **Pictures:** none

### 7. Cancel Lease fixes
- **Category:** Lease
- **Type:** Fixed
- **Page or module:** Lease page, Leases list, tenant page and room page (Cancel Lease)
- **Show to:** Management User
- **Details:** **Cancel Lease** now works from the leases table on tenant and room pages. On the lease page, **CANCEL LEASE** now also shows for a lease whose status is **End**, the same as on the Leases list.
- **Pictures:** none

### 8. Preview Refund Template fixed, and clearer error messages
- **Category:** Lease Check Out
- **Type:** Fixed
- **Page or module:** Leases → Check Out Lease, New Lease (template previews)
- **Show to:** Management User
- **Details:** **Preview Refund Template** on the check-out window now opens the preview for every refund template you can choose in the list, instead of showing "Unable to generate preview". When something goes wrong, the message now opens in a window inside Anysio that says what happened, instead of a browser pop-up. Click **OK** to close it.
- **Pictures:** none

### 9. Shorter dashboard when a list is empty
- **Category:** Dashboard
- **Type:** Design change
- **Page or module:** Dashboard lists
- **Show to:** Management User
- **Details:** This covers **Leases Needing Attention**, **Leases Pending Refund**, **Ongoing Maintenance** and **Overdue Invoices**. When one of these lists has nothing in it, the dashboard now shows one short line, such as **No overdue invoices found.**, instead of an empty table with column headings. The page is shorter, so the lists that do need you are easier to reach.
- **Before picture:** images/update-3/dashboard-empty-lists-before.png
- **After picture:** images/update-3/dashboard-empty-lists-after.png

### 10. Renew and Check Out buttons side by side
- **Category:** Dashboard
- **Type:** Design change
- **Page or module:** Dashboard (Leases Needing Attention)
- **Show to:** Management User
- **Details:** **RENEW LEASE** and **CHECK OUT LEASE** now sit side by side on each row instead of one above the other, so each lease takes less height and more leases fit on screen.
- **Before picture:** images/update-3/dashboard-renew-checkout-side-by-side-before.png
- **After picture:** images/update-3/dashboard-renew-checkout-side-by-side-after.png

### 11. Leases Not Yet Stamped on the dashboard
- **Category:** Dashboard
- **Type:** New
- **Page or module:** Dashboard (Leases Not Yet Stamped)
- **Show to:** Management User
- **Details:** A new **Leases Not Yet Stamped** list on the dashboard shows running leases whose agreement has no LHDN stamping certificate yet, oldest start date first. Click **UPLOAD STAMPING** to upload the certificate right there, and the lease leaves the list. It shows for anyone who can see **Leases Needing Attention**; the upload button needs the **Upload Stamping** permission.
- **Before picture:** images/update-3/dashboard-leases-not-yet-stamped-before.png
- **After picture:** images/update-3/dashboard-leases-not-yet-stamped-after.png

### 12. Sort the dashboard lists
- **Category:** Dashboard
- **Type:** New
- **Page or module:** Dashboard lists
- **Show to:** Management User
- **Details:** This covers **Leases Needing Attention**, **Leases Not Yet Stamped**, **Leases Pending Refund**, **Ongoing Maintenance** and **Overdue Invoices**. Click a column heading on any dashboard list, such as **End Date** or **Amount**, to sort by it. Click again to sort the other way, and a third time to go back to the normal order. Each list sorts on its own, and sorting keeps the month you picked.
- **Before picture:** images/update-3/dashboard-sort-columns-before.png
- **After picture:** images/update-3/dashboard-sort-columns-after.png

### 13. Lease Activity chart
- **Category:** Dashboard
- **Type:** New
- **Page or module:** Dashboard (Lease Activity)
- **Show to:** Management User
- **Details:** A new **Lease Activity** line chart in the right-hand panel of the dashboard, above the Properties, Units and Rooms cards, shows how many leases were **New**, **Renewed**, **Ended** and **Checked Out** in each month. Each type has its own line, so you can see which months are busiest. It shows the last 12 months up to this month, for example **Jan 26 – Dec 26**, or pick a **Start Year** and **End Year** to see whole years, and the label at the top right changes to match. Point at a month to see the numbers, and read the table below it for each type's total and busiest month.
- **Before picture:** images/update-3/dashboard-lease-activity-before.png
- **After picture:** images/update-3/dashboard-lease-activity-after.png
