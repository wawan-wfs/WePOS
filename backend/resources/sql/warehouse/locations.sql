SELECT w.id,w.name,w.code,w.is_active,w.is_default,
       (SELECT COUNT(*) FROM purchase_orders po WHERE po.store_id=w.store_id
          AND po.warehouse_id=w.id AND po.status IN ('pending','ordered','partial')) AS open_po
FROM warehouses w
WHERE w.store_id=? AND (w.name LIKE ? OR COALESCE(w.code,'') LIKE ?)
ORDER BY w.name,w.id
LIMIT ? OFFSET ?
