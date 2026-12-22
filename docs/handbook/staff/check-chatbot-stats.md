---
book: staff
slug: check-chatbot-stats
title: Check the chatbot stats
area: Administration
sort_order: 720
status: published
summary: See what people ask the Anysio Assistant, which questions it could not answer, and how many tokens it uses. Super admin only.
sections:
  - read-the-numbers: admin.chatbot-stats.index
  - open-a-question: admin.chatbot-stats.show
  - decide-what-to-build-next: admin.chatbot-requests.index
---

Only the super admin can open **Chatbot Stats**. It shows how people use the [Anysio Assistant](handbook:staff/ask-the-assistant).

## Read the numbers

1. Open **Administration → Chatbot Stats**.
2. Choose **Last 7 days**, **Last 30 days** or **Last 90 days**.
3. The boxes at the top show:
   - **Questions** and **People**: how many questions were asked, and by how many people.
   - **Not answered**: no handbook chapter matched and no record was looked up.
   - **Needs data**: the question was about a record the assistant has no way to look up.
   - **Record lookups**: how often it checked a lease or invoice.
   - **Tokens**: how much the AI was used. The AI service charges by tokens, so a higher number costs more.

## Improve the answers

- **Questions it could not answer**: add or extend a handbook chapter about these. See [Write handbook chapters](handbook:staff/write-handbook-chapters).
- **Questions that needed record data**: pass these to the developer, who can add a new lookup.
- **Most asked questions**: what people find hard. The page they ask about may need to be clearer.

The assistant reads new and changed chapters only after the developer runs `php artisan chatbot:ingest-handbook`.

## Open a question

1. Under **Recent questions**, click a question.
2. You see the full answer, who asked, the records it looked up, the chapters it used and the **Tokens used**.

A dash under **Tokens** means the number was not recorded. Questions are deleted after 90 days.

## Decide what to build next

1. Open **Administration → Chatbot Requests**.
2. If there are new questions, click **Group them**. The AI puts questions that ask for the same thing together.
3. Each line shows what people wanted, how often, how many companies asked, and what it would take. Click a line to read the questions.
4. Choose a **Decision**, such as **Build next** or **Will not build**, and click **Save**.

This is only a list for you. Nothing is built or switched on by itself.
