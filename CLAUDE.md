# Dahab Platform — Parent Guide

This file is the **parent guide for the whole Dahab platform** and lives in the Backend repo so
that its changes are tracked. `D:\laragon\www\CLAUDE.md` only points here.
Platform docs: [`docs/platform/architecture.md`](docs/platform/architecture.md) ·
[`docs/platform/api-contract.md`](docs/platform/api-contract.md) ·
[`docs/platform/development-workflow.md`](docs/platform/development-workflow.md) ·
[`docs/features/`](docs/features/) (feature specs, template `_TEMPLATE.md`).
**"Deploy" (اعمل ديبلوي)** = pull the Backend on the server, build and upload the Dashboard and the Flutter app —
follow [`docs/platform/deployment.md`](docs/platform/deployment.md) (gitignored, local only — this repo is public;
never commit it).

Part 1 covers the platform (all projects). Part 2 covers this Backend repo.

---

# Part 1 — Platform

## One platform, separate projects

The Dahab projects are sibling folders in `D:\laragon\www`. They are parts of **one** platform but
stay separate. Never merge them, never move/rename them, never move files between them, never
create a new parent/shared project.

```
Backend API (dahab-backend, Laravel 12, /api/v1)
     │
     ├──────────────► Dashboard            (../dahab-dashboard, Vue 3)  →  /api/v1/dashboard/*
     │
     └──────────────► Customer Flutter Web (../dahab-flutter, Flutter)  →  /api/v1/customer/*
                                                                           + public /api/v1/market/*, /reference/*
```

