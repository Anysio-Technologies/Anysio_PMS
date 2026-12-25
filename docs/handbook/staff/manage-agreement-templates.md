---
book: staff
slug: manage-agreement-templates
title: Manage document templates
area: Leases
sort_order: 330
status: published
summary: Create and update the documents used for agreements, invoices, maintenance invoices, receipts, refunds, statements and reports.
sections:
  - open-the-templates: admin.document-templates.index, admin.document-templates.show
  - write-a-template: admin.document-templates.create
  - change-a-template: admin.document-templates.edit
---

Templates are the documents Anysio fills in for you: the tenancy **Agreement** chosen on a lease, and the **Invoice**, **Maintenance Invoice**, **Receipt**, **Refund**, **Statement** and **Report** documents.

## Open the templates

In the top menu, click **Templates**. The **Document Templates** page opens.

Use the tabs to show **All Templates** or one category. Each template shows its versions, which one is **(Active)**, the owner and when it was last changed.

- Click a template to preview it. Click a version number to preview that version.
- The preview shows the document as A4 pages. Each **Page Break** you add in the editor starts a new page, the same as when you print it.
- Click the printer icon to print it.

## Write a template

Agreements, invoices, maintenance invoices, receipts, refunds, statements and reports are all written in the same editor.

1. Click **Create New Template**. The start window opens.
2. Choose the kind of document at the top: **Agreement**, **Invoice**, **Maintenance Invoice**, **Receipt**, **Refund**, **Statement** or **Report**.
3. Choose how to start:
   - **Simple outline** (agreement): the parties, tenancy details and signatures are in place, and you write the terms.
   - **Standard layout** (invoice, maintenance invoice, receipt, refund, statement and report): the Anysio design with its items and totals.
   - **Blank page**: type the document, or copy it in Word and paste it here.
   - **Copy one of your templates**: start from a template you already have.
4. Enter the **Template Title** and choose the **Owner** if asked.
5. Type on the page as you do in Word. The bar above the page has text styles, text colour, lists, tables and page breaks.
6. To add a detail that Anysio fills in, click where it should go, then click it in the list on the right: **Lease Details**, **Invoice Details**, **Maintenance Invoice Details**, **Receipt Details**, **Refund Details**, **Statement Details** or **Report Details**. Use the search box to find one, for example "rent".
7. Click **Preview** to see the A4 pages filled with sample details and your own company details.
8. Click **Save Agreement**, **Save Invoice**, **Save Maintenance Invoice**, **Save Receipt**, **Save Refund**, **Save Statement** or **Save Report**.

Anysio numbers the version for you. If you close the page before saving, your text is kept on that computer and offered the next time you open the page.

### Logo, letterhead and pictures

- **Company Logo** adds the logo of the company that manages the lease. Upload it under **Company Information**. Without a logo, no picture prints.
- **Letterhead** adds the logo, company name, SSM number, address, phone and email at the top of the first page.
- **Picture** adds a JPEG or PNG from your computer.
- Click a logo or picture to change its **Size** or delete it. Use the align buttons to move it left, centre or right.

### Numbers, tables and signatures

- Click **1. Numbers** to start a numbered list. Then choose the number style, such as 1, 1.1, 1.1.1 or (a), (b), (c), and use **Move in** and **Move out** for sub-clauses. **Start at** continues the numbers from an earlier list.
- Click **Table** to add a table. With the cursor inside it, you can add or delete rows and columns, hide its lines, or change the **Fill** colour of a cell.
- **Signatures** adds signing spaces for the owner and the tenant (agreement and refund).
- **Page Break** starts a new page.

## Items of an invoice, receipt, refund, statement or report

The **Standard layout** has a table with a marked row. Anysio replaces that row with the real charges, one line for each. Keep the row in the template: without it, the template can't be saved, because the charges would not print.

If you start from a blank page or delete the table, click **Items Table** to add it again. You can change the headings, the totals, the text and the colours around it.

## Maintenance invoice

Maintenance jobs can have their own invoice, different from rent and water invoices.

1. Click **Create New Template** and choose **Maintenance Invoice** at the top.
2. Choose **Standard layout**. It has your logo and company details, boxes for **JALAN**, **UNIT**, **INVOICE NO.** and **INVOICE DATE**, a numbered table with ruled rows, the total, a **Remark** box and **Prepared By**.
3. Change what you need, enter the **Template Title** and click **Save Maintenance Invoice**.

Every new maintenance invoice then uses it, for tenants and for owners. Until you have one, maintenance invoices use your normal **Invoice** template. Invoices already created keep their old format until you change it. See [Change the format of an invoice](handbook:staff/find-an-invoice).

| Detail | Prints |
|---|---|
| Jalan No. | The road number in the address of the unit or property, for example 6. It prints a dash when the address has none |
| Unit No. | The unit number, for example 61-1-8. For a room, the unit and the room. For a whole property, its name |
| Prepared By | The person who created the invoice |
| Remarks | The **Remark on the invoice** entered when the invoice was created, or the job numbers when it was left empty |

If a charge can't be divided evenly by its quantity, the line prints quantity 1 with the full amount, and the quantity shows after the item name, for example **Door hinge x 3**.

## Statement

A statement template is used when you click **PRINT** in the **Invoice Statement** window. Your account already has one, **Standard Statement**. Edit it to change the title or add your bank details, a note or a signature.

1. Open the **Statement** tab and click the pencil on **Standard Statement**.
2. Change what you need. Type a note or payment details under the table. Click a detail in the list on the right to add it, for example **Owner Name** or **Balance Due**.
3. Click **Save New Version**. The next statement you print uses it. To go back, set the old version as active.

