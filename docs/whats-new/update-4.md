# Update 4: Maintenance payments

Changes made after Update 3. Not on the server yet.

**Title:** Maintenance payments
**Summary:** Maintenance for outsiders, staff roles when assigning, and choosing who pays when a job is completed, with an invoice for the tenant.

**Show to**: "System Admin" is the platform super admin; "Management User" means agent and owner admins and their staff.

---

### 1. Maintenance for outsiders
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Maintenance (Add New Maintenance)
- **Show to:** Management User
- **Details:** **Create Maintenance** has a new **Maintenance For** choice. Keep **Managed Property** (the default) for a property, unit or room you manage. Choose **Outsider** when someone whose place you do not manage asks you to do a job, such as fixing a light bulb, and enter their **Customer Name**, **Customer Phone** and **Customer Address** instead of picking a property. Outsider jobs show the customer with an **Outsider** tag in the Maintenance list and on **Maintenance Details**, can be found by the customer's name or phone, and are assigned and completed like any other work order. The location box is now called **Exact location (for example, bedroom ceiling)**.
- **Before picture:** images/update-4/maintenance-outsider-before.png
- **After picture:** images/update-4/maintenance-outsider-after.png

### 2. Staff role shown when assigning a contractor
- **Category:** Maintenance
- **Type:** Improved
- **Page or module:** Maintenance (Assign Contractor)
- **Show to:** Management User
- **Details:** In **Assign Contractor** and **Change Contractor**, each staff member in the **Staff** list now shows their role in brackets after their name, for example **Ahmad Faiz (Technician)**, so you can pick the right person for the job. Staff you add with **Add New Staff** show their role too.
- **Before picture:** images/update-4/maintenance-assign-staff-role-before.png
- **After picture:** images/update-4/maintenance-assign-staff-role-after.png

### 3. Choose who pays when completing maintenance
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Maintenance (Confirm completion)
- **Show to:** Management User
- **Details:** When you complete a work order, after adding evidence you now choose **Who Pays**. For a property, unit or room you manage, pick **Owner** or **Tenant**. Outsider jobs are filled in as **Outsider**, and jobs from a checkout refund as **Tenant**. Your choice shows as **Who Pays** on **Maintenance Details** and in **Dates & Activity**.
- **Before picture:** images/update-4/maintenance-who-pays-before.png
- **After picture:** images/update-4/maintenance-who-pays-after.png

### 4. Charge the tenant for maintenance
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Maintenance (Confirm completion)
- **Show to:** Management User
- **Details:** When you complete a job and choose **Tenant** under **Who Pays**, the window shows the **Tenant's Lease** (the lease that was running there on the day the job was reported) and a **Charge Amount (RM)** that starts at the job's cost (price × quantity). You can change it, or enter 0 to not charge. On confirm, a **Maintenance** invoice is created on that lease. Record the payment or void it like any invoice; if it is still unpaid at checkout, it is taken from the deposit. **Maintenance Details** now shows the charge and the invoice with its status, and the Maintenance list has a **Completed, not paid** filter.
- **Before picture:** images/update-4/maintenance-tenant-invoice-before.png
- **After picture:** images/update-4/maintenance-tenant-invoice-after.png

### 5. Price for each maintenance item
- **Category:** Maintenance
- **Type:** Improved
- **Page or module:** Maintenance (Create Maintenance, Edit Maintenance)
- **Show to:** Management User
- **Details:** When you add a work order, a **Price (RM)** box now sits next to **Quantity**. Picking an item fills in its sale price, and you can change it if this job costs more or less. The total (price × quantity) shows under the fields. You can also change the price in **Edit Maintenance**. **Maintenance Details** shows it as **Cost**, for example RM 95.00 × 2 = RM 190.00, and the tenant's Charge Amount starts at this cost.
- **Before picture:** images/update-4/maintenance-item-price-before.png
- **After picture:** images/update-4/maintenance-item-price-after.png

### 6. Tidier Create Maintenance window
- **Category:** Maintenance
- **Type:** Design change
- **Page or module:** Maintenance (Create Maintenance)
- **Show to:** Management User
- **Details:** The note at the top of **Create Maintenance** ("Choose Managed Property ... or Outsider ...") has moved into the **i** icon beside **Maintenance For**. Point at or tap the icon to read it. The window is shorter, so the fields start higher up.
- **Before picture:** images/update-4/maintenance-for-tooltip-before.png
- **After picture:** images/update-4/maintenance-for-tooltip-after.png

