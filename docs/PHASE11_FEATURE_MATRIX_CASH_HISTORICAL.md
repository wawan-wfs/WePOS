# Phase 11 feature matrix — cash and history

| Requirement | Implementation | Acceptance |
|---|---|---|
| Cash deposit + AR and collection/reversal/void | Integrated pilot | Policy pass; Laravel pending |
| Mixed noncash and full shift/sales parity | Partial | Pending |
| Posting-period AR and cash report | Integrated source | Runtime pending |
| Tax/freight credit and reversal | Source-bounded pilot | Policy pass; integration pending |
| General invoice adjustments | Incomplete | Pending |
| Full historical entity GL | Source reconciliation and gap reporting | Policy pass; full GL incomplete |
| Historical warehouse sale allocation | Product-only approved replay | Policy pass; integration pending |
| Historical procurement/variant allocation | Incomplete | Pending |
| Midtrans sandbox/production read-only | Configured adapter default off | Synthetic contract only; live pending |
| Actual settlement/payout | Not verified | Pending |
| WP1/WA1/WA2 and AES-GCM | Retained; paged WA2 export | Local codec pass; native pending |
| iOS file picker | Implemented source | Build/device pending |
| Android persistent printer attempt | Implemented latest/unresolved record | Hardware pending |
| Full master data | Existing retained; further work | Pending |
| Premium independent redesign | Selected finance/recovery/report screens | Full UI/runtime pending |
| Security/performance/concurrency | Fingerprint, bounds and restore guard | Integrated DB/device tests pending |
