# WePOS changelog

## Phase 11 — Tender & streaming recovery (candidate)

- Mixed noncash credit deposit and exact refund evidence, shift credit reporting, posting-date GL and receipt coverage.
- Supplemental invoice debit/reversal, dynamic AP, approved production-status payout matching and fee accounting (document evidence, not verified bank settlement).
- Historical warehouse V2 receipt/return and variant replay; WA3 framed encrypted streaming and native pickers; persistent SQLite printer history.
- Master-data integrity and targeted finance/recovery UI improvements.
- 309 standalone checks passed; full runtime acceptance pending. No CI dispatch or deployment.


## Phase 11 — cash credit, historical evidence and native recovery (CI deferred)
- Cash deposit plus AR issue, shift-bound cash collection, exact reversal, deposit refund on void, and drawer evidence with no fictitious Payment or double counting. Separate posting-period finance report and mobile insights.
- Exact tax/freight expense credit against approved partial invoice, original reversal, component and shared payable cap.
- Source-reconciled GL pilot with independent inventory/AP/AR balances, tender-source verification and explicit historical coverage gaps.
- Approved product-level historical sale location replay with per-mutation document hashes, physical counts and original-sale refund routing; no invented historical moves.
- WA2 paged export and early byte cap, native iOS encrypted file picker, Android durable printer attempt journal and manual uncertain-outcome recovery.
- Approval fingerprint reconstruction and restore cash evidence guard; separately authorized read-only Midtrans sandbox/production status, exact case-sensitive reference, no payout inference.
- Local standalone regression: 264/264 named checks, including 49 additional checks and 6,000 new deterministic cases; 40 PHP policy/script files linted, Java AES-GCM executed. Framework/native/provider acceptance remains pending.

## Phase 11 — credit lifecycle, allocated supplier credit, WA2 recovery (CI deferred)
- Two-person full-credit POS issue, external collection, exact reversal, stock-aware void, per-customer exposure cap and separate AR aging; no simulated cash tender.
- Explicit supplier return credit allocation across partial invoice lines, atomic application/reversal and outstanding cap.
- WA2 encrypted chunk envelope, bounded bulk receipt reconciliation and Android encrypted file picker; WP1/WA1 retained.
- Real Midtrans sandbox GET Status adapter with signature/merchant/order/amount validation; no live provider acceptance or payout claim.
- Approved historical tender import from exact original payment/refund evidence; no backdating or duplicate stock/cash mutations.
- Printer in-flight deduplication and connect timeout hardening; finance web and Flutter aging/recovery UI additions.
- Local standalone policy/codec regression 215/215; full framework/device acceptance not run.

## Phase 11 — entity opening, partial invoice and archive reconciliation (CI deferred)
- Two-person incremental entity opening with disjoint account scope, exact documented AP/AR bank clearing and original-match reversal guard; no provider settlement claim.
- External AR due dates and verified aging; unknown historic due dates are explicit.
- Partial receipt invoice quantity reservations, nonrecoverable tax and freight expense policy; existing full invoices and credit reversal retained. Partial invoice credits require future exact allocation.
- WA1 complete scoped encrypted journal snapshot within 100 records/240 KB, atomic import after batched read-only receipt reconciliation, no automatic resend.
- Warehouse location movement replay and reconciliation against persisted balances/revisions, no inferred historical locations. Web/mobile API and web ledger panel.
- Persistent variant policy protection across web/mobile master data changes and staged product-image replacement.
- 46 new standalone PHP checks and 123 re-run prior PHP/JVM checks (169 total); framework and device acceptance pending.

## Phase 11 — inventory GL, approved AP/AR and portable recovery (CI deferred)
- Default-off line-level invoice matching with exact receipt quantities and minor-unit prices; approved external AP payment evidence and original reversal share balance cap with supplier credits.
- Approved inventory opening uses verified FIFO/weighted average and digest; enrolled inventory receipt, sale/COGS, refund and supplier return postings share source transaction. Historical refund before opening posts to opening equity, not current COGS.
- Approved external AR opening, collection and original reversal; no POS credit sales or bank settlement. Cumulative pilot trial balance with source verification and bounded work.
- Portable AES-GCM pending-intent bundle with separate random recovery key, scoped receipt lookup before admission, no automatic resend. Android/iOS source and Flutter recovery screen.
- Historical variant warehouse opening from zero-origin adjustment/opname chain and exact variant revisions, physical allocation by variant/location; old order/PO histories remain excluded.
- Finance workspace, line matching, GL view, AP/AR web/mobile reporting and restore evidence protections. 34 new pure policy checks plus 89 re-run regressions (123 total); framework and device acceptance pending.

