---
book: management
slug: staff-role-permissions
title: Staff role permissions explained
area: Administration
sort_order: 710
status: published
summary: What each staff role permission does when it is on and when it is off, module by module.
---

Every switch in a staff role, and what changes when it is **ON** or **OFF**. Step by step: [Set up staff roles](handbook:staff/set-up-staff-roles).

## How permissions work

- A switch works only if **both** your account and the staff member's role have it ON. If the platform administrator turns a permission off for your account, your staff lose it too, but their roles keep it saved.
- **tab** opens a module. When **tab** is OFF, the module disappears from the menu and its page shows "You have no permission", so the other switches of that module have little effect.
- When a switch is OFF, its button or field is hidden or read-only, and the server also refuses the action if someone tries it another way.
- Switches marked ↳ are steps inside a larger action, such as approving a refund inside checkout. Turn the larger action ON too, or the staff member can't reach them.
- After signing in, a staff member lands on the first page their role allows: Dashboard, Owners, Tenants, Properties, Leases, Invoices, Utilities, Staff, Service Requests, Templates or Settings, in that order. A role with none of these has no page to land on.
- Staff only ever see records of your own account.

## Profile menu

| Permission | When ON | When OFF |
|---|---|---|
| view package | **View Current Package** shows in the profile menu | The link is hidden |
| boost limit | **+ Boost Lease Capacity** shows, so they can buy more lease capacity | The button is hidden |
| setting | **Settings** shows in the profile menu and the Settings page opens. Each tab still needs its own switch below | Settings is hidden. Only the **Fee Types** and **Utility** tabs can still open, if their own switches are ON |

## Dashboard

| Permission | When ON | When OFF |
|---|---|---|
| tab | **Dashboard** shows in the menu and opens | The Dashboard is hidden and blocked. The staff member lands on the next allowed page instead |
| lease list | Shows leases ending soon and leases pending action, with their **Check Out** buttons | The section is hidden |
| pending refund list | Shows refunds waiting to be finished | The section is hidden |
| ongoing maintenance list | Shows open work orders. Also needs Maintenance **tab** and **view** to list them | The section is hidden |
| invoice list | Shows overdue and unpaid invoices, with **Record Payment** if that switch is ON | The section is hidden |
| property analysis | Shows the property occupancy card | The card is hidden |
| unit analysis | Shows the unit occupancy card | The card is hidden |
| room analysis | Shows the room occupancy card | The card is hidden |

## Owner

| Permission | When ON | When OFF |
|---|---|---|
| tab | **People → Owners** shows and the list opens | Owners is hidden and blocked, including bulk edit |
| create | **Add New Owner** shows and saving works. In bulk edit, new rows can be added | No Add button. Bulk edit can't add rows |
| edit | Owner details can be changed. In bulk edit, existing rows can be changed | Edit is hidden. In bulk edit, existing rows are read-only |
| bulk edit | The bulk edit grid opens. Also needs **tab** and **create** or **edit** | The bulk edit button is hidden and the grid is blocked |
| delete | **Deactivate** an owner (their login stops) and **Restore** them | The buttons are hidden |
| show | **Owner Details** opens, and owner names elsewhere are links | Owner names are plain text and the details page is blocked |

## Tenant

| Permission | When ON | When OFF |
|---|---|---|
| tab | **People → Tenants** shows and the list opens | Tenants is hidden and blocked, including bulk edit |
| create | **Add New Tenant** shows and saving works. In bulk edit, new rows can be added | No Add button. Bulk edit can't add rows |
| edit | Tenant details can be changed. In bulk edit, existing rows can be changed | Edit is hidden. In bulk edit, existing rows are read-only |
| bulk edit | The bulk edit grid opens. Also needs **tab** and **create** or **edit** | The bulk edit button is hidden and the grid is blocked |
| delete | Make a tenant inactive (only when no lease is still open) | The button is hidden |
| show | **Tenant Details** opens, and tenant names on leases, utilities, maintenance and invoices are links | Tenant names are plain text and the details page is blocked |
| view IC | The IC / passport photos and documents show and can be opened | The documents section is hidden and the files are blocked |
| modify bank details | Bank fields can be filled in on create, edit and bulk edit | Bank fields are hidden or read-only, and changes to them are not saved |

## Property, Unit and Room

| Permission | When ON | When OFF |
|---|---|---|
| property.tab | **Properties** shows and the list opens | Properties is hidden and blocked |
| property.create | **Add New Property** shows and saving works | No Add button |
| property.edit | Property details can be changed | Edit is hidden |
| property.delete | Remove and restore properties | The buttons are hidden |
| property.bulk edit | The property bulk edit grid opens | The grid is hidden and blocked |
| property.show unit | A property page opens with its units, and property names are links | Property names are plain text and the page is blocked |
| property.view room assets | The asset library opens | The asset library is blocked |
| unit.create / unit.edit / unit.delete | Add, change or remove units | The matching button is hidden |
| unit.show room | A unit page opens with its rooms | The unit page is blocked |
| room.create / room.edit / room.delete | Add, change or remove rooms | The matching button is hidden |
| room.show | A room page opens | The room page is blocked |

