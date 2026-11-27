# Credit/archive candidate feature matrix

| Feature | Source status | Acceptance |
|---|---|---|
| POS full-credit issue, external collection/reversal/void | Implemented restricted pilot | Policy passed; Laravel pending |
| POS credit aging | Implemented separate scoped report | Framework pending |
| Partial invoice credit allocation | Goods-only exact allocation | Policy passed; DB pending |
| Arbitrary invoice adjustment | Pending | Not run |
| Historical tender | Approved exact terminal source import | Policy passed; Laravel pending |
| Full entity historical GL | Partial | Not accepted |
| Midtrans sandbox status | Real read-only adapter, disabled | Synthetic contract passed; no real API call |
| Actual payout/settlement | Pending | Not verified |
| WA2 multi-chunk archive | 1,000 records/8 MiB, Android picker | Native device not run |
| WP1/WA1 | Retained | Existing AEAD regression passed |
| Historical transaction warehouse allocation | Pending original-location evidence | Prior reconciliation policy passed |
| Printer | In-flight dedup and timeout safety | Physical printer not run |
| Master data | Existing guards retained; credit order history protected | Framework pending |
| Web and Flutter redesign | Selected finance/recovery/aging screens extended | Visual acceptance not run |
| FIFO/weighted average, inventory GL, variant policy | Retained | Standalone regression passed |
