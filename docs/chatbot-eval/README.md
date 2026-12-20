# Chatbot question sets

One JSON file per handbook book, generated from the published chapters in `docs/handbook/`: each
chapter's title asked as a question, and the chapter it should find. They check that the chatbot finds
the right chapter after a change to the handbook, the chatbot package or its settings.

```bash
# Documents only: no Claude calls, only the embeddings of the questions (cheap).
php artisan chatbot:eval docs/chatbot-eval/staff.json --system=pms:staff --retrieval-only
php artisan chatbot:eval docs/chatbot-eval/tenant.json --system=pms:tenant --retrieval-only --min-pass=90

# Full answers (costs Claude tokens): add "expect_text" to a question to check words in the answer.
php artisan chatbot:eval docs/chatbot-eval/staff.json --system=pms:staff --output=storage/app/eval-staff.json
```

Run `php artisan chatbot:ingest-handbook` first. Add real questions people asked (Administration →
Chatbot Stats) to these files when the chatbot answered them badly, so they are checked from then on.
