# WePOS Phase 9 — verification

2026-11-25. Baseline ed03056eedcabfae9309117226a7fa88b813312f. Main 168f56e195aa7791f9976abc7c19b0a743c4eeff, PR #2 602753e02a74dc0e8c2649c11049d37df69811d7, PR #3 c0b1b2acd802a373f9ac5120dc3cefd719b6074d. No run on candidate refs; latest existing successful runs 45427542221 and 45427567626 on main Phase 2 only. All three PRs remain draft.

## Changes and actual evidence
- Compared Phase 4 repair against its parent: only checkout_outbox.dart and checkout_receipt_test.dart changed. Both blob IDs are identical to Phase 8 (195472d4d6978a2c01d8c64c581c85305573cc09 and 0b428041eec79ca0210d3440c1b862ae5fac5232). Created ancestry merge f158fd11d5970df1fbd1fa70b2bf3ba00feeb175 retaining the exact Phase 8 tree; PR #4 incorporates Phase 4 repair, not a main merge.
- Commit 1de9baeafce42ca7c265e2f3b383a0b14c9e03d9 implements atomic claim + order link and canonical intent hash for keyed web creation. Migration adds pos_web_request_keys without modifying legacy orders. Shared service keeps mobile receipt flow separate. Legacy keys with no fingerprint fail closed (409) rather than duplicate; operator must reconcile existing order through web. Changed payload or foreign actor/store is rejected. Keys remain global.
- PHP 8.4.24: two exact files php -l PASS and 18/18 direct contract checks PASS, verified local git hash-object against GitHub:
  WebOrderFingerprint.php 18380fb28b59680ee4f7ad6d75361d56e193b520
  check-web-order-fingerprint.php 5d6406c4e65aa04dbe48aedea277691b448735d8
  Includes SHA shape, field/numeric/modifier canonicalization, ignored untrusted price, changed financial inputs and order lines, table, line ordering, malformed amounts.
- Subsequent candidate extends restore guard to preserve web key ledger. Four new PHP framework methods authored (three web safety, one restore); not executed. No new synthetic race is presented as Laravel proof.
- Environment checked: PHP exists but PDO SQLite, Composer, Flutter, Dart and gh are unavailable; GitHub/Packagist DNS resolution absent. Connector can read/write commits and rerun existing jobs but cannot dispatch new workflow. No framework or production DB test, APK, package or deployment on candidate.

## Gate matrix
4/12 previously evidenced gates remain: baseline check, historical Phase 2 CI, prior runner suite, isolated contracts/models (including new 18 checks). Eight remaining gates: CI Phase 3, CI Phase 4, CI latest combined branch, real HTTP concurrency/ledger, target DB/restore/outbox/device, security/regression, integration to main, final builds and feature acceptance. Progress stays 33.3%; not feature completeness.

## Risks and decisions
- New keyed order requires migration and normalized request intent. Line order is significant; modifier ordering is not. PHP numeric normalization uses floating point as the existing price service does. Payload hash is versioned. Old keys without original payload cannot be reconstructed from orders safely. Replay remains conditional on an active shift under the shared service/controller; closed shift handling requires separate reconciliation. No automatic resubmission.
- Request claim uses DB transaction and original global string key namespace/default collation; real SQLite/MySQL/PostgreSQL concurrency and lock ordering are not verified. Existing unkeyed orders are unchanged. Direct writers bypassing service are not covered.
- Snapshot guard compares immutable records, not complete financial history. Restore file replacement is not crash atomic and requires all writers stopped and external reconciliation. Do not enable production checkout.
- Do not count source inspection, fixture tests or historical green runs as framework acceptance. Full POS/noncash settlement, variants, refunds, shift mobile, premium UI/UX and device acceptance remain gated. No new PR and no changes to main.

## Manual execution needed
Run both on dev/phase3-transaction-integrity, NOT main:
    gh workflow run laravel.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f build_package=true
    gh workflow run mobile.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f verify_android=true
Check actual run IDs, head SHA, logs and artifacts. Fix failing gate on same PR, then integrate branch ancestry non-force and rerun exact combined candidate. Do not dispatch all branches if Phase 3 fails. No automatic trigger.
