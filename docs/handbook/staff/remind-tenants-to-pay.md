---
book: staff
slug: remind-tenants-to-pay
title: Remind tenants to pay
area: Billing
sort_order: 207
status: published
summary: See who is behind on payment, review a reminder for each tenant and send it.
sections:
  - see-who-is-behind: admin.payment-reminders.index
---

The Payment Reminders page lists every tenant with an invoice past its due date. Nothing is sent to a tenant until you review it and press send.

## See who is behind

In the top menu, open **Billing → Payment Reminders**. Tenants who are the most days late come first.

- The boxes at the top show how much is owed: **All overdue**, **1 to 7 days**, **8 to 30 days** and **Over 30 days**. Click one to see only those tenants. The days are counted from the due date of the oldest unpaid invoice.
- **Overdue Invoices** lists each invoice with its due date and what is left to pay. All types count, such as rent, water and penalties. Charges added at check-out are left out, because they come off the deposit.
- **Last Reminder** shows when the tenant was last reminded and by whom.

Search by tenant, place or invoice number.

## Choose who to remind

Tenants are ticked for you, except when there is a reason to wait:

- They were reminded in the last 7 days.
- **Payment proof to check**: they uploaded a payment slip that nobody has checked yet. Check it first. See [Record a payment](handbook:staff/record-a-payment).
- **Checked out, refund open**: the money may come off their deposit.

You can still tick them yourself. **WhatsApp only** means the tenant can't be reached in the app, for example because they turned notifications off. **Can't be reached** means there is no phone number on their record either.

## Review and send

1. Click **Review Reminders**. You see one message for each ticked tenant.
2. Pick **English**, **中文** or **Bahasa Melayu**. The page remembers the language you last used for each tenant.
3. Edit the message if you want to. The name, place, amount, days and invoice numbers are already filled in.
4. Click **Remove** to leave a tenant out.
5. Click **Send Reminders** to send them in the Anysio app, or use WhatsApp for one tenant at a time.

Each tenant gets the message in their Anysio notifications, and an alert on their phone or browser if they turned alerts on. The alert does not show the amount. If a tenant paid while you were reviewing, that reminder is not sent and the page tells you.

## Use WhatsApp

1. Under a message, click **Open WhatsApp**. A chat with that tenant opens with the message filled in.
2. Press send in WhatsApp. Anysio does not send it for you.
3. Go back to Anysio and carry on with the next tenant. Click **Done** when you finish.

It uses the phone number on the tenant's record, shown under the message. If Anysio can't tell the country code, for example because the first 0 is missing, it shows the number as saved and WhatsApp asks you to choose the contact. To fix it, correct the number on the tenant's page. A tenant you opened in WhatsApp is left out of **Send Reminders**, so they don't get it twice. The history says **Opened in WhatsApp**, because Anysio can't see whether you pressed send there.

## See past reminders

Click the date under **Last Reminder**. Each reminder shows who sent it, the exact message, and whether its invoices are **Settled** or how much is **still owed**.

## Change the wording

1. Click **Edit Templates**.
2. Pick the days overdue and the language.
3. Change the text. The system fills in **:tenant**, **:place**, **:amount**, **:days**, **:invoices** and **:sender**. Every message must keep **:place** and **:amount**. A mistyped word, such as **:amout**, is refused and the page tells you which one.
4. Choose the **Language for new tenants**.
5. Click **Save Templates**.

**Use standard wording** puts back the original text of the message you have open. Click **Save Templates** to keep it. Templates are shared by everyone in your account, so only people with the **edit reminder templates** permission see **Edit Templates**.