| Folder | Role | Stack | Git |
|---|---|---|---|
| `dahab-backend/` (this repo) | REST API, **source of truth** | Laravel 12, PHP 8.3+, PostgreSQL 16, Redis, Sanctum, Spatie Permission, Horizon, l5-swagger, Pest 3 | own repo, `main` |
| `../dahab-dashboard/` | Staff/admin UI | Vue 3 + TS, Vuetify 4, Pinia, Vue Router 5, TanStack Vue Query, Axios, vue-i18n, Tailwind 4, Vite 8 | own repo, `main` |
| `../dahab-flutter/` | **Customer app** (Flutter Web) | Flutter (Dart ^3.11), go_router, provider, http, shared_preferences | own repo, `main` ([github.com/mohabshirbiny/dahab-flutter](https://github.com/mohabshirbiny/dahab-flutter), public) |

`../dahab-pwa/` (an earlier Vue customer PWA) is **out of scope for now** — ignore it unless the user
brings it back. Unrelated projects in `D:\laragon\www` (VastPay, VastMenu, mysaff, `old dahab code/`, …)
are never part of Dahab work.

Project guides: this file (Backend), `../dahab-dashboard/CLAUDE.md` (+ `AGENTS.md`, `docs/`),
`../dahab-flutter/README.md`.

## Responsibilities

**Backend** — business logic · database · authentication · authorization · API · validation ·
transactions · permissions · audit. **The Backend is the source of truth for business rules.**

**Dashboard** — staff/admin UI · dashboard state · API consumption (`/dashboard/*` only) ·
navigation · UI validation · loading/error/empty states. Gates UI on the Backend's permission strings.

**Customer App** — customer UI · customer state · API consumption (`/customer/*` and the public `/market/*`,
`/reference/*`) ·
navigation · UI validation · loading/error/empty states.

Frontends may validate for UX, but must not re-implement Backend business rules (pricing
authority, status transitions, permissions) beyond what is needed for display. Where a frontend
currently holds such logic (e.g. `../dahab-flutter/lib/services/pricing.dart` — prototype maths),
it is a placeholder until the Backend provides it.

## Sources of truth

| Question | Authority | Where |
|---|---|---|
| Endpoint, method, params, validation, auth, permissions, response shape, pagination, errors, field names | **Backend code** | `routes/api.php`, controllers, `app/Http/Requests`, `app/Http/Resources`, `app/Actions`, `app/Enums/AuthErrorCode.php`, `bootstrap/app.php` |
| Machine-readable form of the above | Generated OpenAPI (from `#[OA\…]` attributes) | `storage/api-docs/api-docs.json` — gitignored; `composer swagger:generate` |
| Manual API exercising | Postman collection | `postman/` |
| Product rules / business intent | Backend docs + Constitution | `docs/`, `.specify/memory/constitution.md` |
| Dashboard visuals | Design reference | `../dahab-dashboard/docs/dahab-admin-dashboard.html` |
| Customer app visuals | Prototype | `../dahab-flutter/doc/dahab-app-prototype.html` (copy in `docs/`) |

Do **not** hand-write an `openapi.yaml`. `specs/*/contracts/*` are Spec Kit planning artefacts and
may lag the code. On disagreement: Backend code → generated OpenAPI → Postman → Spec Kit contracts →
prose docs. Report the disagreement.

## Multi-project feature rule (MANDATORY)

When asked to implement a feature, **do not** modify only the project where the feature appears.
First analyse it across **all three** projects, then implement every required change in every
affected project.

### Required workflow for every feature

**Step 1 — Understand.** Read this file, `docs/platform/architecture.md`,
`docs/platform/api-contract.md`, the relevant project guides, and any spec in `docs/features/`.
Inspect the relevant code in Backend, Dashboard **and** Customer App.

**Step 2 — Impact analysis.** Write a short analysis before editing:

```
Backend:          YES/NO
Database:         YES/NO
API:              YES/NO
Dashboard:        YES/NO
Customer App:     YES/NO
Auth:             YES/NO
Permissions:      YES/NO
API models/types: YES/NO
```

If a project is not affected, say so explicitly and why. For non-trivial features, write a spec
in `docs/features/<feature-name>.md` using `docs/features/_TEMPLATE.md`.

**Step 3 — Implement.** When the API changes, go in this order and keep all consumers in sync:

```
Backend (migration → model → Action → FormRequest/Resource/controller + #[OA] → Pest tests → Postman)
    ↓
API contract (composer swagger:generate; update docs/platform/api-contract.md if a convention changed)
    ↓
Dashboard (types → services → composables/stores → components/pages)
    ↓
Customer App (models → services/api → controllers/state → screens)
```

Backend work follows Part 2 (Spec Kit lifecycle, Laravel skills, Postman sync).

**Step 4 — Verify.** Run only the commands that exist (see `docs/platform/development-workflow.md`):

- Backend: `composer test` · `./vendor/bin/pint --test` · `composer swagger:generate`
- Dashboard: `npm run type-check` · `npm run lint` · `npm run build`
- Customer App: `flutter analyze` · `flutter test` · `flutter build web --release`

**Step 5 — Report** in this shape:

```
Feature:        <name>
Backend:        <changes>
Dashboard:      <changes>
Customer App:   <changes>
API:            <changes + classification: non-breaking / potentially breaking / breaking>
Database:       <changes>
Tests:          <results>
Builds:         <results>
Documentation:  <changes>
Projects intentionally not changed: <projects + reason>
```

## Golden rules

1. **Never invent API behaviour** — no endpoints, fields, filters or codes that don't exist, in any
   project. Missing → report what the Backend needs; don't fake it.
2. **Never modify one project without checking the others.**
3. **Never change an API without checking all its consumers** (Dashboard for `/dashboard/*`;
   Flutter for `/customer/*`, `/market/*` and `/reference/*`; both for shared conventions like the error envelope).
4. **Frontends never guess the Backend** — read the Resource/FormRequest/`#[OA]`/Postman first.
5. **Don't duplicate Backend business rules** in frontends unnecessarily.
6. **No unrelated refactoring; never delete working functionality.**
7. **Never move/rename/merge the projects or their repositories.**
8. **Never commit or push unless explicitly instructed.** Each repo gets its own commits.
9. Prefer small, focused, reversible changes.
10. **Never record Claude (or any AI tool) as a participant in a git action.** Applies to
    `dahab-backend`, `dahab-dashboard` and `dahab-flutter` (see "Git coordination").

## Git coordination

Each project keeps its own repository. For a feature touching several projects, use the **same**
branch name in each affected repo: `feature/<feature-name>` (e.g. `feature/customer-identity-approval`).
Create/switch branches only when asked. `../dahab-flutter` has its own repository since 2026-10-04 and
follows the same rules. Details: `docs/platform/development-workflow.md`.

Git attribution (all three repos): no `Co-Authored-By:` trailer, no `Claude-Session:` line, no
"Generated with Claude Code" text, no claude.ai links and no model or tool name in any commit message,
merge commit, cherry-pick, squash, tag, PR title or PR body. Messages are plain, in the project's style
(`feat(scope): …`, `docs(scope): …`, `test(scope): …`), authored only by the git user already configured
on the machine; never change `user.name` or `user.email`. Check the full message before every commit and
merge. Only fix commits you created yourself; never rewrite shared history unless asked.

## Change classification

| Change | Class |
|---|---|
| Add an optional response field / new endpoint / new optional query param | Non-breaking |
| Add a value to a response enum | Potentially breaking (exhaustive UI maps, status chips) |
| Remove a response field | Potentially breaking |
| Change a field's type/format/nullability | Potentially breaking → breaking, by usage |
| Add a required request field or new validation rule | Potentially breaking |
| Tighten auth, or require a new permission | Potentially breaking |
| Rename a field, change URL/method, change the response envelope or error `code`s | **Breaking** |

Breaking changes: list consumers, tell the user first; per the Constitution they ship under a new
`/api/v2` prefix with the old one deprecated on a documented schedule.

## Finding consumers

Search, don't assume file names. Grep for the **path**, the **field** (Backend `snake_case`; Dashboard
maps to `camelCase` in `src/services`/`src/types`; Flutter maps in `lib/models`/`lib/services`), the
**enum values** and the **permission strings**:

- Dashboard: `../dahab-dashboard/src` — `api/endpoints.ts` → `types/` → `services/` (+ `mock/`) → `composables/` → `stores/` → `components/`, `pages/`
- Customer App: `../dahab-flutter/lib` — `services/api/`, `services/auth/`, `models/` → controllers (`services/*_controller.dart`) → `features/`; tests in `test/` (incl. the fake backend in `test/flows_test.dart`)

## Impact report (whenever a change crosses the API boundary)

```
Change:          <what, one line>
Classification:  non-breaking | potentially breaking | breaking — <why>
Backend:         files changed / needed · OpenAPI · Postman
Dashboard:       affected files (types · services · mock · composables · stores · components/pages)
Customer App:    affected files (models · services · controllers · screens · tests)
Missing:         anything not found, stated exactly (endpoint / field / permission / doc)
Action needed:   Backend → … · Dashboard → … · Customer App → …
```

## Current state (verified 2026-10-03 — re-verify before relying on it)

- Backend implements: health, customer registration (6 steps) / login / new-device OTP / refresh / me /
  logout, customer uploads + identity-document submission; staff login + MFA / refresh / me / logout;
  dashboard customers list/show and identity-document list/show/image/review; Dashboard-managed staff
  roles/permissions and staff role assignment (`/dashboard/permissions`, `/dashboard/roles*`,
  `/dashboard/staff*`) and the customer verified gate (spec 002); customer data isolation by forced
  PostgreSQL row-level security (spec 003); reference data — karats, branches with weekly hours, closures,
  staff branch assignment, and the working-hours deadline resolver (spec 004, `/dashboard/karats`,
  `/dashboard/branches`, `/dashboard/branch-closures`, `/dashboard/staff/{staff}/branch`); pricing — settings with
  history, the gold price record fed every 5 seconds by the provider (`pricing:pull-feed`, credentials in `.env` only)
  or entered by hand while the feed is down, per-karat buy/sell adjustments, and the Part 3 §2 price calculator
  (spec 005, `/dashboard/settings*`, `/dashboard/gold-prices*`, `/dashboard/karats/{code}/adjustments`). The app and
  the PostgreSQL session run on Cairo time (`APP_TIMEZONE=Africa/Cairo`); the audit log viewer — list, details and
  CSV export, everything or own actions only (spec 006, `/dashboard/audit-log*`); the Customer file — the file with every
  document and the suspension, search by reference/phone, suspend/reinstate (seven reasons, back to the interrupted state),
  History and open sessions/devices (spec 007, `/dashboard/customers/{id}/suspend|reinstate|activity|sessions`), and the
  shared `Idempotency-Key` layer (`idempotent` middleware, `idempotency_key` table; on suspend/reinstate and every top-up POST);
  the ledger core (spec 008) — the double-entry EGP ledger of `03_schema_ledger.sql` (accounts per customer created by a
  trigger on `customer`, the six Dahab internal accounts, append-only balanced entries, forced RLS with a write-only
  `ledger` scope), the money service `PostLedgerEntryAction` / `ReverseLedgerEntryAction`, the customer's wallet and history (`/customer/me/wallet*`) and, behind `wallet.view`, the overview, customer
  wallet and Wallet statement with export (`/dashboard/wallets/overview`, `/dashboard/customers/{id}/wallet`,
  `/dashboard/wallet-statement*`). Signs: lines sum to zero, so money in is `bank −X`; the bank's cash is `−SUM(bank)`;
  wallet top-up (spec 009) — a manual transfer, never a gateway: Dahab's receiving accounts (`receiving_account`,
  `/dashboard/receiving-accounts*`, `topup.accounts.manage`), the customer's methods + reference `DAHAB-<display_ref>`,
  receipt upload (`purpose=topup_receipt`), notices, list and cancel (`/customer/me/wallet/topup-methods|topups*`, trade
  gate to add money; a suspended customer may list/cancel), and Incoming transfers — match (credits what arrived),
  hold/unhold, reject, credit by hand, receipt, export (`/dashboard/topups*`, `topup.match`) — the first endpoints that
  move money (`topup` entries; a suspended customer is credited only with `arrival_reference`);
  listings (spec 010) — selling a piece and the market: the public reference reads (`/reference/karats|piece-types|
  branches|legal-documents/{code}`) and market (`/market/listings*`, read-only `market` RLS scope, no view; never the
  seller or private media; `current_price` from the spec 005 calculator, indicative), the seller's listings
  (`/customer/me/listings*`: create, edit, submit, withdraw from live only; media through `/customer/me/uploads` with
  the purposes `listing_photo|listing_video|listing_invoice|stone_certificate`, stored encrypted in chunks), the
  review queue (`/dashboard/listings*`: approve, request changes, reject, take down; `listing.review`,
  `listing.request_changes`, `listing.takedown`), the `listing_state` machine (guard trigger + `listing_transition`,
  `illegal_listing_transition` 409, history in `listing_state_change`; `rejected` and `withdrawn` are final), SMS +
  email to the seller on each decision, and a suspended seller's live listings held and restored;
  buy requests (spec 011) — a buyer joins a piece's line (`/customer/me/buy-requests*`: send with the deposit terms
  `deposit_agreement`, list, leave), the deposit (`deposit.buyer_pct` of the locked price) held on the ledger
  (`deposit_hold` / `deposit_release`), price locked within `buyrequest.price_tolerance_pct`; the seller's line
  (`/customer/me/listings/{id}/buy-requests|accept|decline`: the head only; accept creates the `"order"` row with
  `DH-YYYY-NNNNNN` and the reach-branch deadline from the working-hours resolver, releasing the others); a per-minute
  sweep `buy-requests:expire`; take-down / withdrawal / seller suspension from `reserved` release the line; staff
  cancel an acceptance (`POST /dashboard/orders/{id}/cancel`, `order.cancel`, order `cancelled_staff`, refund, relist
  or withdraw). Queue operations run in the non-elevated `queue` RLS scope;
  orders (spec 012) — the life after acceptance: the customer's orders (`/customer/me/orders*`: list, detail with the
  owner's collection/return code, the seller's cancel before delivery, the buyer's decision on an adjusted price,
  pay-balance from the wallet, relist a returned piece), the branch work list and staff actions
  (`/dashboard/orders*`: list with groups and counts, detail with ledger/timeline/`can`, receive, inspection results
  with corrections, propose a price after a stone regrade, change branch, extend a deadline, hand over to the buyer
  or back to the seller against a 6-digit code with a 5-try lock; `/dashboard/inspections*`; `/dashboard/buy-requests`),
  eight permissions (`order.view|receive|price_adjust|change_branch|extend_deadline|handover`, `inspection.enter`,
  `buy_request.view`; branch scope from the staff member's assigned branch), settlement on the rates locked at the
  request (buyer) and at acceptance (seller) as one `balance_payment` through escrow, the no-pay `deposit_forfeit`,
  the per-minute `orders:sweep` (missed delivery, unanswered adjustment, no-pay, return and collection windows,
  reminders, suspension for repeated cancellations), history in `order_state_change` (guard SQLSTATE DH006
  `illegal_order_transition`), the audited non-elevated `order` RLS scope;
  withdrawals (spec 013) — payout accounts (`/customer/me/payout-accounts*`: add with the `payout_account_declaration`,
  several with exactly one in use, use / remove / keep; an account becoming the one in use — not the first ever — cancels
  every withdrawal not yet released and opens the `withdrawal.account_change_pause_hours` pause; staff verify or refuse
  (`/dashboard/payout-accounts*`, `payout_account.verify`, new final state `refused`)), the email second-check
  (`/customer/me/withdrawals/confirmations*` + the public `/withdrawal-confirmations/read|confirm`, 30-minute single-use
  link tied to amount and account), withdrawals (`/customer/me/withdrawals*`: submit holds available → held, cancel;
  `WD-{n}`) and the staff Withdrawals queue (`/dashboard/withdrawals*`, `withdrawal.release` — CEO + Finance, never COO;
  figures, signals, take for review, hold / unhold, release with the bank record (held → bank), reject, CSV export),
  guards DH007 / DH008, `trg_withdrawal_money`, `withdrawals:sweep`, the held split (`held_on_orders` +
  `pending_withdrawals`);
  disputes (spec 014) — a party reports a problem on their order (`/customer/me/orders/{id}/disputes`, six reasons, up to
  five photos with `purpose=dispute_photo`, one per party per order, 5 a minute) from `at_inspection`,
  `weight_adjust_pending`, `awaiting_balance` or `ready_to_collect`: the order freezes in `disputed` (every action and
  sweep refuses `order_frozen`; a waiting request for more time lapses); staff work the Disputes queue
  (`/dashboard/disputes*`, `dispute.handle`: list with counts, detail with the order, photos audited per view, pass on to
  a named colleague, resolve with a reply — resume, giving every running deadline back the frozen time, or, before
  payment and with `order.refund`, against the sale: deposit released, piece returned to its seller; optional
  compensation (`compensation.pay`, per-payment and per-day caps unless `compensation.uncapped`, `external_equity` →
  available) and seller suspension); guards DH009 (dispute) / DH010 (extension request); the seller's request for more
  time (`/customer/me/orders/{id}/extension-requests`, answered in `/dashboard/extension-requests*` with
  `order.extend_deadline`: 6/12/24/48 working hours through the spec 012 extend action, or refused); the buyer names
  someone else to collect (`/customer/me/orders/{id}/proxy|proxy/remove`, `purpose=proxy_id`, the
  `collection_proxy_authorisation` accepted; the handover takes `collector: proxy` + `proxy_id_checked`,
  `proxy_details_missing` 422; `GET /dashboard/orders/{id}/proxy-id` audited). Staff approval of customer messages was
  deferred (no source defines it); finance operations (spec 015) — the Compensation page (`/dashboard/compensation*`:
  every payment, totals, the viewer's caps, CSV, and paying outside a dispute under `compensation.pay`, same caps; a
  compensation's dispute/order/party are now optional), the wallet adjustment (`POST /dashboard/customers/{id}/wallet-adjustments`,
  `wallet.adjust` — no role, founders: kind `reversal` without a reversed entry, available ± against `external_equity`, never
  below zero, `wallet_adjustment` row; `GET /dashboard/wallet-adjustments`), the bank book (`bank.record`: staff proof upload
  `POST /dashboard/uploads`, `POST /dashboard/bank-movements` with the design's seven kinds — bank ↔ `external_equity`, own
  transfers are records only; reads `bank-movements*`, `bank-book*` with `bank.record|wallet.view`), the daily close
  (`day.close`: `GET|POST /dashboard/daily-close`, `GET /dashboard/daily-closes`; the typed statement balance against the
  ledger's bank cash at midnight Cairo, only ended days, 0 locks, a difference locks only with an explanation, a locked day
  never changes), `GET /dashboard/overview` (sections by permission), `GET /dashboard/orders/export`, `deposit_held` on buy
  requests and orders and `GET /customer/me/wallet/held`, and the public `GET /reference/gold-prices` and `/reference/quote`.
  Guards DH011; tax invoices and credit notes (spec 016) — the pay-balance settlement issues `DH-YYYY-NNNNNN-S` to the
  seller (net = the commission posted, its VAT) and `-B` to the buyer (the price paid, VAT 0) in the same transaction
  (`tax_invoice`, one per order and party, reconciled with the ledger by a deferred DH012 check; no backfill of earlier
  orders); a bilingual PDF per document (mPDF) made after commit and healed by `invoices:render-pending`, stored encrypted;
  Dahab's details from `config/dahab-invoices.php` (demo values for now — replace before production; empty details make documents wait); credit notes `CN-YYYY-NNNNNN` on
  a seller invoice by hand (`invoice.correct`, one balanced `credit_note` entry giving commission and VAT back, never above
  what is left, SMS + email to the seller); reads `invoice.view` (`/dashboard/invoices*`, `/dashboard/credit-notes*`, export,
  audited PDFs) and the customer's own (`/customer/me/invoices*`, `invoice` on orders, `invoice_id` on wallet movements).
  Nothing is filed with the Tax Authority (Part 4 §4 not integrated); the customer account (spec 017) — phone change by a
  code to the new number and email change by a single-use link on the public page (`/customer/me/phone-change*`,
  `/email-change`, `/contact-changes/email/read|confirm`): the old contact told, withdrawals not yet released cancelled and
  a withdrawal pause opened (`trigger_kind` `phone_change|email_change`), open withdrawal links stopped by an email change;
  password change and the customer's own sessions with sign-out of a device (`/customer/me/password`, `/sessions*`; tokens
  now record their device); a new-device sign-in alert; the in-app inbox (`customer_notification`, `/customer/me/notifications*`)
  written by an `inbox` notification channel for every customer notice except codes and confirmation links (EN + AR text,
  type, params, link; collection codes masked); saved pieces (`/customer/me/saved-pieces*`, setting `saved.max_per_customer`
  200); `/reference/legal-documents` and `/reference/support-contacts` (`config/dahab-support.php`, demo values); closing an
  account (`/customer/me/account/close-check|close`, status `closed`, final, blockers incl. `piece_at_branch`, nothing
  deleted, sign-in `403 account_closed`, guard DH013); listing reports (`/customer/me/listing-reports`, `RPT-n`; staff
  `/dashboard/listing-reports*` with `listing_report.handle`, take-down also `listing.takedown`; sweep
  `listing-reports:close-gone`); the Customer file's notifications (`/dashboard/customers/{id}/notifications`). Guards
  DH013–DH015; after collection (spec 018) — the staff handover stores `collection.free_relist_until` (handover +
  `deadline.free_relist_working_hours` working hours on the order's branch; none when the setting is 0, the hours are unknown or
  the sale was itself a free relist); the buyer relists once with no commission and no review (`POST
  /customer/me/orders/{order}/free-relist`, trade gate): a NEW live listing linked by `listing.relisted_from_order_id` — the link
  is the waiver (commission, VAT and the minimum are 0 for every sale of that listing, the spread stays; only the buyer's
  invoice `-B`; the order shows `no_fee`) — and a guarded `draft → live` move; one immutable rating per party and order
  (`POST /customer/me/orders/{order}/rating`, 1–5 stars + note ≤ 500, 30 days, no effect, staff read with `rating.view`);
  `free_relist` and `rating` blocks on the customer order; staff `free_relist` filter and blocks; guard DH016; app text (spec 019, first release) — the customer app's texts as keys with the code's own wording as default: the registry (`app_text_key`, filled by `php artisan app-texts:sync` from `database/data/app_text_keys.json`, the app's generated manifest), one shared draft per key, *Publish changes* as one bundle (`POST /dashboard/app-texts/publish`), revert to default as a marker that ends the override, history and CSV export (`/dashboard/app-texts*`, `/dashboard/content/placeholders`, `content.edit` — CEO, COO, Operations), the public `GET /reference/app-texts` whose `ETag` also moves with the setting placeholders' values, and the DH017 guard on published history; spec 019 later phases — legal publishing (`/dashboard/legal-documents*`, `legal.publish` the CEO, first and material acceptance computed, `legal_acceptance_required` on `GET /customer/me` and as a 409, `POST /customer/me/legal-acceptances`, DH018), every customer message as a template (`app/Notifications/Templates`, golden fixture, `content.edit_secure` for code and link messages, no seeded role), Help entries (`POST /dashboard/faq`, `PATCH /dashboard/faq/{slug}/position`, reorder waits for Publish), the screen catalogue of the app (1,300+ keys generated by the Flutter repo's `tool/gen_text_catalogue.py`), Switches (`/dashboard/category-controls*`, `/dashboard/visibility*`, public `/reference/controls`; stop new listings, pause a category, stop everything; DH019), market makers (`/dashboard/promo-codes*`, `/dashboard/market-maker/*`, `promo_code` on a buy request, settlement with commission waived and a positive spread to the dealer — built before Finance's sign-off of D3, DH020) and People to watch (`/dashboard/people-to-watch`, `people_to_watch.view`); account recovery and staff access (spec 020) — a customer who forgot the password: `POST /customer/auth/password/reset-request|reset-confirm` (a six-digit SMS code in an encrypted cache challenge, not `one_time_token`; uniform answers for any number; 5 tries, 5 minutes; no token issued) that ends every session, forgets every trusted device, clears the sign-in lockout and runs the spec 013 safety stop with the new `PauseTrigger::PASSWORD_RESET` (withdrawals not yet released cancelled, new ones paused), told on SMS + email + inbox (`account.password_reset.*`, code SMS `auth.password_reset_code.sms` read-only); staff recovery: `POST /dashboard/auth/password/reset-request|reset-confirm` (single-use HMAC link in `one_time_token`, 30 minutes, `DASHBOARD_URL`/set-password, `reset_link_invalid`; MFA untouched); `POST /dashboard/staff` (an account with no password and a 48-hour invitation link), `POST /dashboard/staff/{id}/disable|enable` (`staff.manage`, the CEO's alone; reason required; never yourself, never a founder, never the last role manager; disabling revokes every token; enabling deletes the old password), `status` filter and `password_set` on the staff list; founder-account security (spec 021) —
  after the password and MFA a founder on a device not yet known for them (`staff_device_fingerprint`, the hash of `X-Device-Id` +
  `X-Device-Platform`) gets no token but `device_approval_required` (`approval_ref`, only its HMAC stored; 15 minutes, single use),
  polls `POST /dashboard/auth/device-approval/status` and collects the session once the other founder approves
  (`/dashboard/founder/device-approvals*`, approve/refuse with a note, `founder_self_action`); a founder without `X-Device-Id` gets
  `422 device_id_required`; `php artisan founder:trust-device <email> <device-id>` trusts a founder's first device (system actor);
  `POST /dashboard/founder/freeze` (the other founder, reason required, every token deleted, serialised) and the dual unfreeze —
  slot 1 the frozen founder through the tokenless `POST /dashboard/auth/frozen/confirm-unfreeze` (password + TOTP from a known
  device) or a holder of `founder.unfreeze_second` (the CEO role holds it), slot 2 always last a founder who is not frozen
  (`POST /dashboard/founder/unfreeze`, `GET /dashboard/founder/freezes`); middleware `staff.founder` / `staff.founder_or:<perm>`;
  every active founder told by email + Dashboard notice (`staff_notice`, `GET /dashboard/notices*`) of the Story 3 actions done by a
  founder and of every `founder.*` event, SMS for a freeze, never a secret (hook in `RecordAuditLogAction`, after commit); guards
  DH021–DH022;
  changing the price of a live piece (spec 022) — `POST /customer/me/listings/{id}/price` (trade gate, `idempotent`,
  `throttle:customer.listings`): gold sends `making_charge_per_g`, stones `asking_price`; no review, no state move, no
  notification (`state_changed_at` and `listed_at` stay); refused with `platform_stopped` (stop everything only),
  `listing_has_requests` (reserved … sold), `listing_not_live`, `listing_price_locked` (approved for market makers, read through
  `listing_price_locked(uuid)`, which spec 023 extends); `listing_price_change` is append-only with forced RLS and audit
  `listing.price_changed`; `can_change_price` on the seller's listing, `price_history` on the staff detail; guard DH023
  (`trg_listing_price_guard`, deferred `trg_listing_price_recorded`; `listing_guard()` untouched);
  first-sale advance, codes, referral and market-maker terms (spec 023) — one commission-credit mechanism (`commission_credit`
  + append-only `commission_credit_event`, never wallet money): the resolver `CommissionWaivers` takes the lowest single
  commission among none / free relist / market-maker waiver / one credit (never a sum), the minimum floors percent and amount
  credits, and the cost figures are stored on `"order"` at settlement; seller codes (`POST /customer/me/commission-preview`,
  `PUT|DELETE /customer/me/listings/{id}/promo`, `promo_code` on create; `promo.seller_codes_enabled`), the referral (`GET
  /customer/me/referral`, `POST …/referral/shares`; friend's bound percent at join, inviter's EGP credit after the friend's first
  settled sale, `referral.enabled`), the first-sale advance of Part 3 §6 (`payout.first_sale_enabled`; automatic since
  2026-10-22 for the seller's first sale of any category when it is gold — basis `automatic`, a code or enablement still recorded; one balanced
  `first_sale_payout` entry, exposure ceiling under an advisory lock, reconciled at payment, written off by a status change
  only, `POST|DELETE /dashboard/customers/{id}/first-sale-advance`, `first_sale.manage`), the national-ID number hashed at
  identity verify (`CustomerIdKey`), the market-maker page's view counter, guide, audited media, Leave and cost panel, and
  the `promo` RLS scope; the three switches default off; guards DH024–DH027;
  testing fixes package A (`docs/features/testing-fixes.md`) — karat adjustments start at 0 / 0 (untouched seeded rows reset;
  edited rows kept); every identity upload is its own row with `attempt_number`, an answered "ask again" becomes the final
  status `superseded` (images kept; one open document per customer), staff verify / reject while waiting; `verification` on
  `GET /customer/me` (`document_status`, reasons, note, attempt, `can_submit`); `buy_request.accepted` and
  `buy_request.order_cancelled` inbox items link the order; reject from `changes_requested` (manual); the Dahab wallet
  statement shows commission and spread apart (summary, rows, CSV), and the VAT beside them (`vat_in|vat_out`, row `vat`;
  never in the balance).
  Package B (`docs/features/wallet-statement-pdf.md`): `GET /customer/me/wallet/statement.pdf` — the caller's own bilingual
  statement (mPDF via `MpdfDocument`), default 90 days, at most 366, audited `wallet.statement.downloaded`, 10 a minute.
  Package C (`docs/features/vat-inclusive-commission.md`): **the commission rate includes VAT** — total = max(rate × base,
  minimum 200 incl. VAT), net = round(total × 100 / (100 + VAT)) posted to `dahab_commission`, VAT = total − net, proceeds =
  gross − total (`VatSplit`); waivers compare inclusive totals; order cost columns stay net; for every quote and settlement after
  the deploy (in-flight orders too), nothing posted rewritten; seller invoices flag `commission_vat_inclusive`, buyer gold
  invoices show the price difference as "Commission" (VAT 0) when it went to `dahab_spread`.
  Staff work notices (spec 026, `docs/features/staff-work-notices.md`): nine customer actions put a work notice on the
  Dashboard bell for the holders of that queue's permission — ID document (`identity.review`), top-up notice (`topup.match`),
  listing sent for review (`listing.review`), new order (`order.receive`) and request for more time
  (`order.extend_deadline`) for staff assigned to the order's branch only, dispute (`dispute.handle`), withdrawal
  (`withdrawal.release`), payout account (`payout_account.verify`), listing report (`listing_report.handle`); written
  after commit in the request by `App\Support\Notices\WorkNotices` (never the queue), grouped per queue while unread
  (`staff_notice.group_key`, `item_count`; `count` on `GET /dashboard/notices`), read ones deleted after 30 days
  (`staff-notices:prune`, daily); founder alerts write their Dashboard notice on the `sync` connection. The server still
  needs a queue worker and the scheduler for every SMS, email, inbox message and sweep.
  Rejected identity (`docs/features/rejected-identity-reopen.md`): a
  rejected latest attempt locks the upload (`409 identity_rejected_contact_support`, `can_submit` false; sign-in still allowed);
  staff move it back to waiting with `POST /dashboard/identity-documents/{id}/reopen` (`identity.review`, reason required, same
  row back to `pending`, customer back to `pending_verification`, audit `identity.document.reopened`); the rejection message
  says to contact customer service.
  Balance due first (`docs/features/balance-due-before-new-request.md`): a buyer with an order in `awaiting_balance` or
  `weight_adjust_pending` cannot send a new buy request (`409 balance_due_first`, details `order_id|order_ref|order_state`).
  Handover ID check (`docs/features/handover-id-check.md`): the counter opens the buyer's own latest verified ID while the
  order waits for collection (`GET /dashboard/orders/{id}/buyer-id?side=front|back`, `order.handover|order.view`, document
  view log + `order.buyer_id_viewed`); the proxy's ID is taken like sign-up (`id_kind` + `id_upload_token` +
  `id_back_upload_token`, required for `egyptian_id`; `collection.proxy_id_kind|proxy_id_back_storage_ref`), `proxy-id?side=`;
  the work-list handover row carries `proxy` {name, phone, id_kind, has_back} and `buyer_id` {doc_kind, has_back}.
  Offer details and invoices (`docs/features/offer-details-and-invoices.md`): a branch's `contact_phone` and `map_url`
  (public `GET /reference/branches` now with `hours`; the order's `branch` too); a stone piece's `stone_carat`,
  `stone_clarity`, `stone_cut` and a `stone` block {certificate_kind, carat, clarity, cut} on the listing, the market piece and
  the order; **every settled sale issues both invoices** — a sale of no commission (free relist, seller code, dealer) gives the
  seller `-S` of 0 with `lines.commission_waived` {kind, code, amount} and `commission_ordinary_total` (DH012 rewritten,
  `tax_invoice_net_positive`); the buyer's invoice is the total paid, net of a spread a code handed back (`price_before_discount`,
  `promo_discount`, `promo_code`, `total_paid`); `"order".commission_ordinary_total` stored at settlement, the seller's order
  `commission.saved_total_egp` (VAT included); the buyer's order `promo` {code, gives_spread, price_before_egp, discount_egp,
  total_egp, indicative, deposit_full_egp, deposit_discount_egp} and `amount_due` = the balance less that discount (also in
  `insufficient_funds`).
  Promo codes edit/delete (2026-10-26): `PUT|DELETE /dashboard/promo-codes/{code}` for a code nothing points at yet
  (`promo_code_unused()`, `in_use` on the list, else `409 promo_code_in_use`; audit `promo.deleted`, founder alert); `PATCH` also
  takes `ends_on` on any code; guard DH020 now freezes the terms of a used code only.
  Buyer price discount (`docs/features/buyer-price-discount.md`): a buyer code may take `price_percent` | `price_amount_egp`
  off the price, `discount_funded_by` commission | spread (gold), capped at the ordinary net commission or the spread; returned
  to the buyer and taken from `dahab_commission|dahab_spread` in the settlement; `order.price_discount_egp`; the public-to-buyers
  `POST /customer/me/buy-requests/promo-preview` (records nothing).
  App notes on sales (`docs/features/app-notes-sales.md`, 2026-10-26): `seller_estimate` on the seller's order detail until paid;
  wallet lines carry the order number as `reference` (app, PDF, staff statement) and staff rows a `bank {direction, name}`;
  `POST /dashboard/compensation` requires `order_id` (`GET /dashboard/compensation/orders`); `stone` + `certificates` on the
  work list and order detail, `GET /dashboard/orders/{order}/certificates/{media}` (`inspection.enter|order.view`); a stone free
  relist is capped at what the buyer paid (`free_relist.previous_price`).
  Settings page and relist (`docs/features/settings-page-and-relist.md`, 2026-10-27): setting `auth.staff_new_device_sms` (default on)
  — staff on a device not yet known get `device_code_required` and confirm by SMS (`/dashboard/auth/device-code/verify|resend`), a
  founder for any new device (since staff-edit-delete; setting off or no phone: the other founder approves); staff with no phone
  are not asked; `withdrawn → live`:
  `POST /customer/me/listings/{id}/relist` (own take-down only) and `POST /dashboard/listings/{id}/relist` (`listing.takedown`),
  `can_relist`, `taken_down_by`, `meta.counts.withdrawn`.
  Staff edit and delete (`docs/features/staff-edit-delete.md`, 2026-10-27): `PATCH /dashboard/staff/{id}` (name, email, phone;
  a founder's only by a founder) and `DELETE /dashboard/staff/{id}` (soft, final: `staff.deleted_at`, never yourself or a founder,
  email freed — unique among staff not deleted), both `staff.manage`; the phone is required on `POST /dashboard/staff`.
  Seller notes (`docs/features/seller-notes-oct27.md`, 2026-10-27): the price change also works while the piece is `in_review`
  (`can_change_price`, DH023 extended); `seller_sales_count` on the market piece (settled orders, function `seller_sales_count`);
  advance rows carry `order_id`, `seller.customer_id`, `recovered_at`, `written_off_at`.
  Dashboard performance (`docs/features/dashboard-performance.md`, 2026-10-28): the Overview's SQL reads the ledger
  once (golden test against the original statements), its global sections are cached 30 s per section after the
  permission check (`DAHAB_OVERVIEW_CACHE_SECONDS`, 0 in tests), `GET /dashboard/nav-counts` gives every badge and the
  Users tabs (each key only with its page's code), staff get 240 API requests a minute (customers 60), index
  `idx_ledger_txn_buy_request`.
  Bank per account (`docs/features/bank-per-account.md`, 2026-10-29): Dahab's receiving accounts are the money's banks —
  `GET /dashboard/banks`; a bank movement names its account (`receiving_account_id`; an own-account transfer the one it left,
  none = cash not assigned, and `to_receiving_account_id`, counted on its statement date); a release names
  `paid_from_account_id` (fixed, DH007); the daily close takes `bank_balances[]` (one per account) and stores
  `daily_close_bank` lines plus the not-assigned cash, locking when every line is 0 or with an explanation (`BankAccounts`);
  `bank` on bank-book rows. Every Dashboard list, the statements, the bank book and the customer's statement PDF are newest first.
  Labs and certificate costs (`docs/features/labs-and-certificate-costs.md`, 2026-10-31): `lab` (`/dashboard/labs*`, `reference.view` |
  `branches.manage`; public `GET /reference/labs`) holds the own / other / none certificate costs and the gold inspection cost (0 appears
  nowhere); every branch belongs to one, IGI first with the old settings' values (the `certificate.*` settings are gone). A new listing has
  one branch and takes its lab (`listing.lab_id`, `certificate_kind` `lab|other_lab|none`, `certificate_lab_id`,
  `certificate_other_lab_name`, staff and seller only; `igi` still read on input). `order.lab_id|certificate_cost|gold_inspection_cost` lock
  at acceptance (`branch_id` optional, `needs_branch_choice`), taken from the seller at pay-balance onto `igi_certificates`, `payable_by_lab`
  on the Dahab statement. A disabled lab hides its live pieces (`needs_lab_choice`, `POST /customer/me/listings/{id}/lab`); inspection may
  correct the certificate (`certificate_kind_found`); staff move an order within its lab only. Paying a lab is not built; IGI texts stay until a second lab goes live.
  Sentry (2026-11-19): `sentry/sentry-laravel` reports unhandled exceptions, warnings and up from the `sentry_logs` log
  channel, and sampled traces to the Sentry project `dahab-backend` (org `2p-3q`) when `SENTRY_LARAVEL_DSN` is set; our
  own 4xx `AuthApiException` / `DomainApiException` are dropped (`App\Support\Monitoring\SentryEvents`), request bodies
  and PII never sent; tests force the DSN to null. The gold feed's errors carry the provider's answer (sign-in secrets
  masked) and reach Sentry when the feed stops, then once per 6 hours per kind; the scheduler's empty
  "Scheduled command [… pricing:pull-feed] failed" is dropped (2026-12-10). The Dashboard and the Flutter app have no Sentry yet.
  Listing photo sizes (`docs/features/listing-photo-sizes.md`, 2026-12-16): optional `?size=thumb|large` on the market, seller and
  order media endpoints serves a WebP copy (≤ 480 / 1280 px wide, EXIF orientation applied, metadata dropped), stored encrypted
  beside the original (`….thumb.encs`, `….large.encs`), made by `MakeListingPhotoVariantsJob` after a photo upload or on the first
  read; other kinds and undecodable photos are served as they are. Flutter's `ApiImage` asks for the size that fits and decodes at
  the box's pixels (the fix for jagged photos on the web). A new listing photo must be at least 800 px on its shorter side
  (`dahab-listings.photo_min_side_px`, `422 validation_failed` on `file`); the app refuses a smaller one when it is picked.
- Dashboard: staff auth, customers/identity, staff and roles, Karats, Branches and hours, Gold pricing,
  Commission rates, Audit log, Customer file (with suspend/reinstate and, for `wallet.view`, the wallet panel) and the
  Wallet statement are live; on the Overview the safety figure, "Held on open orders" and Customer wallets are live
  (spec 008); Incoming transfers and Controls → Receiving accounts are live (spec 009); Listings to review is live
  (spec 010), with the read-only line, the order box, Cancel acceptance and the Buyers in line / Accepted chips
  (spec 011); Orders, Inspections (work list and results) and Buy requests are live (spec 012); the rest of the
  Overview and other sections are mock. Withdrawals (with Payout accounts to check), the Customer file's payout accounts
  and the held split are live (spec 013). Disputes and reports is live for disputes (queue, detail with the order, photos,
  Pass on, Resolve with compensation and suspension; listing reports are not built), and Orders shows the frozen
  banner, Requests for more time with Answer, the person named to collect with their ID, and the proxy handover
  (spec 014). Compensation, Bank movements and Daily closing are live, the Customer file has Adjust (wallet.adjust), the
  Orders list exports to CSV, and the whole Overview is live — no mock figure left on it (spec 015). Invoices is live:
  figures, invoices with their status from credit notes, export, credit notes, detail and PDF, Issue a credit note (spec 016).
  Disputes and reports has the Listing reports view (Dismiss, Take the piece down), the Customer file shows what the
  customer was sent, the closure and the pause trigger, Users has a Closed tab, Settings lists `saved.max_per_customer` (spec 017).
  Orders has the Free relist filter and badge, the order detail shows the offer, the relisted listing, where a sale came from
  and (with `rating.view`) the ratings; Listings shows "Free relist of order …" (spec 018).
  Spec 019: App text (Notifications and Help tabs), Terms and versions, Switches (with the stop-everything banner on every page),
  Promo codes, Market maker approvals (with the cost panel) and People to watch (on Inspections) are live.
  Spec 020: *Forgot password?* on sign-in with the forgot-password and set-password pages, Staff: *Add staff member*, *Disable / Enable*, an *Invitation pending* chip and a *Disabled* filter (gated by `staff.manage`), and the customer file's pause trigger *a password reset*.
  Spec 022: the listing detail shows *Price changes* (the seller's changes while live) under *History*.
  Spec 023: Promo codes is rebuilt to the design (terms, kinds, usage, cost), Market maker approvals shows views, files, *Against the guide*, Leave and the cost panel, Commission rates lists the first-sale exposure, the customer file has the first-sale advance card and the identity review asks for the ID number.
  Spec 021: every request sends `X-Device-Id` (`src/api/device.ts`, `localStorage` `dahab.device_id`) and `X-Device-Platform: web`; the
  *Waiting for approval* screen (`/device-approval`, polling, countdown, the device id with *Copy*), the *Account frozen* screen
  (`/frozen`, *Confirm my unfreeze*; a live session answering `account_frozen` lands there), the *Security* page (founders; holders of
  `founder.unfreeze_second` see only the freezes: pending approvals, freeze/unfreeze, known devices, history, *Freeze* offered after a
  refusal) and the notices bell in the top bar; the Audit page opens `?entry=<id>`.
  Testing fixes A: "Attempt N" on identity reviews, the users list and the Customer file (earlier attempts read-only), Verify /
  Reject while waiting for a new upload with how long it has waited, Reject on a listing waiting for changes, the karat-table note
  under the manual price preview, and Commission / Spread apart on the Dahab wallet statement.
  Package C: the order settlement reads "Commission before VAT" / "VAT in the commission"; the invoice detail shows the
  VAT-inclusive commission rows and the buyer's price-difference "Commission" line.
  Rejected identity (branch): *Move back to waiting* with a reason on the rejected customer's review panel.
  Handover ID check: the handover window (Inspections and the order detail) shows the buyer's ID when the buyer collects
  and the named person's when they do, front and back (`HandoverIdPhotos`).
  Offer details: Promo codes has *View* (every term in words, with an example); Branches takes a phone and a map link;
  the listing review shows the stone as stated; the invoice detail shows the waived commission and the buyer's discount.
  Promo codes has Edit (the New-code form filled in; a used code only its cap and end date) and Delete (unused codes only).
  The code form's buyer part: What the buyer gets (seller's price / lower deposit / % or amount off the price) and Paid for by.
  App notes on sales: Pay compensation picks the order; the statement shows *Received in / Paid to* the bank; the inspection
  dialog shows the stone as stated with *Open the certificate* (no certificate number); Orders has *All, closed too*.
  Settings page and relist: *Commission rates* is now *Platform settings* (sections open and close, *Sign-in security*), the
  `/device-code` sign-in screen, and Listings' *Taken down* tab with *Put it back on the market*.
  Staff edit and delete: Staff → Accounts has *Edit* and *Delete*; *Add staff member* requires the phone.
  Seller notes: *First-sale advances* page (Money, `first_sale.manage`), linked from Platform settings.
  Dashboard performance: the Overview's panels load apart, the sidebar badges and Users tabs come from one
  `nav-counts` request refreshed by every mutation, notices poll every minute (and on opening the bell), the banner
  every two minutes, and Vuetify's icons are inline SVG (no icon font).
- Flutter: registration + sign-in (with device OTP), session restore, refresh and sign-out are live;
  a suspended customer sees a notice with the plain reason (spec 007); the wallet balance and history are live
  (spec 008, `ApiWalletRepository`); Add funds and Your top-ups are live (spec 009); Home / Browse / the piece page
  (public market, filtered on the device), the sell flow and My listings are live (spec 010; the on-form payout
  estimate and saved pieces are still mock); the buy flow is live (spec 011: Send buy request with the deposit terms,
  Request sent, You need a little more, the place in line and Leave the queue on the piece page, the seller's
  Accept with the branch pick / Decline on their piece); Orders are live (spec 012: the orders and the requests not
  accepted on the Orders tab, and the order screen — bring the piece with a countdown, cancel the sale, the
  inspection result, accept/decline a new price, pay the balance with You need a little more → Add funds, the
  collection code, the returned piece with its code and Put it back on the market); the prototype's other order
  screens, notifications, etc. run on mock repositories (`lib/services/mock_repositories.dart`); Bank accounts,
  Add a bank account, Your details → Payout account, Withdraw with the email step, the `#/withdraw-confirm` page and the
  wallet's pending withdrawals are live (spec 013); Report a problem with photos, the order on hold with your report and
  Dahab's answer, Ask for more time and Someone else collects are live on the order screen (spec 014; the prototype's
  standalone Inspection, Pay and Collection-code screens were removed: their routes open the live order); the rate strip,
  the splash rate cards, the home calculator and the sell estimate read the backend's prices and quote, and Held on open
  orders lists what each request and order holds (spec 015); Transactions and invoices and the invoice screen with its PDF and
  credit notes are live, with View invoice on a paid order and Open the invoice on the wallet line (spec 016). Change phone
  (code) and email (link, `#/email-confirm`), the password and devices, the inbox with the bell count, notification settings
  (always-on rows), saved pieces and Save, Report this listing, Terms and privacy with the published documents, Contact us and
  Close my account are live (spec 017); the order screen's free-relist offer with its countdown, the relist form, "No Dahab fee on
  this sale" and the rating screen (no invite card) are live and the mock relist timer is gone (spec 018); Help reads the published entries and the app's texts are
  editable end to end (spec 019); the app shows the stop banner, honours pauses and the sharing switch, accepts the terms before anything else,
  and a market-maker account sees approved pieces marked and may send its code. Invite a friend is live (spec 023: the code, Share/Copy counted, where it stands; shown only while the backend's referral switch is on); the promo card on the sell form previews a code against the backend and the paid-early note follows `pays_advance`; the seller's order shows the advance and what a code saved; the prototype's staff screens are gone. Change fee / Change price on the seller's own live piece (spec 022: the real form, `R.editprice?id=`, the live "You would receive" from `/reference/quote`; the button follows `can_change_price`; a reserved piece says why; `R.editprice` is no longer mock; texts `listing.price.*`, Arabic AR-DRAFT); Forgot password (spec 020): *Forgot your password?* opens the phone step, then the code with a new password (resend countdown), and sign-in shows what the reset stopped (cancelled withdrawals, the pause); texts `auth.reset.*` (Arabic is AR-DRAFT until the owner reviews it). Testing fixes A: the National ID row and the header pill show
  the real identity state (`verification`), "Upload your ID again" (`R.idAgain`) sends a new attempt, the customer reloads on resume, on
  `verification_required` and on inbox activity, Sell step 1 says to verify first, inbox items open the right screen by type; texts
  `account.identity.*` (Arabic AR-DRAFT). Package B: the Wallet's *Download* makes the server PDF for 30 days / 90 days / 12 months (the
  hard-coded text statement is gone) and the history says when it shows only the latest movements; texts `wallet.statement.*`. Package C: the invoice screen
  shows the VAT-inclusive commission rows and the buyer's "Commission" line; texts `invoice.vat.*`.
  Rejected identity (branch): a rejected customer sees "Your ID was not approved" with *Contact customer service* instead of the
  upload form (screen, sell gate, inbox, National ID row); texts `account.identity.rejected_*|contact_support` (AR-DRAFT).
  Balance due first: a refused buy request opens "Finish your open order first" with *Open the order*; texts
  `buy_request.balance_due.*` (AR-DRAFT).
  Handover ID check: *Someone else will collect it* asks for their ID like sign-up — Egyptian ID (front + back) or passport
  (photo page, another page optional) — with a preview of each photo; texts `orders.back_of_their_id|the_page_with_their_photo|
  another_page_optional` (AR-DRAFT).
  Offer details: *Hours and address* on each branch of Sell step 3 and on the order opens the branch (hours by day, phone with
  Call, map); the sell form sends the stone's carat, clarity and cut (asked for gold with diamond too) and shows the gold rate per
  gram; the seller's piece shows the IGI certificate cost; the piece page and the order show the certificate (or "No
  certificate") and the stone; the buyer's order shows the price, the code's discount and the total; the code saving is VAT
  included; the invoice shows the discount or the waived commission; texts `branch.*|stone.*|order.promo.*|invoice.waived.*`
  (AR-DRAFT).
  Buyer code card: *Have a promo code?* on the piece page above *Send buy request* (Apply shows price, discount, you pay,
  deposit; the code goes with the request; the old pop-up is gone); texts `buy.code.*` (AR-DRAFT).
  App notes on sales: the seller never sees how many buyers are in line, only the first request; *What you will receive* on the seller's order; *Waiting for Dahab to
  confirm* top-ups on the pay screen; the sell estimate says VAT included; the stone relist is capped; texts `order.estimate.*`,
  `order.pay.pending_topups.*` (AR-DRAFT).
  Settings page and relist: *Change making charge* (piece page and My listings), *Put it back on the market* for a piece the seller
  took down, and sell step 1 takes the weight, making charge and asking price as typed numbers; texts `listing.relist.*`,
  `sell.figures.*` (AR-DRAFT).
  Seller notes: the video plays inside the piece page (last gallery slide, *Watch the video*), My listings shows the photo,
  buyers see "Has completed N sales on Dahab", *Change making charge* while in review; texts `piece.seller_*|video_*` (AR-DRAFT).
  Labs and certificate costs: Sell step 1 asks which certificate (a button per lab, *Another lab* with its name, *No certificate*) and lists
  labs with cost, *Recommended*, branches with address and hours, one branch chosen; Sell step 3 no longer asks; accepting names a branch only
  when needed; a piece whose lab stopped asks for another; texts `labs.*` (AR-DRAFT). Dashboard: *Labs and branches*, *Certificate found* on
  the inspection, same-lab Change branch, lab fees by lab on the statement.
