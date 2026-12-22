---
book: management
slug: overview-assistant
title: Anysio Assistant overview
area: Getting started
sort_order: 110
status: published
summary: What the AI chat box can answer, what each user can see through it, and its limits.
---

The **Anysio Assistant** is a chat box on the pages of Anysio. Users open it with the round **chat button** at the bottom right. It answers from this handbook. On the Agent plan it also works with some lease and invoice records.

## Plans

The super admin sets a plan for each company in [Chatbot Tools](handbook:staff/manage-chatbot-tools):

| Plan | What the company gets |
|---|---|
| **Off** | Its staff, owners and tenants don't see the assistant |
| **Basic** | Answers from the handbook only. This is the plan until another one is chosen |
| **Agent** | Also looks up records, fills in the Create Tenant form, reads photos and shows staff a list of what needs them today |

The rest of this chapter about records, forms and photos is for the Agent plan.

## Who sees what

- Each user gets answers only from the handbook books they may read. A tenant gets the Tenant Guide, never staff or management chapters.
- Staff can look up only records of their own company that their role may open. What is owed on a lease needs permission to view invoices. See [Staff role permissions](handbook:management/staff-role-permissions).
- The list of vacant places needs permission to open the **Property** page.
- When staff open the chat, **Today** lists late invoices, ended leases and leases that end in the next 60 days. Each line needs the same permission as the lookup. Tenants and owners don't get this list.
- Tenants can look up only their own leases and invoices.
- Owners get answers from the Owner Guide. The assistant does not look up records for them.

## Rules

- It can look up records and can fill in the **Create Tenant** form for a user to check. It never saves, changes, voids or pays anything by itself: the user presses **Save Tenant**.
- It fills in a form only for users whose role may create tenants. IC, passport and bank details are always typed by the user.
- The super admin can switch each of these off in [Chatbot Tools](handbook:staff/manage-chatbot-tools).
- Each user can ask 50 questions a day, unless your system uses another limit.
- Each Agent company has a number of lookups, photos and form fills a month, 300 unless the super admin set another number. After that the assistant only answers from the handbook until the 1st of the next month.
- Users can send a photo, such as a receipt or an error screenshot. The AI reads it, and Anysio keeps what it read but not the photo. It doesn't read IC or passport details.
- Answers are written by AI and can be wrong. Check amounts on the page before acting on them.

## Privacy

- To write an answer, Anysio sends the question, the matching handbook text and any record it looked up to outside AI services.
- Questions and answers are kept for 90 days. The super admin can read them in [Chatbot Stats](handbook:staff/check-chatbot-stats).
- Questions and lookups are also written to the **Audit Log**.

How to use it: [Ask the Anysio Assistant](handbook:staff/ask-the-assistant).
