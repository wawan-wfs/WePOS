SELECT i.id,i.product_id,p.name AS product_name,i.variant_id,v.name AS variant_name,
       i.quantity,i.received_quantity,
       CASE WHEN i.quantity>=1 AND i.received_quantity>=0 AND i.received_quantity<=i.quantity
            THEN i.quantity-i.received_quantity ELSE NULL END AS remaining,
       CASE WHEN p.id IS NULL OR p.deleted_at IS NOT NULL THEN 'invalid_product'
            WHEN i.variant_id IS NOT NULL AND v.id IS NULL THEN 'invalid_variant'
            WHEN i.quantity<1 OR i.received_quantity<0 OR i.received_quantity>i.quantity THEN 'invalid_quantity'
            WHEN (p.stock_mode='variant' AND i.variant_id IS NULL)
              OR (p.stock_mode='product' AND i.variant_id IS NOT NULL) THEN 'mode_mismatch'
            WHEN NOT p.is_active OR (v.id IS NOT NULL AND NOT v.is_active) THEN 'inactive'
            ELSE 'recorded' END AS evidence
FROM purchase_order_items i
JOIN purchase_orders po ON po.id=i.purchase_order_id AND po.store_id=?
LEFT JOIN products p ON p.id=i.product_id AND p.store_id=po.store_id
LEFT JOIN product_variants v ON v.id=i.variant_id AND v.product_id=p.id
WHERE po.id=?
ORDER BY i.id
LIMIT ? OFFSET ?
