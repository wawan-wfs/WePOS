# WePOS Phase 8 — verification and limitations

Date: 2026-11-25. Starting main 168f56e195aa7791f9976abc7c19b0a743c4eeff, Phase 3 602753e02a74dc0e8c2649c11049d37df69811d7, Phase 4 7380f58a20330eb83ded68a6ce1ded64a46bfbc1, Phase 5 dbb5f582243825400ea763946b4652a3d907231d. Existing PR #3 outbox fix c0b1b2acd802a373f9ac5120dc3cefd719b6074d; PR #4 runtime changes 991024ec01917aa2afcf61ae3d5845aa2eefd776 and 64d16c892557c1de58b2d7295261ff3d710ba719. Report/model gate added in later commit. PR #2 unchanged. No additional PR.

## Actual evidence
- GitHub run inventory: five prior runs, none on Phase 3/4/5 candidates. Main-only run 45427542221 and 45427567626 succeeded on 168f56e; their tests/artifacts are Phase 2, not this candidate.
- Python 3.13.5 / SQLite 3.46.1: check-transaction-guards.py, four tests passed. 25 pairs competing for numbers (50 fresh orders plus historical collision), 25 pairs competing for one voucher, 25 pairs opening one shift, one transaction rollback test. First run passed but emitted ResourceWarning; connection closure fixed, rerun passed without those warnings. Model is simplified SQLite, not Laravel or production DB.
- PHP CLI 8.4.24 php -l PASS for three exact source blobs:
  - PosWriteGuard.php f9e02068191e77f638fc75a1bf8a5626a1ab2ddb
  - migration 2026_11_25_000001_create_pos_order_sequences.php 36ed1a01bc6a22370458ee2d6acc36d0a73dc2be
  - RestoreSnapshotGuard.php 0a0aeb1cf099d8d865a9730b529fdf45f9ddbf5e
- Static inspection confirmed both outbox files originally contained the same malformed regex and duplicated tail; repaired source has one class CheckoutOutbox, one confirm method and canonical UUIDv4 pattern. Dart compilation and on-device outbox are pending.
- Five new PHP regression methods and one Flutter test authored; none executed here. No claim of full PHP lint or actual framework pass.

## Gate matrix (4/12 = 33.3%, not overall feature completion)
PASS repository and baseline verification
PASS prior Phase 2 CI and artifacts (baseline only)
PASS Phase 6 acceptance runner unit tests (prior evidence)
PASS new isolated guard model and three exact PHP lint checks
PENDING Phase 3 full CI
PENDING Phase 4 full CI
PENDING latest PR #4 full CI
PENDING Laravel actual parallel checkout, web/mobile and ledger
PENDING target DB, restore, offline outbox and devices
PENDING dependencies/security and full regression
PENDING integrated main tree acceptance
PENDING final APK/package and feature acceptance

## Important design decisions and limits
- Daily counter is shared across stores and prefixes. Existing numbers unchanged; new numbers may skip between stores. Requires migration before running latest candidate; rollback of a failed order also rolls back allocation. Global counter is a contention point; test MySQL/PostgreSQL and deadlocks under load. Any writer bypassing the shared service is not covered. Existing same-actor legacy web key still lacks payload hash; cross-actor concurrent first use still relies on unique constraint.
- Operator guard protects application shift-open path; no schema-enforced one-open-shift invariant for direct SQL/other writers and no repair of existing duplicates. No-op update on SQLite is used to obtain writer lock before reads; validate triggers/foreign keys and performance.
- Voucher reservation moves into same transaction with row lock and conditional increment; release conditional decrement. Validate all voucher/edit/cancel/refund races. Shared create now checks current operator/store and open owned shift, and locks pricing inside transaction; earlier optional lockPricing argument retained for compatibility. Full legacy web regression still required.
- Restore now checks the staged SQLite file and preserves current checkout evidence, rejects unsafe archive names and a busy/nonempty WAL. It still uses file copy and is not crash atomic; snapshot comparison does not prove order/payment/refund consistency, and cannot detect receipts already missing in both copies. Stop every worker, take verified backup, clear epoch and reconcile externally before offline restore; never enable production writes. Need complete maintenance orchestration and actual DB restore tests.
- No new full POS UI, varian checkout, noncash settlement, refunds, device outbox, dashboard redesign or other P1 features since their financial prerequisites remain unverified. The write flag remains disabled by default.
- Environment: PHP without PDO SQLite, no Composer/Flutter/Dart/gh, GitHub DNS unresolved; connector can read and write commits but not dispatch new runs. No automatic CI or deployment. Actual Laravel/Flutter, package and APK not built on new commits. PR #3 was advanced with the outbox fix; PR #4 copied identical fix and remains stacked on older Phase 4 ancestry, so reconcile ancestry by reviewed non-force merge and verify combined tree before merging.

## Next manual acceptance
Run exact Phase 3 first (not main):
    gh workflow run laravel.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f build_package=true
    gh workflow run mobile.yml --repo wawan-wfs/WePOS --ref dev/phase3-transaction-integrity -f verify_android=true
Check head SHA and logs; fix failures on existing PR. Then run same two workflows on dev/phase4-recovery-and-insights and dev/phase5-ledger-acceptance at their current heads. Do not automatically dispatch all candidates if earlier gates fail. Integrate only when all relevant checks actually pass. No production rollout.