## Phase 11 — encrypted journal, actual costing and payable pilot (CI deferred)
- Native AES-256-GCM journal envelope with Android Keystore/iOS Keychain and scoped authenticated metadata. Transactional v3 migration, legacy verification, cleanup and fail-closed key loss; no SQLCipher/full disk claim.
- Read-only scoped actual-cost preview on product detail, before enabling posting or costing pilots.
- Verified zero-origin FIFO/moving weighted-average replay from partial receipt, sale/refund and approved physical supplier-return evidence. Prospective actual COGS snapshots and original reversal; no GL COGS posting or inferred acquisition cost.
- Exact receipt-batch invoice approval posts payable/clearing; approved supplier credit application and immutable original reversal, no bank settlement or full AP/AR claim.
- Variant option allowlist with required-group feasibility, editor, pricing, web POS and Flutter catalog/draft. Bounded serialized Android printer transport, timeout/uncertain outcome and no automatic duplicate resend.
- Local JVM and PHP standalone checks: 49 named checks (2,000 AEAD round trips, 4,000 cost conservation runs, 1,000 payable round trips, 1,000 modifier subsets). Framework, native device and printer acceptance pending.

## Phase 11 — internal double-entry and approved finance evidence (CI deferred)
- Opt-in historical warehouse opening for verified adjustment-only product balance: complete bounded ledger chain, expected history digest, counted multi-location allocation conserving aggregate, durable opening evidence and mobile journal. No inferred legacy order/PO location.
- Variant modifier groups can inherit product groups or explicitly allow a subset/none, with revision check, tenant-scoped editor, shared pricing enforcement, Flutter draft projection, and web cart variant selection/persistence. Existing configured restrictions remain enforced if editing pilot is disabled.
- Default-off transactional internal tender journal with exact minor-unit debit/credit rows, tax and service separation, explicit noncash clearing and original-entry reversal for refund/void even with posting disabled.
- Forward-only approved standard-cost snapshots at stock sale and matching reversal. No historical backfill or automatic COGS. Two-person approval register with document reference and SHA-256 attestation, supplier-credit evidence bounded by verified physical-return ledger, no implied payable or external settlement.
- Scoped finance register, web approval UI, period movement and reference reports on web/mobile, restore evidence preservation, regression scripts and feature tests. 20 local policy checks, including 2,000 reversal cases; framework/device tests pending.

## Phase 11 — routed POS, original-location reversal and procurement evidence (CI deferred)
- Default-off warehouse choice for web and expanded mobile POS, bound to canonical request fingerprints, immutable order location, payment validation and durable outbox/receipt. Refund and paid void derive location from original sale ledger, even when routing is disabled. Restore protects explicit order location. Location registry blocks archiving a location with unpaid routed orders.
- Exact bounded read-only procurement reference totals from partial receipt and approved physical return ledgers, displayed separately from payments in web/mobile reconciliation for finance + inventory permissions. Invalid and over-limit data are explicit; no supplier credit, settlement, historical COGS or accounting posting.
- Added policy regression scripts (35 named local checks, including 2,000 location reversals and a 10,000-row exact total), feature and Flutter tests authored but not run. Remote CI remains manual and deferred.

## Phase 11 — routed procurement and return lifecycle (CI deferred)
- Added separate return approval permission without automatic production role grants; cancellation by requester and rejection by distinct authorized operator. Terminal decisions retained without changing stock. Scoped cursor-based evidence discovery and detail API.
- Default-off explicit destination for partial receipt with product/variant aggregate linkage; physical return uses original receipt location even when the receipt-routing flag is disabled. Existing default routing and idempotency payload remain compatible.
- Mobile operation forms for receipt destination, return discovery, draft, approval, cancellation and rejection through existing durable journal. Web permission matrix labels the privileged approval permission. No financial settlement posted.
- 16 standalone policy checks including 1,000 routing cases passed; framework integration and UI tests authored/not executed.

## Phase 11 — supplier-return pilot (development, CI deferred)
- Receipt-linked physical return planner, bounded exact reference value, separate operator approval, transactional idempotent mobile API, product/variant stock movement and default receipt warehouse check, rollback on ledger or audit failure, and restore guard. No supplier settlement, historical COGS or cross-location return. Flag defaults false. Integration tests authored but not executed.