The **Invoices** card on property, unit and room pages also needs Invoice **tab**.

## Leases

| Permission | When ON | When OFF |
|---|---|---|
| tab | **Leases** shows and the list opens | Leases is hidden and blocked |
| show | A lease page opens, with its invoices and statement, and leases elsewhere are links | Lease links are plain text and the page is blocked |
| lease controller | **Create Lease** shows and saving works. **Renewing also needs this**, because a renewal saves as a new lease | No Create Lease, and renewals can't be saved |
| renew lease | **Renew Lease** shows on a lease. Also needs **lease controller** | The button is hidden |
| agreement template | **Templates** shows in the top menu and opens the document templates list, even without the Leases **tab** permission | The menu item is hidden and the list is blocked |
| upload stamping | Upload the LHDN stamping certificate, and **VIEW STAMPING** shows on the Leases list and lease page | Upload is hidden and blocked, and the column is hidden |
| view agreement | **View Agreement** and **View Refund Statement** show | The buttons are hidden |
| check out lease | **Check Out** shows on the Dashboard, the Leases list and the lease page, and opens the refund settlement | Check Out is hidden |
| ↳ add fee type | **Add Item** (Maintenance) and **Add Fee Type** (Deduction) buttons in the checkout **Add Charge** window | No add buttons there |
| ↳ add deduction item | Add or remove deductions in the Check Out window (with **Add Manual Invoice**, since each deduction is an invoice) | Deductions can't be added or removed |
| ↳ save draft | **Save as Draft** | Hidden and refused |
| ↳ set as pending | **Confirm & Set as Pending** | Hidden and refused |
| ↳ reject refund | **Return to Draft** on a pending refund | Hidden and refused |
| ↳ approve refund | **Approve Refund** | Hidden and refused |
| ↳ revoke refund approval | **Revoke Approval** | Hidden and refused |
| ↳ proceed refund | **Proceed to Refund**: record the payout | Hidden and refused |
| ↳ create refund adjustment | Add a post-refund adjustment invoice, void a settlement invoice, and correct water invoices on settled leases | All three are blocked |
| cancel lease | **Cancel Lease** | Hidden and refused |
| auto generate invoice | **Auto Generate Invoice** on a lease | Hidden and refused |
| add manual invoice | **Add Manual Invoice**, and recreate a missing charge invoice | Hidden and refused |

Give **save draft** and **set as pending** to the people who prepare refunds, and **approve refund** to someone else, so every refund is checked by two people.

## Invoice

| Permission | When ON | When OFF |
|---|---|---|
| tab | **Billing → Invoices**, the invoice statement and the Invoices card on property pages | All three are hidden and blocked |
| view invoice | Invoice documents open, also from water readings | The document link is hidden and blocked |
| view receipt | Receipts open | The receipt link is hidden and blocked |
| view payment proof | Payment slips tenants uploaded open | The slip link is hidden and blocked |
| void | **Void** an invoice | Hidden and refused |
| record payment | **Record Payment**, also from the Dashboard | Hidden and refused |
| ↳ edit penalty | The late penalty can be changed while recording a payment | The penalty is read-only |
| ↳ remove penalty | The **×** to remove the penalty | No × button |
| ↳ edit processing fee | The processing fee can be changed while recording a payment | The fee is read-only, and a changed fee is refused |
| ↳ remove processing fee | The fee can be removed | Removing it is refused |

## Fee types

| Permission | When ON | When OFF |
|---|---|---|
| view | **Settings → Fee Types** opens | The tab is hidden |
| create | **Add Fee Type** shows and saving works | No Add button. The **+** in checkout still works if Leases **add fee type** is ON |
| edit | **Edit**, including custom fee names and prices | Edit is hidden and refused |
| change status | The **Active** switch on each fee type | The switch is locked |
| delete | Delete a custom fee type that was never used | Hidden and refused |
| rent, deposit, utility, service, penalty, management | Fee types of that category show and can be used | Fee types of that category are hidden |
| invoice | Invoice fee types show, and the **+** in the manual invoice window | Hidden, and no + there |
| item | Item fee types show and can be picked in maintenance and checkout deductions | Items can't be picked there |

## Utilities

| Permission | When ON | When OFF |
|---|---|---|
| tab | **Billing → Utilities** opens. Every other Utilities switch needs it | Utilities is hidden and blocked |
| enter readings | **Enter Readings** opens and readings can be saved | Hidden and refused |
| manage meters | **Manage meters**: add, edit, delete meters and record meter events, plus the water meter fields on property forms | All of these are hidden and refused |
| reading history | **Reading History** and **Charge details** | Hidden and blocked |
| generate invoices | **Preview Invoices** and generate water invoices | Hidden and refused |
| manage charges | Split shared meters and make adjustments | Hidden and refused |
| correct invoices | Correct an issued water invoice (voids and replaces it) | Hidden and refused |
| tariff tab | The tariff link, and tariffs show in **Settings → Utility** | Tariffs are hidden |
| edit tariffs | Create, change, enable, disable and assign tariffs | Tariffs are view only (unless Settings **edit utility meter prices** is ON) |

