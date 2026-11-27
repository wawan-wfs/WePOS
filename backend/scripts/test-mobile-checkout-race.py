#!/usr/bin/env python3
"""Concurrent HTTP acceptance on disposable local CI server, never production."""
import concurrent.futures
import json
import sys
import threading
import urllib.error
import urllib.request
import uuid
from checkout_response_loss import discard_response

if len(sys.argv) != 2 or sys.argv[1] != "http://127.0.0.1:8766":
    raise SystemExit("Only the dedicated local CI server is permitted")
origin = sys.argv[1]
token = None

def call(method, route, body=None):
    headers = {"Accept": "application/json"}
    if token:
        headers["Authorization"] = "Bearer " + token
    data = None if body is None else json.dumps(body).encode()
    if data is not None:
        headers["Content-Type"] = "application/json"
    req = urllib.request.Request(origin + "/api/v1" + route, data=data,
                                 headers=headers, method=method)
    try:
        with urllib.request.urlopen(req, timeout=30) as res:
            return res.status, json.loads(res.read() or b"null")
    except urllib.error.HTTPError as exc:
        raw = exc.read()
        try:
            result = json.loads(raw)
        except ValueError:
            result = {"non_json_error": True}
        if exc.code >= 500:
            kind = result.get('exception', 'unknown') if isinstance(result, dict) else 'unknown'
            print('HTTP server error:', exc.code, 'exception:', kind if isinstance(kind, str) and len(kind) < 160 and all(c.isalnum() or c in '\\_.' for c in kind) else 'unknown', flush=True)
        return exc.code, result

def get(route):
    code, body = call("GET", route)
    assert code == 200, (route, code)
    return body

def product():
    return next(p for p in get("/products")["data"] if p["name"] == "AAA Checkout fixture")

def shift():
    return get("/shift/current")["shift"]

def payload(quantity, key=None):
    total = quantity * 10000
    return {"request_key": key or str(uuid.uuid4()), "shift_id": shift_id, "epoch": epoch,
            "items": [{"product_id": product_id, "quantity": quantity}],
            "discount_amount": 0, "expected_total": total, "cash_tendered": total}

def race(payloads):
    barrier = threading.Barrier(len(payloads))
    def send(body):
        barrier.wait(timeout=10)
        return call("POST", "/checkout", body)
    with concurrent.futures.ThreadPoolExecutor(max_workers=len(payloads)) as pool:
        return list(pool.map(send, payloads))

status, session = call("POST", "/auth/login", {
    "email": "manager@wepos.test", "password": "password"})
assert status == 200, status
token = session["token"]
try:
    capability = get("/checkout/capabilities")
    assert capability["checkout_enabled"] is True
    epoch = capability["epoch"]
    before = product()
    before_shift = shift()
    product_id, shift_id = before["id"], before_shift["id"]
    initial = before["stock"]
    assert initial >= 4, initial

    lost = payload(1)
    code, hidden = discard_response(lambda: call('POST', '/checkout', lost))
    assert code == 200 and hidden['replayed'] is False, code
    code, replay = call('POST', '/checkout', lost)
    assert code == 200 and replay['replayed'] is True
    assert replay['receipt'] == hidden['receipt']
    assert get('/checkout/' + lost['request_key'])['receipt'] == hidden['receipt']
    assert product()['stock'] == initial - 1
    assert shift()['transactions'] == before_shift['transactions'] + 1
    print('PASS downstream HTTP disconnect after committed upstream and replay')
    # Reset baselines for remaining scenarios (not data).
    before = product()
    before_shift = shift()
    initial = before['stock']

    request = payload(1)
    responses = race([request, request])
    assert [code for code, _ in responses] == [200, 200], [code for code, _ in responses]
    a, b = [body for _, body in responses]
    assert a["receipt"] == b["receipt"]
    assert sorted([a["replayed"], b["replayed"]]) == [False, True]
    assert product()["stock"] == initial - 1
    assert shift()["transactions"] == before_shift["transactions"] + 1
    assert shift()["sales"] == before_shift["sales"] + 10000
    print("PASS duplicate concurrent checkout: one paid receipt, one stock deduction")

    uncertain = payload(1)
    barrier = threading.Barrier(2)
    def checkout():
        barrier.wait(timeout=10)
        return call("POST", "/checkout", uncertain)
    def abandon():
        barrier.wait(timeout=10)
        return call("POST", "/checkout/" + uncertain["request_key"] + "/abandon",
                    {"confirm_no_sale": True, "epoch": epoch})
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
        a, b = pool.submit(checkout), pool.submit(abandon)
        purchase, seal = a.result(), b.result()
    assert seal[0] == 200, seal[0]
    winner = seal[1]["receipt"]
    sealed = winner.get("outcome") == "abandoned"
    if sealed:
        assert purchase[0] == 409, purchase[0]
    else:
        assert purchase[0] == 200 and purchase[1]["receipt"] == winner
    assert get("/checkout/" + uncertain["request_key"])["receipt"] == winner
    sold = 1 if sealed else 2
    assert product()["stock"] == initial - sold
    assert shift()["transactions"] == before_shift["transactions"] + sold
    print("PASS concurrent checkout versus abandon: only one terminal outcome")

    remaining = initial - sold
    competing = [payload(remaining), payload(remaining)]
    responses = race(competing)
    assert sorted(code for code, _ in responses) == [200, 422], [code for code, _ in responses]
    winner, loser = [(p, r) for p, r in zip(competing, responses) if r[0] == 200][0], [(p, r) for p, r in zip(competing, responses) if r[0] == 422][0]
    assert get("/checkout/" + winner[0]["request_key"])["receipt"] == winner[1][1]["receipt"]
    assert call("GET", "/checkout/" + loser[0]["request_key"])[0] == 404
    code, replay = call("POST", "/checkout", winner[0])
    assert code == 200 and replay["replayed"] is True and replay["receipt"] == winner[1][1]["receipt"]
    assert product()["stock"] == 0
    assert shift()["transactions"] == before_shift["transactions"] + sold + 1
    assert shift()["sales"] == before_shift["sales"] + initial * 10000
    print("PASS concurrent competing orders: exactly one wins last stock")
finally:
    call("POST", "/auth/logout")
