SELECT po.id,po.po_number,po.status,po.expected_date,
       s.name AS supplier_name,w.name AS warehouse_name,
       CASE WHEN po.warehouse_id IS NULL THEN 'unassigned'
            WHEN w.id IS NULL THEN 'invalid' WHEN NOT w.is_active THEN 'inactive' ELSE 'registered' END AS destination,
       (SELECT COUNT(*) FROM purchase_order_items i WHERE i.purchase_order_id=po.id) AS line_count,
       (SELECT COALESCE(SUM(CASE WHEN i.quantity>=1 AND i.received_quantity>=0 AND i.received_quantity<=i.quantity
                THEN i.quantity-i.received_quantity ELSE 0 END),0) FROM purchase_order_items i WHERE i.purchase_order_id=po.id) AS remaining_units,
       (SELECT COUNT(*) FROM purchase_order_items i WHERE i.purchase_order_id=po.id
          AND (i.quantity<1 OR i.received_quantity<0 OR i.received_quantity>i.quantity)) AS invalid_lines
FROM purchase_orders po
LEFT JOIN suppliers s ON s.id=po.supplier_id AND s.store_id=po.store_id
LEFT JOIN warehouses w ON w.id=po.warehouse_id AND w.store_id=po.store_id
WHERE po.store_id=? AND po.status IN ('pending','ordered','partial')
  AND (po.po_number LIKE ? OR COALESCE(s.name,'') LIKE ?)
ORDER BY CASE WHEN po.expected_date IS NULL THEN 1 ELSE 0 END,po.expected_date,po.id
LIMIT ? OFFSET ?