## Phase 11 — integrated development checkpoint (CI deferred by request)
- Phase 3 actual Laravel and Mobile CI, APK and Android smoke passed on 3d0e73e. Reconcile its ancestry into existing PR #4, preserve expanded checkout and recovery tests.
- Default-off partial PO receiving: exact line snapshots, revision/remaining quantity validation, transactional per-batch evidence, unit cost and stock ledger, mobile operator form, legacy full receive/status guards, restore evidence protection.
- Default-off actual warehouse balances for explicitly enrolled new empty products and variants, immutable default POS location, atomic revision-bound transfers, shared aggregate stock movement link, default-location stock availability check, mobile activation/transfer, web balance report.
- Single-store compatibility guard for server-wide backup and global role mutations; multi-store actions denied pending independent server administration boundary. Avoid N+1 purchase receipt existence lookup.
- Local pure PHP contracts and seeded transfer conservation pass; full integrated Laravel/Flutter CI deliberately deferred, not a release. No merge, deployment, automatic workflow trigger or new PR.

## Phase 11 — integrated checkpoint 7
- Add offline read-only backup ZIP/SQLite structure verifier with SHA-256, CRC, bounded expansion, unsafe entry rejection and explicit no-restore result. Register 13 passing fixture regressions in manual Laravel CI.
- Mark existing backup files present/unverified; add backup readiness panel and filters, reflect existing checkout generation restore blocker without claiming recovery.
- Exclude soft-deleted orders consistently from item totals and top products; add report aggregate difference and dashboard operational links. Internal payment totals are not bank settlement.
- Scope role user counts to viewing store, add role permission comparison and clarify global definitions. Add supplier open-PO focus and null-safe search, label receipt settings preview as sample.
- Add mobile printer diagnostics with explicit permission/connection controls and no automatic printing. Fail closed on workspace reload and show invalid monetary values instead of zero.
- Three new Laravel feature checks authored, not run. Full framework, UI/device, printer and financial acceptance still pending. No new financial mutator, PR, merge, automatic workflow, deployment or phase increase.

## Phase 11 — integrated checkpoint 6
- Add warehouse control web and mobile with scoped location registry projections, outstanding PO lines, destination evidence, aggregate stock reconciliation and ledger chain inspection. Explicitly no per-location stock assumptions or writes.
- Add separate default-off warehouse metadata registry, create/edit/archive/reactivate with audit, revision conflict, store-scoped code validation, and no deletion or reassignment of default/stock/PO. Reject archival of default or open-PO location.
- Add responsive registry screens on web/mobile and role-aware navigation. Return no-store reports; align existing web modifier update/archive permission with route permission.
- Package required SQL query files and fail packaging if any are missing.
- Actual local 13/13 SQL fixture tests and 4 package-fixture checks (syntax, inclusion, exclusion, missing-query rejection) passed. Eight new Laravel HTTP feature tests authored but not run. Candidate CI still blocked on corrected Phase 3 retest; no financial mutator added, no merge, deployment, automatic workflow or phase increase.

## Phase 11 — integrated checkpoint 5
- Add exact minor-unit PO calculation, composite product/variant lines, gated variant purchasing and receipt allocation with latest unit cost on variant and ledger; preserve exact subtotal after receipt.
- Add explicit opening allocation for existing positive stock with reconciled non-sale/non-PO ledger only. Preview and bind source ledger ID, hash, balance and physical allocation; preserve opening evidence through backup restore.
- Add mobile product reactivation, searchable master parent selector and modifier attachment editor with pagination/revision; archive legacy web modifier groups and removed options instead of deleting them.
- Add variant estimated latest-cost valuation and bounded CSV, label legacy inventory valuation separately, preserve unknown costs.
- Add unified mobile recovery center accessible with build pilot disabled; scope history, fetch terminal receipts without replay or automatic mutation, avoid reading retained legacy journal once v2 is installed.
- Local PHP 38/38 checks, four syntax checks, and 6/6 extracted SQL fixture checks passed. Four Laravel and four Flutter tests authored, not executed. No new PR, merge, auto workflow, deployment or phase bump.

## Phase 11 — integrated checkpoint 4
- Upgrade the two local financial journals to one SQLite database with a transactional cross-operation pending guard; import old operation journal without deleting evidence.
- Add seven scoped master data resources with field allowlists, role checks, revision conflicts, reversible archival, hierarchy validation and modifier attachment API; connect dedicated mobile resource editors.
- Add explicit variant stock mode, revision counters, aggregate/variant ledger fields and shared sale/refund path. Activation restricted to new empty products without sales/PO/ledger history; disabled by default; legacy stock paths reject variant-mode changes.
- Add idempotent variant activation/count API and searchable mobile operation selectors for products, variants, suppliers, PO, refunds and shifts; add responsive web variant integrity report.
- Preserve historical customer association after archive and extend restore protection to variant stock evidence.
- Local 26/26 PHP contracts and 100/100 cross-journal SQLite model races passed, 3 PHP lint checks passed. New framework tests authored but not run. No new PR, automatic CI, merge or deployment.