## Trial Balance

| Permission | When ON | When OFF |
|---|---|---|
| tab | **Billing → Trial Balance** opens, with the transactions behind each account. Every other Trial Balance switch needs it | Trial Balance is hidden and blocked |
| print | **Print** shows | The button is hidden |
| mark day as checked | Enter the cash and bank money received and **Mark Day as Checked** | The form is hidden and refused. They still see who checked the day |
| manage accounts | **Accounts**: change account numbers and where each fee goes | Hidden and refused |

## Reports

| Permission | When ON | When OFF |
|---|---|---|
| tab | **Reports** shows in the top menu and opens. Every other Reports switch needs it | Reports is hidden and blocked |
| create | **Create Report** | Hidden and refused |
| edit | Edit the reports they made | Hidden and refused |
| delete | Delete the reports they made | Hidden and refused |
| share | Choose **Everyone in my company with report access** for a report | Their reports stay **Only me** |

A report never shows more than the role allows. Reports about invoices and payments need Invoice **tab**, leases need Leases **tab**, properties and units need Property **tab**, and maintenance needs Maintenance **tab** and **view**. The **IC number** column needs Tenant **view IC**. Printing needs Document template **print**.

## Document template

| Permission | When ON | When OFF |
|---|---|---|
| create | **Create New Template**, also in the profile menu | Hidden and refused |
| preview | Click a template to preview it | Preview is blocked |
| print | The **Print** buttons, also in agreement and invoice previews, the invoice statement and reports | Print buttons are hidden |
| edit | Save a new version of a template | Hidden and refused |
| set active document | **Set as Active** on a template version, and **Set as Inactive** on an agreement, statement or report template. With **view invoice**, also **Invoice Format** in the invoice preview | All are hidden and refused |

## Service request

| Permission | When ON | When OFF |
|---|---|---|
| tab | **Operations → Service Requests** opens to read tenant conversations, and "Customer Service" links on maintenance work | Hidden and blocked, and those links are plain text |
| reply | Send messages and attachments | The conversation is read-only |

## Maintenance

| Permission | When ON | When OFF |
|---|---|---|
| tab | Together with **view**: **Operations → Maintenance** shows and opens | The menu link is hidden and the page is blocked |
| view | Together with **tab**: work orders and their details show | With tab but without view, only the **History** button shows |
| create | **Add New Maintenance**, and **Create Maintenance** from a conversation | Hidden and refused |
| edit | **Edit Maintenance** | Hidden and refused |
| assign | **Assign Contractor** / **Change Contractor** | Hidden and refused |
| complete | **Complete** a work order | Hidden and refused |

## Staff

| Permission | When ON | When OFF |
|---|---|---|
| tab | **People → Staff** shows and the list opens | Hidden and blocked |
| create | **Add New Staff**, also from the assign-contractor window | Hidden and refused |
| edit | Change staff details, role and Active / Inactive | Hidden and refused |
| delete | Delete a staff member and their login | Hidden and refused |
| show | **Staff Details** opens | The details page is blocked |

## Settings

| Permission | When ON | When OFF |
|---|---|---|
| payment tab | The **Payment** tab | The tab is hidden |
| late payment setting | See **Late Payment Penalty** and **Processing Fee** | The section is hidden |
| edit late payment | **Edit** / **Save** for that section | View only, and saving is refused |
| payment collection setting | See the wallet policy (**Auto-pay Invoices from User Wallet**) and **Owner Auto Invoices** | The section is hidden |
| edit payment collection | Change and save those | View only, and saving is refused |
| lease tab | The **Lease** tab | The tab is hidden |
| recurring invoice setting / edit recurring invoice | The **Invoice** tab: see / change **Recurring Invoice Settings** and **Due Date** | Tab hidden / view only |
| pending renewal setting / edit pending renewal | See / change **Pending Renewal Settings** | Hidden / view only |
| agreement fields setting / edit agreement fields | See / change **Agreement Fields** on the Lease tab (which unit floors and unit types use **Use of Premises**) | Hidden / view only |
| place names setting / edit place names | See / change **Property, Unit and Room Names** on the System tab (road number after names) | Hidden / view only |
| utility tab | The **Utility** tab with water tariffs and **Who Pays the Water Bill** | The tab is hidden |
| edit utility meter prices | Change water tariffs | Tariffs are view only (unless Utilities **edit tariffs** is ON) |
| manage passkeys | Add and remove their own passkeys for device sign-in, and the passkey setup prompt | No passkey section or prompt |
| user role tab | The **Staff Role Permissions** tab | The tab is hidden |
| create new role | **Create Role**, also the "create role" option on the staff form | Hidden and refused |
| edit user role | Change a role's switches | Roles are view only |
| delete user role | Delete a role | Hidden and refused |
| system tab | Platform administrator only; can't be given to staff | Always off for staff |

Be careful with **user role tab** and **edit user role**: a staff member with them can change what every role, including their own, is allowed to do.