- Flutter's `API_BASE_URL` defaults to `http://127.0.0.1:8000/api/v1` (`lib/core/config/app_config.dart`); the production host is passed
  with `--dart-define` only when building a deploy version.

---

# Part 2 — Backend repo (dahab-backend)

Laravel 12 API (PHP 8.3+, PostgreSQL 16, Redis, Sanctum, Horizon, Pest 3, l5-swagger).
The rules are in `.specify/memory/constitution.md`, and the specs live in `docs/`.

## Spec Kit + Laravel skills

Non-trivial work goes through the Spec Kit lifecycle (`/speckit-specify → /speckit-clarify → /speckit-plan → /speckit-tasks → /speckit-implement → /speckit-analyze`).
Use the Laravel skills in `.claude/skills/laravel-*` inside those phases:

| Spec Kit phase | Laravel skills to apply |
|---|---|
| `/speckit-plan` (data-model, contracts) | `laravel-migrations`, `laravel-eloquent-models`, `laravel-api-endpoints`, `laravel-auth-authorization` |
| `/speckit-tasks` | Split each endpoint into tasks along the skill boundaries: migration → model/factory → Action → FormRequest/Resource/controller/OpenAPI → Pest feature test |
| `/speckit-implement` | The skill for each task's layer: `laravel-migrations`, `laravel-eloquent-models`, `laravel-actions-services`, `laravel-api-endpoints`, `laravel-auth-authorization`, `laravel-queues-notifications`, `laravel-pest-testing` |
| Before marking tasks done, `/speckit-analyze`, or a PR | `laravel-quality-gates` |