### 7. Record payment or void from Maintenance
- **Category:** Maintenance
- **Type:** Improved
- **Page or module:** Maintenance (list and Maintenance Details)
- **Show to:** Management User
- **Details:** When a completed job has an unpaid tenant invoice, **Record Payment** and **Void** buttons now show under **Invoice** on **Maintenance Details** and in the **Actions** column of the Maintenance list. They open the same windows as on the lease and invoice pages, so you no longer need to go to the lease page to collect the money. A paid invoice only shows **Void**.
- **Before picture:** images/update-4/maintenance-record-payment-before.png
- **After picture:** images/update-4/maintenance-record-payment-after.png

### 8. See who paid in the Maintenance list
- **Category:** Maintenance
- **Type:** Improved
- **Page or module:** Maintenance (list)
- **Show to:** Management User
- **Details:** After a job is completed, the **Source** column now shows who pays. For **Tenant** it shows the tenant's name and the lease that was charged, both linked to their pages. For **Owner** it shows the owner of the property, unit or room, linked to the owner's page. For **Outsider** it shows the customer's name.
- **Before picture:** images/update-4/maintenance-source-payer-before.png
- **After picture:** images/update-4/maintenance-source-payer-after.png

### 9. Choose which invoices must be paid oldest first
- **Category:** Invoice
- **Type:** New
- **Page or module:** Settings (Invoice tab)
- **Show to:** Management User
- **Details:** A new **Pay Older Invoices First** card in **Settings → Invoice** lets you pick, in one box, which invoices must be paid in date order: Rent, Deposit, One-time charges, Water bills, Manual invoices, Maintenance and Post-refund adjustments. A selected invoice cannot be paid while an older selected invoice on the same lease is still unpaid (you see "Earlier outstanding invoices must be settled first."). Invoice types not selected can be paid at any time. All types are selected to start, so nothing changes until you remove one. For example, keep only Rent to collect rent month by month and take maintenance or water payments separately. Deposits, one-time charges and water bills now also show as their own invoice types.
- **Before picture:** images/update-4/pay-older-invoices-first-before.png
- **After picture:** images/update-4/pay-older-invoices-first-after.png

### 10. Charge a maintenance job again after a mistake
- **Category:** Maintenance
- **Type:** New
- **Page or module:** Maintenance (list and Maintenance Details)
- **Show to:** Management User
- **Details:** If a maintenance invoice was wrong (wrong amount, wrong tenant or a payment recorded by mistake), **Void** it, then click the new **Charge Again** button on **Maintenance Details** (or the circular-arrow icon in the Maintenance list). Choose **Who Pays**, the lease and the **Charge Amount** again and click **Create new charge** to raise a new invoice. The voided invoice stays in the history. Any money paid on it is in the tenant's wallet, so tick **Apply Wallet** when you record the payment on the new invoice.
- **Before picture:** images/update-4/maintenance-charge-again-before.png
- **After picture:** images/update-4/maintenance-charge-again-after.png

### 11. See a tenant's invoices on Tenant Details
- **Category:** Tenant
- **Type:** Improved
- **Page or module:** Tenants (Tenant Details)
- **Show to:** Management User
- **Details:** **Tenant Details** now has an **Invoices** list under **Lease Agreements**. It shows every invoice from all of the tenant's leases, newest first, 5 per page, with the property, unit or room of each lease. You can open the invoice and receipts, record a payment or void an invoice from here, the same as on the lease page. It only shows to staff whose role may open invoices.
- **Before picture:** images/update-4/tenant-invoices-before.png
- **After picture:** images/update-4/tenant-invoices-after.png

### 12. Keep many agreement templates active
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Document Templates (Agreement Templates)
- **Show to:** Management User
- **Details:** You can now keep many agreement templates active at the same time, for example a room tenancy and a shop lot tenancy. Creating a new agreement template no longer switches off the one you already have, and every active agreement is offered when you create a lease. To stop offering one, open its preview and tick the new **Set as Inactive**; tick **Set as Active** to offer it again. Leases that already use it keep it. Invoice, receipt and refund templates still have one active template each, because Anysio uses them automatically.
- **Before picture:** images/update-4/multiple-active-agreements-before.png
- **After picture:** images/update-4/multiple-active-agreements-after.png

### 13. Tenant address
- **Category:** Tenant
- **Type:** New
- **Page or module:** Tenants (Create Tenant, Edit Tenant, Tenant Details)
- **Show to:** Management User
- **Details:** Individual tenants now have an **Address** box under **Occupation** when you add or edit them, and it shows on **Tenant Details**. Agreements print it wherever the template uses the tenant's address. For a corporate tenant, agreements use the **Company Address** instead.
- **Before picture:** images/update-4/tenant-address-before.png
- **After picture:** images/update-4/tenant-address-after.png

