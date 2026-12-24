# Invoice Statement

The statement window (Invoices page and lease page) shows a statement of account: Date, Doc No., Description, Debit, Credit and a running Balance, oldest first.

- **Code:** `InvoiceStatementService` (queries, lines, document), `InvoiceController::statement` / `statementDocument`, `components/invoice-statement*.blade.php`, `resources/js/invoice-statement.js`, `resources/js/statement-rows.js`.
- **Whose invoices:** `Invoice::visibleTo()`, the same rule as the invoice list. Subscriptions are left out. A place counts what was billed to exactly that place.
- **Balance:** always what is still unpaid on the listed invoices. Voided invoices are left out with their payments. Payments count `amount_applied`; any excess is in the wallet. A credit invoice gets a second line that moves it to the wallet.
- **Who it is for:** the unit number, the unit's current owner and the unit's address. A lease statement, or Billed To = Tenant, names the tenant instead.
- **Dates:** an invoice counts on its `created_at`, a payment on its `payment_date`. The Invoices page starts on 1 January of this year, a lease at its beginning. Anything earlier is in Balance B/F.
- **Print:** opens in the shared document preview (`preview-agreement-modal`), the one invoices and receipts use, with `invoices/statement-template-picker` on top. It fills a document template of the kind `statement`. Every management account has its own editable Standard Statement (`AccountDefaultsService` for new accounts, migration `2026_12_24_000001` for existing ones), can keep several active and picks one when it prints. `document-templates/defaults/statement.html` is the source of that copy and the fallback when none is active. Owner, tenant and company variables have the same names as on invoices. The lines go into `tbody#dynamic-statement-tbody`.
- **Tests:** `tests/Feature/InvoiceStatementTest.php`, `tests/Frontend/invoice-statement.test.mjs`.