## Postman collection

`postman/Dahab-Backend.postman_collection.json` mirrors every route in `routes/api.php`.
Whenever a task adds, changes, or removes an API endpoint, update the matching request in
that collection (and the environment file if new variables are needed) as part of the same
task — see `postman/README.md` for the exact steps. Do this before marking the task done.

## Commands

```bash
composer test               # Pest
./vendor/bin/pint           # format
composer swagger:generate   # OpenAPI
php artisan migrate:fresh --seed
```

## This repo is the source of truth for

API endpoints and HTTP methods · request parameters and validation · authentication ·
authorization (permissions) · response structures · pagination · filtering · sorting ·
error responses and `code`s · API Resources · API field names.

The contract lives in code and is generated from it — do **not** hand-write a parallel
`openapi.yaml`:

| Artefact | Role |
|---|---|
| `routes/api.php`, controllers, `app/Http/Requests`, `app/Http/Resources`, `app/Actions` | The behaviour |
| `#[OA\…]` attributes on controllers/Resources/Requests | The documented contract |
| `storage/api-docs/api-docs.json` (gitignored) | Generated OpenAPI — refresh with `composer swagger:generate` |
| `postman/Dahab-Backend.postman_collection.json` | Manual-testing mirror of every route — see "Postman collection" above |
| `specs/*/contracts/` | Spec Kit planning artefacts; may lag the code. Code wins on disagreement |

## When you add, change, or remove an endpoint or an API field

1. **Inspect existing consumers first** — `../dahab-dashboard/src` for `/dashboard/*`,
   `../dahab-flutter/lib` (+ `test/`) for `/customer/*`: the path, the field (search both
   `snake_case` and the mapped casing), the enum values and the permission strings.
2. **Classify the change** using the table in Part 1. Breaking changes ship under a new version
   prefix per the Constitution.
3. **Update the contract in the same task**: `#[OA\…]` attributes, then
   `composer swagger:generate`; the Postman request (body kept in sync with the FormRequest
   rules, auth, saved-token test scripts); Pest feature tests.
4. **Update or report consumer impact** — for a feature, implement the frontend changes per the
   multi-project workflow in Part 1; for a Backend-only task, report impact with the impact-report
   shape. Never silently break a consumer.

Do not invent frontend behaviour. Don't add fields, filters or endpoints "because the UI
might want them" — build what the spec/docs and the user's request require, and when a frontend
needs something the API lacks, state it as a Backend requirement for the user to approve (ideally
through the Spec Kit lifecycle above).
