---
book: staff
slug: publish-release-notes
title: Publish release notes
area: Handbook
sort_order: 910
status: published
summary: Write an update of What's New, add before and after pictures, pick who sees each change, and publish it. Super admin only.
sections:
  - find-an-update: admin.releases.index
  - write-an-update: admin.releases.create, admin.releases.edit
  - preview-and-publish: admin.releases.show
---

Only the super admin writes release notes. Readers see them in [What's New](handbook:staff/see-whats-new).

## Find an update

1. Open **Administration → Release Notes**.
2. Drafts come first, then published updates, newest first.
3. Search by update number or title. Use **Advanced** to show only drafts or only published updates.
4. Click **Edit** to change an update, or **Preview** to see it as readers do.

## Write an update

1. Click **New Update**, or **Edit** on a draft. **Update No.** can stay empty: the next number, such as **3**, is given when you publish. You can type a number yourself. Use whole numbers (1, 2, 3…); each number can be used once. This is the update number users see, not the system version.
2. Enter a **Title** and, if you like, a short **Summary**.
3. Click **+ Add Change** for each change, and fill in:
   - **Category**, such as **Lease**, **Lease Check Out**, **Refund**, **Invoice** or **Maintenance**. What's New groups the changes of an update by category.
   - **Type**: **New**, **Improved**, **Design change** or **Fixed**.
   - **Page or module**, such as **Invoices**.
   - **Title** and **Details**. Details can use **bold** and lists.
   - **Show to**: tick **System Admin** (only you, the super admin), **Management User** (agent and owner admins and their staff), **Tenant** and/or **Owner**. Each reader only sees the changes ticked for them.
   - **Before picture** and **After picture** for a page that looks different. JPG, PNG or WEBP, up to 2 MB. Large photos are made smaller for you. Add at most 20 new pictures in one save; save, then add more.
4. Use the arrows to change the order, or **Remove** to take a change out.
5. To take away a saved picture, tick **Remove saved picture**, or pick a new file to replace it.

If a save fails, pictures you picked are not kept. Pick them again before saving.

## Updates loaded from files

The developer writes each update in a file, `docs/whats-new/update-N.md`. Running `php artisan db:seed --class=WhatsNewSeeder` adds them to Release Notes as drafts, with their changes and pictures.

- Check the draft, then **Publish** it here.
- Running the seeder again refreshes a draft only if nobody saved it here yet. A published update, or a draft you saved, is never changed.

## Preview and publish

- **Save Draft** keeps the update hidden from readers. You can save a draft before adding any change.
- **Preview** shows every change, as readers will see it.
- **Publish** shows the update in What's New. It needs at least one change. Readers get a red number on the sparkle icon until they open What's New.
- Editing a published update keeps its date, so readers are not told about it again.
- **Unpublish & Save Draft** hides a published update. Publishing it again gives it a new date.
- **Delete** on the list removes the update and its pictures for good.