## Phase 11 — integrated checkpoint 3
- Recover the complete Batch 2 branch non-force; add base product mobile catalog create/edit/archive with scoped SKU/category checks and optimistic field fingerprint, searchable customers/tables, strict tenant identity.
- Fix web initial stock double counting, foreign modifier association, stock-adjustment permission/transaction and stale stock opname checks.
- Add bounded read-only catalog snapshots per authenticated scope, 24-hour expiry, logout eviction, no financial/customer cache, explicit checkout abandon and lock unresolved drafts even when build flag is off.
- Add transaction-bound mobile operation ledger, terminal lookup/abandon, durable device journal and restore evidence guard; require request UUID for new operation writes.
- Share purchase draft creation across web/mobile with global daily numbering, bounded totals and scoped active supplier/product validation, terminal PO states and supplier archival instead of cascading deletion.
- Add fresh server receipt text, 32/48-column preview/copy and explicit Bluetooth send, remove location permission request for paired devices, mark web/mobile copies with status and no bank settlement assertion.
- Local PHP 8.4.24: 36 direct checks and four file syntax checks passed; framework/device/runtime acceptance remains pending. No new PR, main merge, automatic workflow or deployment.

## Phase 11 — integrated checkpoint 2
- Add separately gated mobile checkout v2 with variants, modifiers, vouchers, customer, order type, table validation and stable canonical intent. Retain v1 receipt compatibility, shared ledger and product-level stock policy.
- Add stable draft request keys, shared outbox enqueue/terminal lookup, opt-in expanded cash terminal, pending recovery and draft locking. No automatic retry or external payment settlement.
- Add separately gated shift open/close, full cash refund, optimistic multi-line stock count and PO receipt APIs and Flutter actions screen. Require epoch, RBAC, IDR, store and audit; no activation by default.
- Add reconciliation read model, daily breakdown, mismatch list, separate approved refunds and web/mobile reporting screens. Not bank settlement.
- Carry Phase 3 user guard and SQLite settings into combined candidate; prior shared order guard already uses web permissions. Full branch ancestry and CI still pending.
- Add nine Laravel framework tests and one Flutter test, not executed. Local PHP contract 24/24 and lint 2/2; pending exact blob verification. No new PR, merge, APK or deployment.

## Phase 11 — integrated development checkpoint (2026-11-25)
- Add a role- and store-scoped operational workspace with 10 modules (orders, refunded orders, shifts, inventory, movements, suppliers, purchases, tables, vouchers, customers), bounded paging and search, and minimal order/payment/refund detail. Preserve all existing pages.
- Add web Operations center, dashboard and navigation entry, scoped CSV export of the current filtered page with formula neutralization, shared focus/touch/reduced-motion styles.
- Add Flutter operations workspace, detailed order sheet, local SQLite draft per origin/store/operator, product variant and modifier selection, voucher preview, server-authoritative quote and split tender planning without financial writes. Offline edits apply only to saved lines, not offline finalization.
- Harden purchase receipt with conditional status claim, transactional stock and supplier update, prevent stale received status overwrite, reject incomplete foreign/untracked stock opname and edit draft quantities. New framework cases authored, not yet executed.
- PHP CLI 8.4.24: 13/13 CSV contract checks, two syntax checks; exact blob hashes match. Full framework, APK, UI and database target remain unverified. Phase 3 repair 0d1e0b6 awaits fresh manual CI; the combined candidate has not yet integrated that patch. No new PR or main merge.

## Phase 9 — 2026-11-25 (unverified integration candidate)
- Align PR #4 ancestry with the exact two-file Phase 4 repair, preserving the Phase 8 tree at the merge commit; no merge to main or additional PR.
- Introduce versioned web order intent fingerprint, global transaction-bound request-key claim, owner/payload binding, order link and rollback. Historical keys without fingerprint fail closed with a reconciliation message; no order is recreated.
- Preserve web key claims on staged database restore in addition to mobile checkout receipts.
- Add four framework regression cases (not executed) and a PHP contract test with 18 actual checks passing; verify both PHP blob hashes against repository.
- Full Laravel, Flutter, HTTP concurrency, migrated target DB, device and package gates remain pending. Keep checkout disabled by default and workflow_dispatch only.