### 14. Use of premises on a lease
- **Category:** Lease
- **Type:** New
- **Page or module:** Leases (Create Lease, Renew Lease, lease page)
- **Show to:** Management User
- **Details:** When you create or renew a lease you can enter the **Use of Premises**, for example Residential, Retail shop or Fish farming. Agreements print it wherever the template uses it, and it shows under **Financials & Term** on the lease page. On a renewal, leave it empty to keep the current use.
- **Before picture:** images/update-4/lease-use-of-premises-before.png
- **After picture:** images/update-4/lease-use-of-premises-after.png

### 15. More details for agreement templates
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Document Templates (agreement editor, Insert Variable)
- **Show to:** Management User
- **Details:** **+ Insert Variable...** in the template editor has new details for agreements: **Tenant Address**, **Owner Address**, **Unit Number**, **Premises Address** (unit or room number with its address), **Use of Premises**, **End Date Formatted** (31st October 2027), **Tenancy Term in Words** (One (1) Year), and **Rent**, **Total Deposit**, **Security Deposit** and **Utilities Deposit in Words** (Ringgit Malaysia Eight Hundred Only). **Security Deposit** now only adds up deposits named "security", and **Utilities Deposit** those named "utilities", the same as the preview when you create a lease; **Total Deposit** still adds up every deposit.
- **Before picture:** images/update-4/agreement-variables-before.png
- **After picture:** images/update-4/agreement-variables-after.png

### 16. Open the tenant and owner from the lease page
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases → lease page (Tenant Details, Owner & Compliance)
- **Show to:** Management User
- **Details:** On the lease page, the tenant's name under **Tenant Details** and the owner's name under **Owner & Compliance** are now links. Click them to open the tenant's or owner's page. They are plain text for users without permission to open those pages.
- **Pictures:** none

### 17. Easier agreement template choice on Create Lease
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases → Create Lease
- **Show to:** Management User
- **Details:** The page title is now **Create Lease**. The **Agreements Template** field now works like the other dropdowns: you can type to search for a template. It still shows only your own templates and those of the chosen place's owner, and the list updates when you change the place.
- **Pictures:** none

### 18. Document previews show separate pages
- **Category:** Lease
- **Type:** Design change
- **Page or module:** Document previews (Leases, Document Templates)
- **Show to:** Management User
- **Details:** Agreement and refund previews now show the document as separate A4 pages with a gap between them. Every **Page Break** in the template starts a new page in the preview, the same as when you print, so you can check what goes on each page before printing. Numbered lists cut by a page break carry on with the right number on the next page.
- **Before picture:** images/update-4/preview-page-breaks-before.png
- **After picture:** images/update-4/preview-page-breaks-after.png

### 19. Add maintenance from the check-out window
- **Category:** Lease Check Out
- **Type:** Improved
- **Page or module:** Leases → Check Out Lease, Maintenance
- **Show to:** Management User
- **Details:** The check-out window has a new **+ Add Charge** button. For repairs or cleaning found at check-out, choose **Maintenance** in **Charge For**, then choose the item, quantity and price, describe the problem, and click **Add and Charge Tenant**. The work order is created for the tenant's room, unit or property, and its total is invoiced to the tenant at once and taken from the deposit. The job and its invoice show under **Maintenance Jobs** in the settlement, with any unpaid amount in red, and you can assign and complete it later in **Maintenance** without holding up the refund. Paying out the refund no longer creates a work order for every deduction item. Jobs made by earlier check-outs stay as they are.
- **Before picture:** images/update-4/checkout-maintenance-before.png
- **After picture:** images/update-4/checkout-charge-after.png

### 20. Check-out deductions are now invoices
- **Category:** Lease Check Out
- **Type:** Improved
- **Page or module:** Leases → Check Out Lease
- **Show to:** Management User
- **Details:** **+ Add Deduction Item** is replaced by **+ Add Charge** → **Deduction**, for charges that are not repairs, such as the last TNB or water bill, a lost key or a notice fee. Choose the fee type (the same Invoice fee types as **Add Manual Invoice**), enter the amount, add a note if you like, and click **Add and Charge Tenant**. An invoice is created for the tenant at once, so the charge shows on the lease's invoices and in your income records, and it is taken from the deposit. Deductions are listed under **Deductions** with their invoice number; click the **x** to void one; enter a reason and click **Confirm Void**. The **+ Add Fee Type** button above the settlement is gone; use **Add Item** (Maintenance) or **Add Fee Type** (Deduction) inside the Add Charge window instead. Adding or removing deductions needs both the **Add Deduction Item** and **Add Manual Invoice** permissions. Deduction items on refunds started earlier stay as they are.
- **Before picture:** images/update-4/checkout-deduction-invoice-before.png
- **After picture:** images/update-4/checkout-charge-after.png

