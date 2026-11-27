# Phase 11 feature matrix — tender & stream

| Area | Implemented source | Verified acceptance / remaining |
|---|---|---|
| Mixed tender + AR | Cash, card, QRIS, transfer, original void proof | Standalone policy PASS; Laravel integration pending |
| Shift/sales/report | Origin-shift credit and posting-period projections | Full reporting parity and immutable shift snapshots pending |
| Entity GL | Posting period, source coverage, opening/movement/closing | Policy PASS; full historical entity GL pending |
| Invoice | Supplemental debit/reversal and dynamic AP principal | Policy PASS; broader adjustments pending |
| Provider payout | Production status + approved bank evidence and fee | Policy PASS; no actual provider/bank verification |
| Warehouse V2 | Receipt/return, sale/refund, variant/location replay | Policy PASS; DB source and historical migration pending |
| Archive | WA3 streaming, AES-GCM framed staging and atomic local recovery | Java legacy codec PASS; Dart/native WA3 acceptance pending |
| Printer | SQLite full attempt history, migration and paging | Native/hardware acceptance pending |
| Master data | AR archive, loyalty, supplier, category guards | Full CRUD/RBAC/concurrency acceptance pending |
| UI/UX | Targeted finance, GL, shift, recovery and insights | Full independent redesign and visual acceptance pending |
| Security/performance | Bounds, source checks, duplicate guards, transactional writes | Integrated load, fault and security acceptance pending |
| CI/CD | Manual workflows retained | Not dispatched |
