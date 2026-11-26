# Mobile checkout v1 — pilot (disabled by default)

Base: /api/v1. Bearer token and access_pos required. Quote/checkout also require create_order and WEPOS_MOBILE_CHECKOUT_ENABLED=true (isolated QA only). No client prices accepted.

- GET /checkout/capabilities: flags; cash_only=true, offline_finalization=false.
- GET /shift/current: own open shift, sales and transaction count.
- POST /checkout/quote: shift_id, items[{product_id,quantity}], optional customer_id, discount_amount (whole rupiah, permission apply_discount); returns quote subtotal/discount/tax/service/total. Does not reserve stock or persist.
- POST /checkout: same fields plus request_key UUID, expected_total and cash_tendered (integer rupiah). Only takeaway and simple products. Server recomputes and rejects changed total. Transaction stores order, payment, stock, and immutable receipt. Identical key + normalized payload yields historical receipt even after shift close; differing payload gives 409.
- GET /checkout/{key}: own immutable acknowledgement, even when writes disabled. A 404 is not authorization to create another order after an uncertain submission. Check current order status via web if refund/void is possible.

Example request (illustrative, not a production command):
    {"shift_id":1,"items":[{"product_id":2,"quantity":1}],"discount_amount":0,"request_key":"f0cc6a44-1273-4ae3-8caa-d92ac815b20a","expected_total":10000,"cash_tendered":20000}

Flutter stores the UUID and payload first in wepos_checkout_v1.db, scoped to origin + store + user. One unresolved checkout per scope. Same request and matching receipt only. No auto-send, no migration of legacy offline orders, no offline finalization, no automatic deployment. UI pilot only with --dart-define=WEPOS_CHECKOUT_PILOT=true; server stays disabled unless explicitly configured for QA.