## Phase 8 — 2026-11-25 (acceptance candidate, not released)
- Repair malformed UUID regex and duplicated source tail in Flutter checkout outbox on existing PRs #3/#4; canonical UUID v4 validation and one new Flutter test.
- Add transactional daily global order sequence, preserving existing receipt numbers; serialize operator and shift checks, shared pricing and voucher reservation; conditional voucher release prevents negative counts.
- Add staged SQLite integrity and immutable receipt preservation checks before restore, unique staging directory, archive path checks and WAL checkpoint refusal. This is not a process-wide maintenance lock or complete restore atomicity.
- Add five PHP framework regression methods and four executed SQLite guard model tests (75 paired races plus rollback). Three exact new PHP files pass syntax lint. Framework tests and target DB acceptance not executed.
- Keep PRs #2/#3/#4 draft and manual-only CI. No new PR, merge, APK, release or deployment.

## Phase 5 — 2026-11-24 (stacked development candidate, not released)
- Add read-only SQLite receipt/order/payment/refund/stock ledger auditor; fail CI on inconsistent checkout fixture data. Ten actual local Python SQLite fault-injection tests pass, including file hash preservation.
- Add loopback HTTP disconnect harness and two actual local transport unit tests. Wire real post-commit upstream response-loss and replay into manual HTTP acceptance; actual Laravel integration not run.
- Display historical checkout receipt separately from current refund/deletion status; add scoped current-order metadata.
- Harden shared POS pricing against inactive variants, inactive/cross-tenant modifiers, duplicate options and unauthorized line/order/voucher discounts.
- Reject payment if original shift is closed, and reject legacy global web idempotency keys owned by another operator/store or soft-deleted order. This is a behavior change requiring full web regression; legacy key payload binding and concurrent numbering still incomplete.
- Seven new Laravel feature cases authored (not run). Default mobile write flag remains false; no new settlement or refund write route.
- Repeat 16 prior pure PHP checks and 100 simplified SQLite race scenarios successfully. No new full CI, APK, backend package, merge or deployment. Manual-only workflow triggers retained.

## Phase 4 — 2026-11-24 (stacked development candidate; not released)
- Add atomic no-sale terminal receipt and paid-versus-abandon race acceptance. No existing paid receipt is overwritten.
- Require a configured external UUID v4 generation for checkout/quote/recovery, bind pending payload to generation, and block app restore while the old generation remains configured. Operator must rotate generation after offline restore.
- Add role-scoped sales summaries, period filters, net payment amounts, inventory status/pagination/search, catalog search, read-only active product variants/modifier detail and voucher preview API.
- Add Flutter Insights workspace, catalog search and product detail sheet, and explicit uncertain-payment resolution dialog. Keep cash-only pilot gated; no payment gateway or variant checkout rollout.
- Correct web dashboard and inventory aggregates to exclude soft-deleted orders; scope ledger reads to store.
- Add eight Laravel checkout/insights cases plus one backup guard case, one Flutter marker case and one HTTP race scenario. New full CI not run. Two exact PHP blobs linted, 16 pure checks passed, isolated SQLite model passed 100 races plus rollback and scope checks.
- PR #2 is unchanged, Phase 4 is stacked on Phase 3. Manual workflows only. No APK/package created in this batch.

## Phase 3 — 2026-11-24 (development candidate, not released)
- Add opt-in IDR cash checkout, authoritative quote, mandatory operator shift, and scoped replay ledger.
- Atomic order, payment, inventory ledger and receipt persistence through the existing OrderService; lock shift during close and lock product pricing for mobile checkout.
- Separate Flutter SQLite outbox with origin/store/operator isolation, durable UUID, one pending transaction, and receipt matching. Do not migrate legacy offline orders.
- Add pilot POS with paged product list, quantities, manual discount, server-calculated tax and total, cash/change, live shift sales and receipt recovery.
- Add 8 Laravel feature tests, 5 Flutter test cases (including real HTTP checkout and session binding), and 2 concurrent HTTP scenarios. Test suites are authored, not yet run on CI at this revision.
- Preserve manual-only GitHub Actions and no automatic deployment.
- Default server write flag and default Flutter pilot flag remain false. Only optional CI debug APK opts into the pilot UI.

## Phase 2 recovery — baseline 168f56e
- Reconstructed Laravel bearer authentication, catalog and settings, scoped mobile login/logout and secure storage.
- Recovered Phase 1 test isolation and package safety; two manual CI runs passed at the identical source tree 8645d825304e2754d5dda34c0f490fcad10b6768.
- PR #1 squash-merged with explicit approval. Recovery is not the historical old-repository commit.