To add another one, click **Create New Template**, choose **Statement**, then **Standard layout**. You can keep several, for example one for owners and one for tenants. Staff choose one each time they print. See [Find and check invoices](handbook:staff/find-an-invoice).

The marked row prints the balance brought forward, every charge and payment, and the total.

| Detail | Prints |
|---|---|
| Unit | The unit number, for example 17-D-2. For a room, the unit and the room |
| Name and Contact Number | The owner of the unit, with any co-owners. On the statement of a lease, or with **Billed To** set to **Tenant**, the tenant |
| Mailing Address | The address of the unit |

If the unit has no owner, the people billed are named. If you set every statement template as inactive, Anysio prints with its original layout.

## Report

A report template is used when you click **PRINT** on a report. Your account already has one, **Standard Report**, with your letterhead, the report name and its filters. Edit it to change the letterhead or add your own text.

The marked row prints the charts and the list, with subtotals and the total. The columns come from the report, so the template has none of its own.

| Detail | Prints |
|---|---|
| Report Name | The name of the report, for example Monthly Rental Report |
| Date and Filters Used | The date and the filters of the report |
| Number of Records | How many records are in it, for example 12 invoices |
| Printed By and Print Date | The person who printed it, and the day |

A report with more than 7 columns prints on a sideways page by itself. See [View and print a report](handbook:staff/view-a-report).

## Which templates are active

A new template is saved as active.

- **Agreement**: you can keep many agreement templates active at the same time, for example a room tenancy and a shop lot tenancy. Every active agreement is offered when you create a lease, so staff choose the right one there. Saving a new agreement never switches off the others.
- **Statement** and **Report**: you can also keep many active. Each one is offered when you print a statement or a report.
- **Invoice**, **Maintenance Invoice**, **Receipt** and **Refund**: Anysio uses the active one automatically, so each owner has one active template per category. If one is already active, Anysio asks first: **Confirm & Deactivate** makes the new one active and the old one inactive.

## Agreement variables

Click a detail in **Lease Details** to add it to an agreement. Besides names, IC numbers, dates and amounts, agreements can use:

| Variable | Prints, for example |
|---|---|
| Tenant Address | The tenant's **Address**, or the **Company Address** for a company |
| Owner Address | The owner's address from the owner's profile |
| Property Name, then Full Address | 23-1-1, Jalan Niaga 7, Taman Niaga, 31900 Kampar, Perak. **Full Address** alone has no unit or room number, so use both for the **Demised Premises** |
| Premises Address (Unit/Room + Address) | 12A-G, Jalan Niaga 7, Taman Niaga, 31900 Kampar, Perak |
| Use of Premises | The **Use of Premises** entered on the lease |
| End Date Formatted | 31st October 2027 |
| Tenancy Term in Words | One (1) Year |
| Rent in Words | Ringgit Malaysia Eight Hundred Only |
| Security Deposit in Words, Utilities Deposit in Words, Total Deposit in Words | Ringgit Malaysia Two Thousand Only |

**Security Deposit** adds up the deposit charges whose name has "security" in it, and **Utilities Deposit** those with "utilities". **Total Deposit** adds up every deposit on the lease. On a renewed lease, all three also count the deposits brought forward from the earlier terms, plus any deposit added on the new term. A detail that is missing prints **Not recorded** or **N/A**.

## Invoice letterhead

To print your company's logo and details at the top of an invoice, click at the top of the invoice template, then click **Letterhead**. It shows the logo on the left and, on the right, the **Company Name** with its old SSM number, the **Company Address**, **TEL** and **EMAIL**.

The details come from the **Company Information** of the account that manages the lease (for an owner invoice, the account that manages the property, unit or room). Each new line you type in the **Company Address** prints as a new line. If no logo is uploaded, no picture prints. If there is no company yet, the account's own name, phone and email are used.

You can also add these details one by one from **Invoice Details**, under **User (your company)**: **User Company Logo**, **User Company Name**, **User Old SSM Number**, **User New SSM Number**, **User Company Address**, **User Company Phone Number** and **User Company Email**.

## Change a template

Editing never changes a template that is already in use. It saves a new version.

1. Click the pencil icon on the template.
2. Make your changes.
3. Click **Save New Version**. Anysio gives the new version its number.

Leases and invoices keep the version they were created with. Only new ones use the new version.

### Change an older template

Templates made in the old editor keep working and print the same as before. When you edit one, you see the note **Check this document before you save**. Nothing changes until you save.

1. Click the pencil icon.
2. Click **See Current Version** and **See New Version** to compare them. Some layouts can look a little different, so check the whole document.
3. Correct what you need, then click **Save New Version**.

The old version is kept. To go back to it, open the preview, click the old version number and tick **Set as Active**.

The platform admin's (admin@anysio.com) active **Invoice** and **Receipt** templates are used for subscription invoices and receipts. When the Anysio account is connected, they are also sent to Anysio by themselves each time you save or activate one, so subscription documents look the same in PMS and in Anysio.

## Choose the active version

Open the preview and tick **Set as Active** to make that version the one used for new documents. Only one version of the same template is active; the template's other versions become inactive.

For an **Invoice**, **Maintenance Invoice**, **Receipt** or **Refund** template, this also makes the owner's other template of that category inactive. Agreement, statement and report templates stay as they are.

## Stop offering an agreement, statement or report template

1. Open the preview of the active template.
2. Tick **Set as Inactive**.

The template is no longer offered when you create a lease, or print a statement or report. Leases that already use it keep it. Tick **Set as Active** to offer it again. Invoice, maintenance invoice, receipt and refund templates have no **Set as Inactive**, because one must always be active: set another one as active instead.
