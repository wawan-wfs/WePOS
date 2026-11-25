SELECT p.id,p.name,p.sku,p.stock_mode,p.stock_quantity,p.is_active,
       l.id AS ledger_id,l.quantity_after AS ledger_balance,
       CASE WHEN p.stock_mode='variant' THEN
         (SELECT COALESCE(SUM(v.stock_quantity),0) FROM product_variants v WHERE v.product_id=p.id)
         ELSE NULL END AS allocated,
       CASE WHEN p.stock_quantity<0 THEN 'negative'
            WHEN p.stock_mode NOT IN ('product','variant') THEN 'unknown_mode'
            WHEN p.stock_mode='variant' AND EXISTS(SELECT 1 FROM product_variants v WHERE v.product_id=p.id AND v.stock_quantity<0) THEN 'negative_variant'
            WHEN p.stock_mode='variant' AND p.stock_quantity<>(SELECT COALESCE(SUM(v.stock_quantity),0) FROM product_variants v WHERE v.product_id=p.id) THEN 'allocation_mismatch'
            WHEN l.id IS NULL THEN 'no_ledger'
            WHEN l.quantity_before+l.quantity<>l.quantity_after THEN 'invalid_latest_move'
            WHEN l.quantity_after<>p.stock_quantity THEN 'ledger_mismatch'
            ELSE 'latest_matches' END AS evidence
FROM products p
LEFT JOIN stock_ledgers l ON l.id=(SELECT MAX(x.id) FROM stock_ledgers x WHERE x.store_id=p.store_id AND x.product_id=p.id)
WHERE p.store_id=? AND p.deleted_at IS NULL AND p.track_stock=1
  AND (p.name LIKE ? OR COALESCE(p.sku,'') LIKE ?)
ORDER BY p.name,p.id
LIMIT ? OFFSET ?