### 21. One place to view a paid refund
- **Category:** Refund
- **Type:** Design change
- **Page or module:** Leases → lease page (Lease Progression)
- **Show to:** Management User
- **Details:** Once a refund is paid, the **VIEW REFUND** button under **Lease Progression** is removed. Open the refund with **VIEW REFUND STATEMENT** at the top of the lease page instead. Before payment, the button still reads **CHECK OUT** or **CONTINUE REFUND**.
- **Pictures:** none

### 22. Modify Lease from the Leases list
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases list, tenant page and room page (ACTIONS menu)
- **Show to:** Management User
- **Details:** The **ACTIONS** menu on a current lease now has **Modify Lease**. It opens the **Modify Lease** window right on the list, so you don't have to open the lease first. **Modify Lease** is hidden once a lease is complete (checked out and the refund is paid). Once a refund is paid, **View Refund** is no longer in the menu: use **View Refund Statement** instead.
- **Pictures:** none

### 23. Renewing a lease fills in more for you
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases → Renew Lease
- **Show to:** Management User
- **Details:** When you click **Renew Lease**, the **Start Date** is now filled in with the day after the current lease ends, and **Agreements Template** picks the template the current lease uses. You can still change both. **Previous Deposits & Charges** now lists the selected lease's current charges and every deposit brought forward from its earlier terms, with the total. **Preview Template** on a renewal now shows the new Start Date and End Date you entered, not the current lease's dates. If you click **Preview Template** before choosing a template, a message tells you that no agreement template is selected yet.
- **Before picture:** images/update-4/renew-lease-prefill-before.png
- **After picture:** images/update-4/renew-lease-prefill-after.png

### 24. Use of Premises only for the units that need it
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Settings → Lease, Create Lease and Renew Lease
- **Show to:** Management User
- **Details:** **Use of Premises** is only needed for some places, such as shop lots. Go to **Settings → Lease → Agreement Fields**, click the edit button, choose the **Floors** and/or **Unit Types** that use it (for example floor G for shop lots), and click **Save Agreement Fields**. When you choose both, a unit must match both. You can also choose an **Agreement Template**: it is picked for you on **Create Lease** when you choose a matching unit or room (on **Renew Lease** the current lease's template is kept first). Leave it empty to let staff choose. Hover the **i** beside each label for help. On **Create Lease** and **Renew Lease**, agreement templates that print Use of Premises are now offered only for those units and their rooms, and the **Use of Premises** field shows when such a template is chosen. For every other place, those templates and the field are hidden. Leave both lists empty if no place uses it; the variable is then also hidden from the agreement template editor. Leases that already have a Use of Premises keep it.
- **Before picture:** images/update-4/premises-use-setting-before.png
- **After picture:** images/update-4/premises-use-setting-after.png

### 25. Cancel a lease that has unpaid invoices
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases → Cancel Lease
- **Show to:** Management User
- **Details:** Before, a lease with unpaid invoices could not be cancelled until you voided each invoice yourself. Now, when you click **Confirm** in **Cancel Lease** and the lease still has unpaid invoices, a **Void Unpaid Invoices?** window lists them: invoice number, items, total and unpaid amount, and the total unpaid. Click **Void All and Cancel Lease** to void them all and cancel the lease in one step, or **Back** to keep them. Any amount already paid on those invoices goes back to the tenant's wallet. You need the **Void** invoice permission to do this.
- **Before picture:** images/update-4/cancel-lease-unpaid-before.png
- **After picture:** images/update-4/cancel-lease-unpaid-after.png

### 26. See your cancelled leases
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases list
- **Show to:** Management User
- **Details:** Before, a lease disappeared from the **Leases** list once it was cancelled. Now there is a **View Cancelled Leases** link at the top right, just above the list, with the number of cancelled leases. Click it to list every cancelled lease; you can search and filter that list as usual. Click **Back to Active Leases** to return.
- **Before picture:** images/update-4/cancelled-leases-link-before.png
- **After picture:** images/update-4/cancelled-leases-link-after.png

### 27. Lease filters match the status you see
- **Category:** Lease
- **Type:** Improved
- **Page or module:** Leases list → Filters
- **Show to:** Management User
- **Details:** The **Status** filter now offers **Current**, **Pending Action**, **End** and **Check Out**, the same words shown in the Status column, so the filter finds exactly the leases you see with that status. A new **Refund Status** filter finds checked-out leases by their refund stage: **Not Started**, **Draft**, **Pending Approve**, **Approved, Awaiting Payment**, **Processing Payment**, **Refunded**, **Rejected** or **Cancelled**.
- **Before picture:** images/update-4/lease-status-filter-before.png
- **After picture:** images/update-4/lease-status-filter-after.png
