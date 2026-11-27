# Phase 11 cash credit / historical evidence checkpoint

Baseline: 3b67c640dc0fbf10abc44577c361adcd59aabea9. Development first, CI last. WePOS by WFS Project.

## Implemented
- Mixed cash deposit plus receivable issue; exact approved cash or external collection, linked drawer evidence, original collection reversal and deposit refund on stock-aware void. Outgoing cash remains reversible with admission flags off. No synthetic Payment. Existing ordinary paid-sales reporting is retained; credit posting-period totals separate gross issue, AR, deposit, cash/external collections, reversals and void. Drawer totals already include cash logs once.
- Approved reduction of prior partial invoice nonrecoverable tax/freight expense. Exact component cap, shared outstanding cap and original reversal. Not general price/quantity adjustment or arbitrary new charges.
- GL pilot verifies original tender payment/refund evidence and reconciles inventory/AP/AR against independent source balances. Reports explicit missing source counts and sample IDs. Not a complete historical entity GL.
- Historical product-only sale location replay starts from zero, requires original document hash for each nonzero ledger mutation, physical count and two-person approval. Bounded to 500 rows, excludes variants, procurement and active orders. Original-sale location used for future refunds. Document authenticity is operator-attested, not independently verified.
- WA2 paginated export and early byte bound, retains 1,000 records / 8 MiB / 47 chunk limits. iOS native ciphertext document picker with security-scoped access, protected temporary export and cleanup. No native-device run.
- Android persistent single unresolved/latest print attempt; prepared survives restart as uncertain, no auto-reprint, operator acknowledgement. No physical print proof or complete historical print audit.
- Finance fingerprint verification at approval/replay and selected source verification, cash log restore guard. Midtrans status adapter separates sandbox and production configuration and requires explicit authorization, exact provider order reference and no refund evidence. No live provider calls or settlement/payout proof.
- Existing WP1/WA1/WA2, credit, partial invoice allocation, actual costing, inventory and variant policies preserved. New financial pilots default off.
- Extended finance approval, historical warehouse allocation, source coverage and mobile recovery/report UI; not independent redesign of every page.

## Evidence
264 named standalone checks passed (215 prior plus 49 additional, including 6,000 additional deterministic cases); PHP lint on 40 tested policy/script files, Java AES-GCM compile and execution passed. 14 new/modified tested blobs match GitHub; remaining tested blobs unchanged from baseline. Laravel mixed credit lifecycle scenario authored, not executed. Local source clone blocked by DNS; Composer, Flutter/Dart and PDO SQLite unavailable. Full framework, migration, target database concurrency, iOS/Android runtime, hardware printer, actual provider, full source archive checksum and rendered screenshot acceptance not performed. Local evidence ZIP is tested subset, not full repository. No remote CI dispatched, no deployment, no merge.

## Remaining
Complete mixed noncash credit tender and ordinary sales/shift/report parity; full historical GL coverage including partial invoices/variants and source-bound periods; actual authorized provider and payout reconciliation; broader invoice adjustments; original-document historical procurement and variant allocation; scalable streaming native recovery; full master data and independent premium web/Flutter redesign; durable full printer history and hardware tests. Preserve all existing gates and run integrated acceptance only after development, on exact candidate SHA. No fabricated evidence.
