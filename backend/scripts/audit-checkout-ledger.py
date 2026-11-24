#!/usr/bin/env python3
"""Read-only audit of WePOS cash checkout receipts on an offline SQLite copy."""
import argparse
import json
import sqlite3
from collections import Counter
from decimal import Decimal, InvalidOperation
from pathlib import Path


def money(value):
    result = Decimal(str(value)) * 100
    if not result.is_finite() or result != result.to_integral_value():
        raise ValueError('invalid money precision')
    return int(result)


def audit(path):
    result = {'receipts': 0, 'paid': 0, 'abandoned': 0, 'refunded': 0,
              'errors': [], 'warnings': []}
    def issue(row, code, warning=False):
        result['warnings' if warning else 'errors'].append({'receipt_id': row, 'code': code})

    with sqlite3.connect(Path(path).resolve(strict=True).as_uri() + '?mode=ro', uri=True) as db:
        db.row_factory = sqlite3.Row
        db.execute('PRAGMA query_only=ON')
        db.execute('BEGIN')
        if db.execute('PRAGMA quick_check').fetchone()[0] != 'ok':
            issue(None, 'database_integrity')
            return result
        for row in db.execute('SELECT * FROM mobile_checkout_receipts ORDER BY id'):
            rid = row['id']
            result['receipts'] += 1
            try:
                receipt = json.loads(row['receipt'] or 'null')
                if not isinstance(receipt, dict):
                    raise ValueError('missing receipt')
                if any(receipt.get(k) != row[k] for k in ('request_key', 'store_id', 'user_id')):
                    issue(rid, 'receipt_scope')
                if receipt.get('outcome') == 'abandoned':
                    result['abandoned'] += 1
                    if row['order_id'] is not None or 'order_id' in receipt or 'payment_status' in receipt:
                        issue(rid, 'abandoned_has_sale')
                    continue
                result['paid'] += 1
                if receipt.get('payment_status') != 'paid' or receipt.get('order_id') != row['order_id']:
                    issue(rid, 'receipt_order_link')
                order = db.execute('SELECT * FROM orders WHERE id=?', (row['order_id'],)).fetchone()
                if order is None:
                    issue(rid, 'order_missing')
                    continue
                if any(order[k] != row[k] for k in ('store_id', 'user_id')) or any(
                        receipt.get(k) != order[k] for k in ('shift_id', 'order_number')):
                    issue(rid, 'order_scope')
                total, cash, change = (money(receipt[k]) for k in ('total', 'cash_tendered', 'change'))
                if total <= 0 or cash < total or change != cash - total or (
                        total, cash, change) != tuple(money(order[k]) for k in ('total', 'paid_amount', 'change_amount')):
                    issue(rid, 'order_amount')
                payments = db.execute('SELECT * FROM payments WHERE order_id=?', (order['id'],)).fetchall()
                if len(payments) != 1 or any(p['payment_method'] != 'cash' or p['user_id'] != row['user_id'] or
                        money(p['amount']) != total or money(p['tendered_amount']) != cash for p in payments):
                    issue(rid, 'payment_mismatch')
                if order['deleted_at'] is not None:
                    issue(rid, 'order_soft_deleted')
                refunded = order['payment_status'] == 'refunded'
                if refunded:
                    result['refunded'] += 1
                    refunds = db.execute("SELECT amount FROM refunds WHERE order_id=? AND status='approved'", (order['id'],)).fetchall()
                    if sum(money(r['amount']) for r in refunds) != total or order['status'] != 'cancelled':
                        issue(rid, 'refund_mismatch')
                elif order['payment_status'] != 'paid' or order['status'] == 'cancelled':
                    issue(rid, 'current_order_status')
                items = Counter()
                for item in db.execute('SELECT product_id, quantity FROM order_items WHERE order_id=?', (order['id'],)):
                    items[item['product_id']] += item['quantity']
                if not items:
                    issue(rid, 'items_missing')
                sales, reversals = Counter(), Counter()
                for ledger in db.execute("SELECT * FROM stock_ledgers WHERE reference_type='order' AND reference_id=?", (order['id'],)):
                    pid, qty = ledger['product_id'], ledger['quantity']
                    if ledger['store_id'] != row['store_id'] or pid not in items or ledger['quantity_after'] != ledger['quantity_before'] + qty:
                        issue(rid, 'stock_ledger_scope_or_balance')
                    if ledger['type'] == 'sale':
                        if qty >= 0 or ledger['user_id'] != row['user_id']:
                            issue(rid, 'stock_sale_sign_or_actor')
                        sales[pid] -= qty
                    elif ledger['type'] == 'refund':
                        if qty <= 0:
                            issue(rid, 'stock_refund_sign')
                        reversals[pid] += qty
                for pid, qty in items.items():
                    if pid in sales and sales[pid] != qty:
                        issue(rid, 'stock_sale_quantity')
                    if pid not in sales:
                        # Current track_stock is not proof of historical configuration.
                        issue(rid, 'stock_tracking_history_unavailable', warning=True)
                if refunded and sales != reversals:
                    issue(rid, 'stock_refund_quantity')
                if not refunded and reversals:
                    issue(rid, 'unexpected_stock_refund')
            except (ValueError, TypeError, KeyError, InvalidOperation, OverflowError):
                issue(rid, 'malformed_receipt_or_amount')
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('database', help='offline SQLite copy; never the active POS database')
    parser.add_argument('--require-receipts', action='store_true')
    parser.add_argument('--strict-stock', action='store_true', help='fail on unknown historical stock tracking (tracked-only QA fixture)')
    args = parser.parse_args()
    try:
        result = audit(args.database)
    except (OSError, sqlite3.Error) as exc:
        print(json.dumps({'error': 'database_unreadable_or_schema_incompatible', 'type': type(exc).__name__}))
        return 2
    print(json.dumps(result, indent=2))
    return int(bool(result['errors'] or (args.require_receipts and not result['receipts']) or
                    (args.strict_stock and result['warnings'])))


if __name__ == '__main__':
    raise SystemExit(main())
