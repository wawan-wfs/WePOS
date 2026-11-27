# WePOS Phase 5 — Verification and risk report

Date: 2026-11-24. Base: 7380f58a20330eb83ded68a6ce1ded64a46bfbc1 (Phase 4); PR #2 unchanged at 602753e02a74dc0e8c2649c11049d37df69811d7; main 168f56e195aa7791f9976abc7c19b0a743c4eeff. Phase 5 source before documentation: d8268d232ec0cdfd2ea525f36573e0e4d7f8355a.

## Evidence actually executed in local container
Python 3.13.5, SQLite 3.46.1, PHP CLI 8.4.24.
- 10/10 unittest cases in test-audit-checkout-ledger.py pass. Real temporary SQLite files with synthetic schema and injected faults: valid read-only audit, duplicate payment, wrong tenant, incorrect stock ledger, unknown stock tracking warning, refund and missing refund, missing order, malformed receipt, missing DB not created, abandoned receipt linked to sale. SHA256 of valid fixture DB unchanged after audit. These tests are not application migrations.
- 2/2 unittest cases in test-checkout-response-loss.py pass. Actual loopback TCP/HTTP RemoteDisconnected after a fixture upstream returns; upstream exception also propagates. No real Laravel server in local test.
- 16/16 previous PHP checkout resolution checks repeated. 50 duplicate checkout model races and 50 paid/abandoned model races repeated plus rollback/scope. Final local run: 16 paid, 34 abandoned; winner is nondeterministic, one terminal outcome required.
- Python py_compile passes for four new scripts. All four exact local Git blob hashes match repository files:
    audit-checkout-ledger.py e19f1daaaccffd14768add459a0a48d5c1944524
    test-audit-checkout-ledger.py 1784695f2ba66e74f85feb88441afc5fa2c4c113
    checkout_response_loss.py 506763ef3eb73d3e78ddf515b01c4e48da8b991e
    test-checkout-response-loss.py 187b08482a7fd4fc0312cc1bfaab08cf43e61c25
  Prior exact blobs rechecked: CheckoutResolution.php 877136efa02de133d60af723a90eb7ecedd5d86d, check-checkout-resolution.php 4991eb7c91369765af3d6e5673a3b98f34cba8a9, check-checkout-sqlite-model.py 0fa90da68be629946b15c1ad4fcf56d7f73b46fc.

## Gates (4/12, 33.3%, not feature completeness)
PASS baseline PR/commit status and manual trigger inspection.
PASS new ledger audit fixture suite.
PASS new loopback transport fixture suite.
PASS repeated pure PHP and SQLite model regression.
PENDING original Phase 3 full CI and merge.
PENDING Phase 4 full CI and integration.
PENDING Phase 5 Laravel full regression (including seven new feature methods).
PENDING Flutter analysis, integration and device outbox.
PENDING real Laravel HTTP concurrency, response loss and audit of actual migrated DB.
PENDING target production DB / backup restore / mixed web/mobile concurrency.
PENDING backend package and debug APK.
PENDING emulator and physical-device UX acceptance.

## Blockers and decisions
- GitHub Actions history has no runs on Phase 3/4/5. Connector exposes read/commit but not dispatch. Container has no Composer, Flutter, gh, PHP PDO SQLite driver, and GitHub DNS is unavailable. Do not mark framework tests passed. Do not merge PRs until approved gates are met.
- New shared OrderService changes are untested in Laravel. Payment after original shift close is deliberately denied, including web; supervisor policy for old unpaid orders must be designed/tested. Existing web key protection stops cross-actor disclosure but not simultaneous first use or payload change for same actor. Order numbering, variants' own stock, voucher reservation under concurrency, payment settlement and refunds after close still need investigation.
- Ledger audit is a read-only consistency diagnostic for cash-only mobile receipts; it is not an accounting certification. Historical stock tracking may be unknown; strict mode only for tracked QA fixtures. It cannot detect receipts erased from a backup without an external ledger; it cannot prove cash movement or payment gateway settlement.
- HTTP fault harness deliberately discards successful upstream response at a loopback hop. It does not simulate every TCP timing, proxy, process crash or device failure.
- Current-order status is returned on receipt lookup, not continuously refreshed, and historical receipt stays immutable. UI has no visual/device verification.
- Mobile checkout remains disabled by default. New noncash tender, variant checkout, refunds, opening/closing mobile shift, full offline selling, printer/presence, broad dashboard/UI redesign, and full source audit not completed. Preserve prior features; no claim of full parity.
- Existing npm/Pint debt not remeasured; no production deployment.

## Reproduce local diagnostic suite
From backend:
    python scripts/test-audit-checkout-ledger.py
    python scripts/test-checkout-response-loss.py
    php scripts/check-checkout-resolution.php
    python scripts/check-checkout-sqlite-model.py
Read-only audit of a consistent offline COPY (never use a live production DB):
    python scripts/audit-checkout-ledger.py COPY.sqlite --require-receipts
For tracked-only isolated CI fixtures, also pass --strict-stock. Exit 0 = no reported errors, 1 = findings/required gate missing, 2 = unreadable/incompatible database. Warnings need review. Keep reports and backups private.

## Manual acceptance
Run Phase 3 then Phase 4 on original refs before any merge; then integrate reviewed changes and run Phase 5 on exact combined tree. From GitHub UI Actions select branch and inputs, or GitHub CLI authenticated as repository owner:
    gh workflow run laravel.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f build_package=true
    gh workflow run mobile.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f verify_android=true
For later candidates substitute dev/phase4-recovery-and-insights or dev/phase5-ledger-acceptance. Check run head_sha and full logs, do not reuse historical green status. Keep workflow_dispatch only; no force-push and no deployment. If squash merge changes ancestry, restack without force on new branch and reverify exact tree.
