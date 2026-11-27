# Phase 11 — Credit lifecycle, allocated supplier credits and WA2

Baseline: c52f09603d832a4aa466dc8a0cfed2c0c75247af. Candidate remains draft PR #4. Development first, remote CI deferred.

## Implemented source
- Full-credit pending POS order with customer, valid original shift, exact item/total digest, approved due date and explicit customer exposure limit. Issue AR/revenue/tax/service journal and stock movements in one transaction; existing inventory cost and COGS hooks. Separate credit state (open/partial/settled/void); original payment_status remains unpaid; no fake Payment, loyalty or drawer cash. External collection, exact reversal and approved void after all collections reversed. Ordinary payment/cancel/refund blocked for credit orders.
- Return-to-invoice line allocation spanning multiple approved partial invoices, exact goods value, cumulative capacity/outstanding limits and atomic application/reversal. Tax/freight adjustments and arbitrary credit notes not included.
- WA2 up to 1,000 records and 8 MiB plaintext, authenticated chunk index/count/archive identity, existing WP1/WA1 compatible, bounded bulk receipt lookup and atomic local import, Android SAF ciphertext file transfer. No automatic resend. iOS large-file picker and native device acceptance pending.
- Midtrans sandbox GET Status, fixed TLS host, scoped merchant/server key, exact order/transaction/currency/amount/status/signature evidence. No credentials configured in candidate defaults; no real sandbox request or provider settlement tested. Not bank payout or production verification.
- Historical tender approval for terminal paid or fully refunded order, exact stored tender/change/refund, source digest, no backdated posting or duplicate stock/cash action. Disallowed after entity opening; entity opening also rejects existing tender/credit journals. Not a complete historical GL.
- Printer in-flight duplicate suppression, connection timeout guard, transport diagnostics and WFS branding; no persistent print deduplication or physical verification.
- Finance approval and aging web panels, Flutter aging and encrypted recovery screens; no claim of entire independent redesign.
- Added Laravel lifecycle and historical tender tests; authored but unexecuted.

## Actual evidence
Standalone PHP scripts and Java AEAD codec ran 215/215 named checks (169 previous + 46 new), including 24,000 deterministic loop cases in total. PHP lint on 30 tested source/script files passed. No full local checkout: DNS failure, Composer/Flutter/PDO SQLite unavailable. Remote CI not dispatched. No APK, backend package, screenshot or hardware acceptance. Local evidence ZIP is tested subset, not full repository. Full source available via exact candidate GitHub archive.

## Remaining
Full historical entity GL and reconciliation, historical warehouse allocation with original evidence, credit cash/shift/customer/report lifecycle and mixed tender, broader invoice adjustments, provider merchant sandbox acceptance and actual settlement, larger/device archive recovery and iOS file picker, full master data, persistent print recovery and all-page premium independent redesign. Run consolidated mandatory framework, DB, concurrency, device and security gates only after development. Preserve previous gates, default-off flags, PR #4 and no force-push/deployment.