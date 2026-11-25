# Phase 4 — Verification report

Date: 2026-11-24. Phase 3 base: 602753e02a74dc0e8c2649c11049d37df69811d7. Main remains 168f56e195aa7791f9976abc7c19b0a743c4eeff. PR #2 is not approved for merge until acceptance passes. Phase 4 branch dev/phase4-recovery-and-insights is stacked on Phase 3. Do not merge Phase 4 before Phase 3 is verified and integrated.

## Actual local results
- PHP 8.4.24: lint PASS for two exact Git blobs:
  - backend/app/Services/CheckoutResolution.php: 877136efa02de133d60af723a90eb7ecedd5d86d
  - backend/scripts/check-checkout-resolution.php: 4991eb7c91369765af3d6e5673a3b98f34cba8a9
- Running the latter against the former yielded 16 PASS (valid/same/rotated epoch, eight malformed generations, canonical marker, recognition, paid/missing marker negative, hash shape).
- Python 3.13.5: backend/scripts/check-checkout-sqlite-model.py, Git blob 0fa90da68be629946b15c1ad4fcf56d7f73b46fc, PASS: 50 duplicate races, 50 paid-versus-abandoned races (11 paid / 39 abandoned observed), rollback and tenant/user scope. The script uses a **simplified model**, not Laravel's SQL implementation, no network and no production data.
- GitHub branch and PR #2 status verified before development. Phase 3 workflow runs were absent. Prior Phase 2 success is not a new test result.
- Local environment has PHP without PDO SQLite, no Composer/Flutter/gh, and GitHub DNS unavailable. Connector supports reading and commits, not workflow dispatch. No full Laravel, Dart, integration, package, APK or emulator result at this revision.
- New tests authored: 3 checkout feature methods, 5 insights feature methods, 1 backup guard feature method, 1 Flutter marker test, 1 additional concurrent HTTP scenario. Existing Phase 3 tests retained and updated for epoch. None of these new framework tests ran here.

## Verification gates: 3/10 (30%, not whole-product completion)
1. PASS baseline / branch status verified.
2. PASS exact PHP blobs linted and 16 pure checks.
3. PASS isolated SQLite model concurrency and rollback.
4. PENDING Phase 3 full manual CI and conditional merge.
5. PENDING Phase 4 Laravel feature suite and web regression.
6. PENDING Flutter analyze/unit/live HTTP and outbox device persistence.
7. PENDING actual HTTP parallel tests, web versus mobile races, target DB, restore and ledger reconciliation.
8. PENDING backend production package.
9. PENDING APK build and Android emulator.
10. PENDING physical-device checkout, visual accessibility, and deployment acceptance.

## Scope/risks
- Checkout still disabled by default, IDR cash only, simple products, takeaway. Variant/modifier and voucher data are read-only; no new tender/settlement, variant stock, refund/void, attendance or printer capability. Existing web functions preserved; premium web redesign and full source content audit remain incomplete.
- Generation is externally configured, not a cryptographic authorization token. It protects compliant clients from stale replay only when operators rotate it. It cannot prevent intentional resubmission with a new key or a malicious client. Old Phase 3 pending records without epoch can only look up receipts; supervisor reconciliation required. Existing receipts stay historical and are not live refund status.
- Restore guard is a configuration gate, not a process-wide lock. Stop all web/queue/POS workers, reconcile receipts and cash, take a current safety backup, disable writes and unset epoch in every worker, clear configuration cache, run restore offline, migrate schema and reconcile, issue a fresh epoch, restart all workers with consistent config. Never restore an old epoch or automatically replay unresolved sales. Keep production write flag false pending full acceptance.
- Reporting uses existing app-timezone Period helper (not store-specific local time); several queries are not a single consistent snapshot under concurrent writes. Label is operational data, not audited financial statements.
- The UI has not been built, visually rendered or tested on a device. The database model test does not establish actual application concurrency or stock safety on MySQL/PostgreSQL.
- Historical npm audit and Pint debt are not resolved or re-measured.

## Manual CI reproduction
Run both original Phase 3 workflows first on dev/phase3-transaction-integrity:
    gh workflow run laravel.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f build_package=true
    gh workflow run mobile.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f verify_android=true
Then run both workflows on dev/phase4-recovery-and-insights:
    gh workflow run laravel.yml --repo wawan-wfs/WePOS --ref dev/phase4-recovery-and-insights -f build_package=true
    gh workflow run mobile.yml --repo wawan-wfs/WePOS --ref dev/phase4-recovery-and-insights -f verify_android=true
Only use disposable test data. Check run SHA and full logs. Do not enable push triggers or automatic deployment. If PR #2 is squash-merged, integrate Phase 4 onto the new main using a reviewed non-force merge or clean new branch; verify resulting tree and rerun all gates before further merge.
