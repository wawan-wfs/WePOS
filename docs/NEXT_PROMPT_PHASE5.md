# WePOS Phase 5 — Large Development Batch

Start from the latest dev/phase4-recovery-and-insights checkpoint, stacked on Phase 3 commit 602753e02a74dc0e8c2649c11049d37df69811d7. Read CHANGELOG.md, docs/PHASE3_VERIFICATION.md and docs/PHASE4_VERIFICATION.md. Verify GitHub PR #2, Phase 4 PR and exact run SHAs; no invented test outcomes.

## P0 acceptance (do not skip)
1. Run manual Laravel + Mobile CI for original Phase 3, fix failures, run checkout concurrency on SQLite file DB and production-target DB, prove payment/stock/loyalty/receipt invariants including response loss, simultaneous web/mobile, shift close, inventory adjustments, cross-store order numbers, and backup/restore. Merge PR #2 only after relevant gates pass and owner approval applies.
2. Integrate Phase 4 without dropping source or force-push; verify and run full suites. Test terminal abandonment races, stale generation, config drift across workers, device SQLite restart, corrupt storage, logout/host change, ambiguous rejection, manual supervisor reconciliation, cash handling and historical receipt/refund reconciliation. Add automated offline maintenance/restore protocol and stable server identity; do not enable writes until proven.
3. Audit RBAC and per-tenant object access for all web/mobile endpoints. Resolve npm audit critical/high, Pint and Flutter analyzer baseline and verify dependency upgrades. Implement safe non-demo production setup, test backup under concurrent writes.
4. Build debug APK, exercise actual POS UI on emulator and physical device if available, archive exact logs/screenshots and backend package only if successful. No automatic deployment.

## P1 substantial development after safety gates
- Full mobile variant/modifier selection and validation, variant stock accounting, vouchers with concurrent usage cap, dine-in/table and customer flows, split tender and noncash settlement verification, shift opening/closing, idempotent refund and void; extend shared web business service and test both clients.
- Offline draft persistence separate from committed sales; durable queue with bounded backoff, server epoch and audit history, explicit operator reconciliation, encrypted local storage where appropriate. Never mark unconfirmed entries as paid.
- Modernize all web and mobile screens into a cohesive premium design, accessibility, desktop/tablet/phone layout, fast catalog/search, dashboards by store timezone, reporting and export, inventory ledger reconciliation, purchase orders and stock opname. Test snapshots/visual behavior and performance at realistic volume.
- Presensi and printer remain separate gated capabilities; test privacy, hardware and platform permissions. Preserve all working legacy features and branding.

## Handoff
Keep GitHub Actions manual-only, no deployment, no force-push. Report exact commits, PRs, run links, pass/fail/skipped counts, gate-based progress, real artifacts, unresolved bugs and decisions. Add CHANGELOG.md, verification report and NEXT_PROMPT_PHASE6.md, and interactive continue-development button. Use a substantial batch, not a version-only patch.
