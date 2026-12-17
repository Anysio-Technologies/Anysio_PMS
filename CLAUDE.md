# Anysio PMS

Property management SaaS (properties, units, tenants, owners, leases, invoices, payments, refunds,
utilities, maintenance). Multi-tenant. Sign-in through Anysio Hub (`../AnysioHub`).
Stack: Laravel 12, Blade + Alpine + Tailwind, Vite. Shared UI package `anysio/ui` (`../anysio-ui`).

The full rules are in `AGENTS.md`. This file is the short version that is always loaded.
Read the `AGENTS.md` section named below only when the task touches it.

## Always

- Save tokens: open only files the task needs, search with Grep instead of reading whole folders,
  don't re-read unchanged files, don't print long logs or test output. Never skip needed checks to save tokens.
- Reuse existing components, services and patterns. Small, focused changes; no unrelated refactors.
- Enforce tenant/account isolation, authorization and ownership on every query and action. Prevent N+1 queries.
- Never invent tariffs, financial formulas, legal rules or business policies. Ask when requirements are unclear.
- Money must stay auditable: no duplicate invoices/payments, keep historical amounts when rates change.
- No destructive operations (deleting data, dropping tables, force-push) without approval.
- Never say tests passed unless you ran them. Run targeted tests first; create new tests only for real logic,
  bug fixes, money, permissions or key workflows. Don't leave temporary files behind.
- Report briefly: what changed, which tests ran, what is left.

## UI (every Anysio system looks the same)

- Theme: `docs/design/anysio-theme.md` (read only the section you need). Indigo is the only brand colour;
  buttons, labels, table headers and badges uppercase.
- Shared components come from `anysio/ui`: change them in `../anysio-ui`, never by copying into
  `resources/views/components/`. PMS-only components stay in `resources/views/components/`.
- Forms: `<x-form.form>`, `<x-form.text-input>`, `<x-form.input-select>`, `<x-form.date-input>`,
  `<x-form.primary-button>` (built-in loading; `variant="danger"` for delete), `<x-form.secondary-button>` for Cancel.
- Modals shake and stay open on backdrop click (`:shake-on-backdrop="true"`); only X and Cancel close them.
- Errors in JS: `window.showErrorModal(message, title)`, never `alert()`. JSON endpoints return
  `response()->json(['message' => ...], status)`.
- Messages: session flash `success` / `error`, shown by the layout. Dates shown `dd/mm/yyyy` (`d/m/Y`).

## Permissions

`config/permissions.php`; Blade `@canany(['super-admin', 'module.action'])` plus a backend `Gate` check.
Denied action: `redirect()->back()->with('error', 'You have no permission.')`. Denied page: `view('errors.403')`.

## Read the AGENTS.md section first when the task...

| Task | Section in `AGENTS.md` |
|---|---|
| uploads photos or uses the camera | Photo Uploads and Camera Capture (`compressPhoto()`) |
| adds search or filters to a table | Search and Filters (`<x-table.search>`) |
| adds or changes a page, button, field, permission, status or workflow | Handbook Chapters (update `docs/handbook/`, run `HandbookTest`) |
| is a user-visible change that will be released | What's New (`docs/whats-new/update-{N}.md`, before/after pictures, run `WhatsNewTest`) |
| touches leases, invoices, payments, refunds or utilities | 5. PMS/RMS Domain Standards |

Topic docs in `docs/` (refunds, utilities, tariffs, recurring invoices, passkeys, PWA, Docker setup in
`docs/docker/local-development.md`): open only the one the task is about.
`docs/ANYSIO_PRODUCT_ANALYSIS.md` is large (100 KB): don't read it unless asked.
