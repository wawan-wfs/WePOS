# WePOS Phase 6 — Large Development Batch (acceptance-first)

Continue from latest dev/phase5-ledger-acceptance, stacked on Phase 4 7380f58a20330eb83ded68a6ce1ded64a46bfbc1. Read CHANGELOG.md and docs/PHASE3_VERIFICATION.md, PHASE4_VERIFICATION.md, PHASE5_VERIFICATION.md. Verify actual workflow run head SHA and PR states before modifications. Do not accumulate more unverified financial changes.

## P0 — unblock execution
- Start manual Laravel + Mobile runs on original Phase 3 with build_package=true and verify_android=true; check all logs. Fix regression and rerun exact candidate with minimal runs. Merge PR #2 only after relevant acceptance gates actually pass and existing owner approval applies. Integrate Phase 4 and Phase 5 safely with reviewed history, no force-push; verify and rerun.
- If dispatch still unavailable, obtain owner-run workflow outputs or a complete local checkout and toolchain. Do not claim full CI, build or merge. Do not switch workflows to push/PR triggers.
- Run SQLite migrated database and target production DB concurrency; prove ledger invariants for loss of response, duplicate checkout, checkout vs abandon, last stock, web vs mobile, shift close, order numbers, voucher cap, restore and cash reconciliation. Run read-only auditor on a consistent disposable migrated DB snapshot, review findings. Improve historical audit with external append-only reconciliation evidence.
- Test mobile SQLite outbox on emulator/device with process death, failure to write, old epoch, account change, explicit operator resolution. Verify actual login and checkout UI, not just startup.
- Investigate shared service regressions: original shift closure policy, legacy idempotency hash binding, actor scoping, variant/modifier active rules, discount permissions, order number global uniqueness, existing web behavior. Run all baseline regression and address critical/high npm vulnerabilities and analyzer/Pint errors. Verify backup/restore with isolated data and no production effects.

## P1 — feature development after safety gates
Implement complete mobile POS (variant and modifier selection with stock validation, voucher reservation, dine-in, customer selection), verified payment settlement for card/transfer/QRIS and split tender, idempotent refunds, shift operations, inventory movements and reconciliation. Keep cash-only pilot until acceptance. Do not invent gateway confirmations.
Modernize all web/mobile UI/UX, responsive premium design, accessibility and real dashboards, reporting and store-local periods; offline drafts separated from committed sales, encryption and safe recovery. Preserve legacy features and branding. Test visually and profile performance with realistic data.
Separate printer and attendance acceptance. Build backend and APK only on passing checks; retain actual logs, artifacts and screenshots. No deployment.

## Handoff
Full source, exact commits/PR links, actual tests (failed/skipped too), gate-based progress, CHANGELOG, report, NEXT_PROMPT_PHASE7.md and interactive continue button. Large substantial batch, not a version bump. Keep GitHub Actions workflow_dispatch-only, no automatic deployment. Be explicit about blockers and unverified changes.
