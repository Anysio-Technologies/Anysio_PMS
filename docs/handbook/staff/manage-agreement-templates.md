---
book: staff
slug: manage-agreement-templates
title: Manage document templates
area: Leases
sort_order: 330
status: published
summary: Create and update the documents used for agreements, invoices, receipts and refunds.
sections:
  - open-the-templates: admin.document-templates.index, admin.document-templates.show
  - create-a-template: admin.document-templates.create
  - change-a-template: admin.document-templates.edit
---

Templates are the documents Anysio fills in for you: the tenancy **Agreement** chosen on a lease, and the **Invoice**, **Receipt** and **Refund** documents.

## Open the templates

1. In the top menu, open **Leases**.
2. Click **Agreement Templates**. The **Document Templates** page opens.

Use the tabs to show **All Templates** or one category. Each template shows its versions, which one is **(Active)**, the owner and when it was last changed.

- Click a template to preview it. Click a version number to preview that version.
- The preview shows the document as A4 pages. Each **Page Break** you add in the editor starts a new page, the same as when you print it.
- Click the printer icon to print it.

## Create a template

1. Click **Create New Template**.
2. Choose the **Owner** if asked, and enter the **Template Title** and **Version**.
3. Choose the **Category**.
4. Design the document in the editor. Use the variables to bring in lease, tenant and owner details.
5. Click **Save Template**.

A new template is saved as active.

- **Agreement**: you can keep many agreement templates active at the same time, for example a room tenancy and a shop lot tenancy. Every active agreement is offered when you create a lease, so staff choose the right one there. Saving a new agreement never switches off the others.
- **Invoice**, **Receipt** and **Refund**: Anysio uses the active one automatically, so each owner has one active template per category. If one is already active, Anysio asks first: **Confirm & Deactivate** makes the new one active and the old one inactive.

## Agreement variables

In the editor, select some text and use **+ Insert Variable...** to add a detail that Anysio fills in for each lease. Besides names, IC numbers, dates and amounts, agreements can use:

| Variable | Prints, for example |
|---|---|
| Tenant Address | The tenant's **Address**, or the **Company Address** for a company |
| Owner Address | The owner's address from the owner's profile |
| Premises Address (Unit/Room + Address) | 12A-G, Jalan Niaga 7, Taman Niaga, 31900 Kampar, Perak |
| Use of Premises | The **Use of Premises** entered on the lease |
| End Date Formatted | 31st October 2027 |
| Tenancy Term in Words | One (1) Year |
| Rent in Words | Ringgit Malaysia Eight Hundred Only |
| Security Deposit in Words, Utilities Deposit in Words, Total Deposit in Words | Ringgit Malaysia Two Thousand Only |

**Security Deposit** adds up the deposit charges whose name has "security" in it, and **Utilities Deposit** those with "utilities". **Total Deposit** adds up every deposit on the lease. A detail that is missing prints **Not recorded** or **N/A**.

## Invoice letterhead

To print your company's logo and details at the top of an invoice, drag the **Company Letterhead** block (under **Invoice Elements**) to the top of the invoice template. It shows the logo on the left and, on the right, the **Company Name** with its old SSM number, the **Company Address**, **TEL** and **EMAIL**.

The details come from the **Company Information** of the account that manages the lease (for an owner invoice, the account that manages the property, unit or room). Each new line you type in the **Company Address** prints as a new line. If no logo is uploaded, the logo space stays empty. If there is no company yet, the account's own name, phone and email are used.

You can also add these details one by one with **+ Insert Variable...**: **User Company Logo**, **User Company Name**, **User Old SSM Number**, **User New SSM Number**, **User Company Address**, **User Company Phone Number** and **User Company Email**.

## Change a template

Editing never changes a template that is already in use. It saves a new version.

1. Click the pencil icon on the template.
2. Make your changes.
3. Enter a **new version number**, such as 1.1.0. Each version number can be used once.
4. Click **Save New Version**.

Leases and invoices keep the version they were created with. Only new ones use the new version.

The platform admin's (admin@anysio.com) active **Invoice** and **Receipt** templates are used for subscription invoices and receipts. When the Anysio account is connected, they are also sent to Anysio by themselves each time you save or activate one, so subscription documents look the same in PMS and in Anysio.

## Choose the active version

Open the preview and tick **Set as Active** to make that version the one used for new documents. Only one version of the same template is active; the template's other versions become inactive.

For an **Invoice**, **Receipt** or **Refund** template, this also makes the owner's other template of that category inactive. Agreement templates stay as they are.

## Stop offering an agreement template

1. Open the preview of the active agreement template.
2. Tick **Set as Inactive**.

The template is no longer offered when you create a lease. Leases that already use it keep it. Tick **Set as Active** to offer it again. Invoice, receipt and refund templates have no **Set as Inactive**, because one must always be active: set another one as active instead.
