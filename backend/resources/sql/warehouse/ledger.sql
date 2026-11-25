SELECT l.id,l.type,l.quantity,l.quantity_before,l.quantity_after,l.created_at,
       l.variant_id,v.name AS variant_name,l.variant_quantity_before,l.variant_quantity_after,l.variant_stock_revision,
       CASE WHEN l.quantity_before+l.quantity<>l.quantity_after THEN 'invalid_move'
            WHEN l.variant_id IS NOT NULL AND v.id IS NULL THEN 'invalid_variant'
            WHEN l.variant_stock_revision IS NOT NULL AND
              (l.variant_quantity_before IS NULL OR l.variant_quantity_after IS NULL OR
               l.variant_quantity_before+l.quantity<>l.variant_quantity_after) THEN 'invalid_variant_move'
            WHEN prior.id IS NOT NULL AND prior.quantity_after<>l.quantity_before THEN 'chain_gap'
            WHEN prior.id IS NULL AND l.quantity_before<>0 THEN 'unknown_opening'
            ELSE 'recorded' END AS evidence
FROM stock_ledgers l
JOIN products p ON p.id=l.product_id AND p.store_id=l.store_id
LEFT JOIN product_variants v ON v.id=l.variant_id AND v.product_id=p.id
LEFT JOIN stock_ledgers prior ON prior.id=(SELECT MAX(x.id) FROM stock_ledgers x
    WHERE x.store_id=l.store_id AND x.product_id=l.product_id AND x.id<l.id)
WHERE l.store_id=? AND l.product_id=?
ORDER BY l.id DESC
LIMIT ? OFFSET ?
