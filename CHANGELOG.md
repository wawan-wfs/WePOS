# WePOS changelog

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
