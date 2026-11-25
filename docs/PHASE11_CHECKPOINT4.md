# Phase 11 integrated Batch 4 checkpoint
Baseline 12553f57a37bdde476dfd15412cd8ed9adf6ecf9, existing PR #4. Phase 3 latest runs 45643454829 and 45643411045 still failed on 602753e; no new run on 0d1e0b6. Do not treat earlier main CI as candidate proof.

## Implementation and decisions
- Shared financial SQLite database v2: legacy operation rows copied transactionally; old file retained; no new pending checkout/operation if either table has pending scope. Existing legacy double-pending cases must be reconciled, no deletion or automatic send. Model tests only; actual sqflite upgrade, process death, corruption and multi-device still pending.
- Master data: categories, variants, modifier groups/options, vouchers, customers, suppliers. Scoped resource fields, search/paging, hash revision, archival/reactivation. Modifier attachment endpoint exists, no dedicated attachment editor. Voucher admin requires manage_settings and apply_discount, unlike legacy web permissions. Customer soft archive retains historical order association; no PII cached. Basic product editor from Batch 3 retained. Not complete CRUD of every historical field; revision hashes detect content changes but not ABA. Parent IDs still manually entered in master forms. Legacy web master endpoints not fully refactored.
- Variant stock: additive migration defaults product mode. Explicit default-off WEPOS_VARIANT_STOCK_ENABLED. No automatic allocation/migration of existing stock; activate only new zero-stock products without sales/PO/ledger history. Aggregate equals sum of all variant balances; scoped row locks; quantity bounds; variant revision for stale count; stock ledger retains aggregate before/after and variant before/after/revision. Shared sale/refund integrates stock movement; legacy generic adjustment and PO create reject variant-mode products, variant PO receipt not implemented. Refund uses original sale ledger, remains possible if pilot disabled. Web variant integrity report and mobile allocation/count tools. Full concurrency, historical/multi-DB, restore and migration tests pending. Stock reports still use product-level valuation; not per-variant cost.
- Searchable mobile shift/refund/product/supplier/PO/variant selectors revalidate on server. Master data screens + web inventory views added; full independent redesign of every legacy page not completed. No real provider credentials or selected provider; no new QRIS/card/transfer/split settlement. Existing web payment recording unchanged and not bank settlement.
- Restore guard additionally compares variant-mode products and immutable variant ledger rows, not proof of exclusive maintenance or full reconciliation.

## Executed evidence
PHP 8.4.24, 26 direct checks passed and 3 PHP syntax checks passed. Python 3.13.5, 100/100 cross-journal races, scope separation and retained terminal rows on reopen in a simplified SQLite model (not Flutter or Laravel). Exact Git blob IDs of local test sources:
- MasterDataRevision.php 63e587b11d89168809ebf86adec7cce6185c7524
- StockArithmetic.php 72dde15ea204e4c4aa6ae799647451b265788ac9
- check-batch4-contracts.php 80f3eb2f2aed8f8f80bc2e6bb3325568435230b4
- check-unified-journal-model.py 4975fa8114eac00a5618f8d4e8ae503f03eb891e
Five additional Laravel feature tests authored, not run. Local Composer, Flutter/Dart and PDO SQLite unavailable, no workflow dispatch action in connector. No APK, package, screenshots, benchmark or production DB tests. Previous cumulative acceptance 4/12 (33.3%), unchanged; not percent complete.

## Acceptance
Run fresh manual Phase 3 CI on correction SHA, not rerun the failed old commit. Reconcile ancestry before merge. Test all new and old suites, MySQL or actual target DB, concurrent variant sale/refund/count, legacy adjustments, restore, migration rollback, real device migration, process death, missing receipts, permission changes, stale state, actual UI and printer. Keep flags default off. No merge until gates pass.
