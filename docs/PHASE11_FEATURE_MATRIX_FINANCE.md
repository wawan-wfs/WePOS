# Phase 11 feature matrix — candidate, not acceptance
| Scope | State | Evidence |
|---|---|---|
| Internal tender double-entry | Implemented, opt-in | AccountingPolicy + transactional AccountingJournal; pure tests passed |
| Refund/void journal | Implemented, opt-in origin | Original-entry reversal, feature test pending |
| Standard cost policy | Implemented prospectively | Two-person document approval + sale/refund snapshots; feature test pending |
| Supplier credit | Partial | Document register, physical-return cap; no AP or settlement |
| Actual historical COGS/FIFO/average | Pending | No inferred history |
| General ledger/AP/AR | Partial | Internal tender only |
| Warehouse opening | Partial | Adjustment-only product ledger, digest, counted multi-location opening, mobile journal |
| Variant modifier | Implemented at group level, acceptance pending | Inheritance/subset/empty, web editor/POS and mobile draft; option-level override pending |
| Finance web/mobile | Partial | Web register, both report views |
| Offline encryption/printer | Pending | Prior journal/printer preserved |
| Full UI/UX redesign | Pending | New finance pages only |
| Local PHP policy | PASS | 40 checks; 2,000 journal reversals, 1,000 modifier subsets, 1,000 allocations |
| Laravel/Flutter/DB/Android | NOT RUN | CI deferred, SDK/dependency blockers |
