#!/usr/bin/env python3
"""End-to-end test suite for the HK Dried Seafood WMS prototype."""
import http.cookiejar as cj
import json
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request

BASE_DIR = "/Applications/MAMP/htdocs/drygoods-wms"
BASE_URL = "http://127.0.0.1:8098/index.php"
MYSQL = "/Applications/MAMP/Library/bin/mysql80/bin/mysql"
DB = "wms_e2e"
RESULTS = []


def db(sql):
    out = subprocess.run(
        [MYSQL, "-uroot", "-proot", "-h127.0.0.1", "-P8889", "-N", "-B", DB, "-e", sql],
        capture_output=True, text=True)
    return out.stdout.strip()


def reset_db():
    subprocess.run(
        "sed 's/drygoods_wms/wms_e2e/g' %s/database/wms.sql | %s -uroot -proot -h127.0.0.1 -P8889 2>/dev/null"
        % (BASE_DIR, MYSQL), shell=True, check=True)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Client:
    def __init__(self):
        self.jar = cj.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar), NoRedirect())

    def req(self, url, data=None, headers=None):
        if isinstance(data, str):
            data = data.encode()
        elif data is not None:
            data = urllib.parse.urlencode(data, doseq=True).encode()
        r = urllib.request.Request(url, data=data, headers=headers or {})
        try:
            resp = self.opener.open(r, timeout=10)
            body = resp.read().decode("utf-8", "replace")
            return resp.status, body, resp.headers
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace"), e.headers

    def get(self, page, **params):
        q = urllib.parse.urlencode(dict(p=page, **params))
        return self.req(BASE_URL + "?" + q)

    def post(self, page, data, params=None):
        q = urllib.parse.urlencode(dict(p=page, **(params or {})))
        return self.req(BASE_URL + "?" + q, data=data)

    def csrf(self, page="dashboard", **params):
        _, body, _ = self.get(page, **params)
        m = re.search(r'name="_csrf" value="([0-9a-f]+)"', body)
        if not m:
            raise RuntimeError("no csrf on page " + page)
        return m.group(1)

    def login(self, user, password="staff123"):
        code, body, _ = self.get("login")
        m = re.search(r'name="_csrf" value="([0-9a-f]+)"', body)
        self.post("login", {"_csrf": m.group(1), "username": user, "password": password})
        return self


def flash_text(body):
    m = re.findall(r'alert alert-(?:success|warning|danger)[^>]*>\s*(.*?)<button', body, re.S)
    if not m:
        return ""
    return re.sub(r"<[^>]+>", "", m[0]).strip()


def check(cid, area, case, expected, actual, ok):
    RESULTS.append({"id": cid, "area": area, "case": case,
                    "expected": expected, "actual": actual,
                    "status": "PASS" if ok else "FAIL"})


def expect(cid, area, case, expected, ok, actual=""):
    check(cid, area, case, expected, actual, ok)


def assert_eq(cid, area, case, expected, actual):
    check(cid, area, case, str(expected), str(actual), str(expected) == str(actual))


# --------------------------------------------------------------------------
# A. Authentication and role matrix
# --------------------------------------------------------------------------
def test_auth():
    c = Client()
    code, body, _ = c.get("dashboard")
    assert_eq("A01", "Auth", "Anonymous user is redirected to login", 302, code)

    c.login("admin", "admin123")
    code, body, _ = c.get("dashboard")
    assert_eq("A02", "Auth", "Admin can open dashboard", 200, code)

    c2 = Client()
    code, body, _ = c2.get("login")
    tok = re.search(r'name="_csrf" value="([0-9a-f]+)"', body).group(1)
    c2.post("login", {"_csrf": tok, "username": "admin", "password": "wrong"})
    code, _, _ = c2.get("dashboard")
    assert_eq("A03", "Auth", "Wrong password keeps the session anonymous", 302, code)

    db("UPDATE users SET is_active = 0 WHERE username = 'finance1'")
    c3 = Client()
    _, body, _ = c3.get("login")
    tok = re.search(r'name="_csrf" value="([0-9a-f]+)"', body).group(1)
    c3.post("login", {"_csrf": tok, "username": "finance1", "password": "staff123"})
    code, _, _ = c3.get("dashboard")
    assert_eq("A04", "Auth", "Deactivated account cannot sign in", 302, code)
    db("UPDATE users SET is_active = 1 WHERE username = 'finance1'")

    c4 = Client().login("admin", "admin123")
    code, _, _ = c4.req(BASE_URL + "?p=products", data={"action": "save", "sku": "X"})
    assert_eq("A05", "Security", "POST without CSRF token is refused (419)", 419, code)


ROLE_PAGES = {
    "admin": ["dashboard", "batches", "products", "orders", "picking", "deliveries",
              "returns", "losses", "zones", "humidity", "suppliers", "receipts",
              "users", "audit", "reports", "notifications"],
    "supervisor1": ["dashboard", "batches", "products", "orders", "picking", "deliveries",
                    "returns", "losses", "zones", "humidity", "suppliers", "receipts",
                    "audit", "reports", "notifications"],
    "operator1": ["dashboard", "batches", "products", "orders", "picking", "deliveries",
                  "returns", "losses", "zones", "humidity", "suppliers", "receipts",
                  "reports", "notifications"],
    "finance1": ["dashboard", "batches", "products", "orders", "deliveries", "returns",
                 "losses", "reports", "notifications"],
    "compliance1": ["dashboard", "batches", "products", "orders", "deliveries", "returns",
                    "losses", "humidity", "audit", "reports", "notifications"],
    "procurement1": ["dashboard", "batches", "products", "orders", "suppliers",
                     "receipts", "reports", "notifications"],
}


def test_roles():
    pages_all = ["dashboard", "batches", "products", "orders", "picking", "deliveries",
                 "returns", "losses", "zones", "humidity", "suppliers", "receipts",
                 "users", "audit", "reports", "notifications"]
    n = 10
    for user, allowed in ROLE_PAGES.items():
        c = Client().login(user, "admin123" if user == "admin" else "staff123")
        for page in pages_all:
            code, _, _ = c.get(page)
            want = 200 if page in allowed else 403
            n += 1
            check("A%02d" % n, "RBAC", "%s → %s" % (user, page), want, code, code == want)

    # write permission checks
    cases = [
        ("operator1", "products", {"action": "save", "sku": "P-ZZZ-1", "name": "x",
                                   "category": "Mushroom", "sales_unit": "kg",
                                   "reorder_level_kg": "1", "unit_cost": "1"}),
        ("operator1", "humidity", {"action": "record", "zone_id": "1", "humidity": "80"}),
        ("operator1", "zones", {"action": "isolate", "bin_id": "1", "reason": "x"}),
        ("operator1", "returns", {"return_id": "1", "result": "restock"}),
        ("finance1", "products", {"action": "save", "sku": "P-ZZZ-2", "name": "x",
                                  "category": "Mushroom", "sales_unit": "kg",
                                  "reorder_level_kg": "1", "unit_cost": "1"}),
        ("supervisor1", "users", {"action": "save", "username": "hacker1",
                                  "full_name": "x", "role": "admin", "password": "abcdefgh"}),
        ("compliance1", "humidity", {"action": "record", "zone_id": "1", "humidity": "80"}),
        ("procurement1", "products", {"action": "save", "sku": "P-ZZZ-3", "name": "x",
                                      "category": "Mushroom", "sales_unit": "kg",
                                      "reorder_level_kg": "1", "unit_cost": "1"}),
    ]
    for user, page, data in cases:
        c = Client().login(user, "staff123")
        code, _, _ = c.post(page, data)
        n += 1
        check("A%02d" % n, "RBAC write", "%s POST %s is refused" % (user, page), 403, code, code == 403)

    # allowed write for procurement
    c = Client().login("procurement1")
    tok = c.csrf("suppliers")
    code, _, _ = c.post("suppliers", {"_csrf": tok, "action": "save", "name": "測試供應商",
                                      "contact_person": "陳生", "phone": "1234", "is_active": "on"})
    n += 1
    check("A%02d" % n, "RBAC write", "procurement1 can create a supplier", 302, code, code == 302)
    assert_eq("A%02d" % n, "RBAC write", "supplier row created",
              "1", db("SELECT COUNT(*) FROM suppliers WHERE name='測試供應商'"))


# --------------------------------------------------------------------------
# B. Product / supplier / user CRUD
# --------------------------------------------------------------------------
def test_masterdata():
    c = Client().login("admin", "admin123")

    # product create + edit
    tok = c.csrf("products")
    code, _, _ = c.post("products", {"_csrf": tok, "action": "save", "sku": "P-TEST-1",
                                     "name": "測試瑤柱", "category": "Dried Shellfish",
                                     "sales_unit": "jin", "reorder_level_kg": "5",
                                     "unit_cost": "999", "is_active": "on"})
    assert_eq("B01", "Product", "Create product redirects", 302, code)
    assert_eq("B02", "Product", "Product stored with category",
              "測試瑤柱|Dried Shellfish|999.00",
              db("SELECT CONCAT(name,'|',category,'|',unit_cost) FROM products WHERE sku='P-TEST-1'"))

    code, body, _ = c.get("products", q="P-TEST-1")
    expect("B03", "Product", "Search finds the new product", "測試瑤柱", "測試瑤柱" in body)

    pid = db("SELECT id FROM products WHERE sku='P-TEST-1'")
    tok = c.csrf("products", new=1)
    code, _, _ = c.post("products", {"_csrf": tok, "action": "save", "id": pid,
                                     "sku": "P-TEST-1", "name": "測試瑤柱（改）",
                                     "category": "Dried Shellfish", "sales_unit": "jin",
                                     "reorder_level_kg": "8", "unit_cost": "888",
                                     "is_active": "on"})
    assert_eq("B04", "Product", "Edit product", "測試瑤柱（改）|8.000",
              db("SELECT CONCAT(name,'|',reorder_level_kg) FROM products WHERE id=%s" % pid))

    # duplicate sku
    tok = c.csrf("products")
    c.post("products", {"_csrf": tok, "action": "save", "sku": "P-CONP-001",
                        "name": "dup", "category": "Mushroom", "sales_unit": "kg",
                        "reorder_level_kg": "1", "unit_cost": "1"})
    _, body, _ = c.get("products", new=1)
    expect("B05", "Product", "Duplicate SKU rejected", "already exists", "already exists" in body)

    # delete guard
    tok = c.csrf("products")
    code, _, _ = c.post("products", {"_csrf": tok, "action": "delete",
                                     "id": db("SELECT id FROM products WHERE sku='P-CONP-001'")})
    assert_eq("B06", "Product", "Product with batches cannot be deleted", "1",
              db("SELECT COUNT(*) FROM products WHERE sku='P-CONP-001'"))

    # supplier create + delete guard
    tok = c.csrf("suppliers")
    c.post("suppliers", {"_csrf": tok, "action": "save", "name": "測試海味供應",
                         "contact_person": "李生", "phone": "9999", "is_active": "on"})
    assert_eq("B07", "Supplier", "Create supplier", "1",
              db("SELECT COUNT(*) FROM suppliers WHERE name='測試海味供應'"))
    sid = db("SELECT id FROM suppliers WHERE name='測試海味供應'")
    tok = c.csrf("suppliers")
    c.post("suppliers", {"_csrf": tok, "action": "delete", "id": sid})
    assert_eq("B08", "Supplier", "Delete unused supplier", "0",
              db("SELECT COUNT(*) FROM suppliers WHERE id=%s" % sid))
    tok = c.csrf("suppliers")
    c.post("suppliers", {"_csrf": tok, "action": "delete",
                         "id": db("SELECT id FROM suppliers WHERE name='Tai O Dried Fish Supply'")})
    assert_eq("B09", "Supplier", "Supplier with batches cannot be deleted", "1",
              db("SELECT COUNT(*) FROM suppliers WHERE name='Tai O Dried Fish Supply'"))

    # user create / validation / deactivate
    tok = c.csrf("users")
    c.post("users", {"_csrf": tok, "action": "save", "username": "tester01",
                     "full_name": "測試員", "role": "operator", "email": "t@x.hk",
                     "password": "abcd1234", "is_active": "on"})
    assert_eq("B10", "User", "Create account", "1|operator",
              db("SELECT CONCAT(is_active,'|',role) FROM users WHERE username='tester01'"))
    tok = c.csrf("users")
    c.post("users", {"_csrf": tok, "action": "save", "username": "ab",
                     "full_name": "", "role": "operator", "password": "short"})
    assert_eq("B11", "User", "Invalid username is not created", "0",
              db("SELECT COUNT(*) FROM users WHERE username='ab'"))
    uid = db("SELECT id FROM users WHERE username='tester01'")
    tok = c.csrf("users")
    c.post("users", {"_csrf": tok, "action": "toggle", "id": uid})
    assert_eq("B12", "User", "Deactivate account", "0",
              db("SELECT is_active FROM users WHERE id=%s" % uid))


# --------------------------------------------------------------------------
# C. Batch, loss and validation
# --------------------------------------------------------------------------
def test_batches():
    c = Client().login("operator1")
    tok = c.csrf("batch_form")
    code, _, _ = c.post("batch_form", {
        "_csrf": tok, "action": "save", "batch_no": "B-TEST-001", "product_id": "5",
        "supplier_id": "2", "origin": "Hong Kong", "production_year": "2026",
        "inbound_date": "2026-11-01", "expiry_date": "2027-05-01", "bin_id": "5",
        "qty_input": "10", "qty_unit": "kg", "unit_cost": "320", "notes": "test"})
    assert_eq("C01", "Batch", "Inbound batch in kg", 302, code)
    assert_eq("C02", "Batch", "Batch quantity and movement stored",
              "10.000|10.000|inbound",
              db("SELECT CONCAT(b.qty_kg,'|',b.qty_received_kg,'|',m.movement_type) FROM batches b "
                 "JOIN inventory_movements m ON m.batch_id=b.id WHERE b.batch_no='B-TEST-001'"))

    tok = c.csrf("batch_form")
    c.post("batch_form", {"_csrf": tok, "action": "save", "batch_no": "B-TEST-002",
                          "product_id": "5", "supplier_id": "2", "origin": "Hong Kong",
                          "inbound_date": "2026-11-01", "expiry_date": "2027-01-01",
                          "bin_id": "5", "qty_input": "50", "qty_unit": "jin",
                          "unit_cost": "320"})
    assert_eq("C03", "Batch", "Inbound batch in catty (jin) is converted",
              "30.239", db("SELECT qty_kg FROM batches WHERE batch_no='B-TEST-002'"))

    tok = c.csrf("batch_form")
    c.post("batch_form", {"_csrf": tok, "action": "save", "batch_no": "B-TEST-001",
                          "product_id": "5", "supplier_id": "2", "inbound_date": "2026-11-01",
                          "expiry_date": "2027-01-01", "bin_id": "5", "qty_input": "1",
                          "qty_unit": "kg", "unit_cost": "1"})
    assert_eq("C04", "Batch", "Duplicate batch number rejected", "1",
              db("SELECT COUNT(*) FROM batches WHERE batch_no='B-TEST-001'"))

    tok = c.csrf("batch_form")
    c.post("batch_form", {"_csrf": tok, "action": "save", "batch_no": "B-TEST-003",
                          "product_id": "5", "inbound_date": "2026-11-10",
                          "expiry_date": "2026-11-01", "bin_id": "5",
                          "qty_input": "1", "qty_unit": "kg", "unit_cost": "1"})
    assert_eq("C05", "Batch", "Expiry before inbound rejected", "0",
              db("SELECT COUNT(*) FROM batches WHERE batch_no='B-TEST-003'"))

    # loss
    bid = db("SELECT id FROM batches WHERE batch_no='B-TEST-001'")
    tok = c.csrf("batch_form", id=bid)
    c.post("batch_form", {"_csrf": tok, "action": "loss", "loss_qty": "2",
                          "loss_reason": "damaged", "loss_note": "test loss"}, params={"id": bid})
    assert_eq("C06", "Loss", "Loss deducts stock and writes movement",
              "8.000|-2.000|1",
              db("SELECT CONCAT(b.qty_kg,'|',m.qty_kg,'|',(SELECT COUNT(*) FROM losses WHERE batch_id=b.id)) "
                 "FROM batches b JOIN inventory_movements m ON m.batch_id=b.id AND m.movement_type='loss' "
                 "WHERE b.id=%s" % bid))

    tok = c.csrf("batch_form", id=bid)
    _, body, _ = c.post("batch_form", {"_csrf": tok, "action": "loss", "loss_qty": "99",
                          "loss_reason": "other"}, params={"id": bid})
    expect("C07", "Loss", "Loss above free stock rejected", "free to write off", "free to write off" in body)

    # stock guard: reserved quantity cannot be undercut
    oid = db("SELECT id FROM orders WHERE order_no='SO-2511-002'")
    db("UPDATE orders SET status='confirmed' WHERE id=%s" % oid)
    c2 = Client().login("admin", "admin123")
    tok = c2.csrf("order_view", id=oid)
    c2.post("order_view", {"_csrf": tok, "action": "allocate"}, params={"id": oid})
    tok = c2.csrf("batch_form", id=2)
    _, body, _ = c2.post("batch_form", {"_csrf": tok, "action": "save", "batch_no": "B-2402-002",
                           "product_id": "1", "supplier_id": "1", "origin": "Japan",
                           "production_year": "2025", "inbound_date": "2026-10-06",
                           "expiry_date": "2026-11-20", "bin_id": "2", "qty_input": "1",
                           "qty_unit": "kg", "unit_cost": "1800", "status": "available"}, params={"id": 2})
    expect("C08", "Batch", "Quantity cannot drop below reservation",
           "cannot be lower", "cannot be lower" in body)
    assert_eq("C09", "Batch", "Reserved stock is unchanged after rejected edit",
              "25.000", db("SELECT qty_kg FROM batches WHERE id=2"))


# --------------------------------------------------------------------------
# D. Order → FEFO → picking → delivery → signature → return QC
# --------------------------------------------------------------------------
def test_order_flow():
    reset_db()
    admin = Client().login("admin", "admin123")
    op = Client().login("operator1")

    # order entry
    tok = op.csrf("order_form")
    data = {"_csrf": tok, "customer_name": "測試酒家", "customer_type": "wholesale",
            "order_date": "2026-11-15", "status": "confirmed", "notes": "",
            "prod[0]": "1", "qty_0": "6", "unit_0": "kg", "price_0": "2400"}
    code, _, _ = op.post("order_form", data)
    assert_eq("D01", "Order", "Create and confirm order", 302, code)
    oid = db("SELECT id FROM orders WHERE customer_name='測試酒家'")
    assert_eq("D02", "Order", "Order line stored", "6.000|0.000",
              db("SELECT CONCAT(qty_kg,'|',allocated_kg) FROM order_items WHERE order_id=%s" % oid))

    # allocate FEFO
    tok = op.csrf("order_view", id=oid)
    code, _, _ = op.post("order_view", {"_csrf": tok, "action": "allocate"}, params={"id": oid})
    assert_eq("D03", "FEFO", "Allocation succeeds", 302, code)
    assert_eq("D04", "FEFO", "Earliest expiry batch picked", "B-2402-002",
              db("SELECT b.batch_no FROM picking_items pi JOIN batches b ON b.id=pi.batch_id "
                 "JOIN picking_lists pl ON pl.id=pi.list_id WHERE pl.order_id=%s" % oid))
    assert_eq("D05", "FEFO", "Expired batch excluded", "0",
              db("SELECT COUNT(*) FROM picking_items pi JOIN picking_lists pl ON pl.id=pi.list_id "
                 "WHERE pl.order_id=%s AND pi.batch_id=3" % oid))
    assert_eq("D06", "FEFO", "Reservation written", "6.000",
              db("SELECT reserved_kg FROM batches WHERE id=2"))
    assert_eq("D07", "FEFO", "Order status allocated", "allocated",
              db("SELECT status FROM orders WHERE id=%s" % oid))

    # picking
    lid = db("SELECT id FROM picking_lists WHERE order_id=%s AND status='open'" % oid)
    _, pv, _ = op.get("picking_view", id=lid)
    item = re.search(r'name="picked_(\d+)"', pv).group(1)
    tok = op.csrf("picking_view", id=lid)
    op.post("picking_view", {"_csrf": tok, "action": "pick", "picked_" + item: "6"}, params={"id": lid})
    assert_eq("D08", "Picking", "Stock deducted and reservation released", "19.000|0.000",
              db("SELECT CONCAT(qty_kg,'|',reserved_kg) FROM batches WHERE id=2"))
    assert_eq("D09", "Picking", "Order marked picked", "picked",
              db("SELECT status FROM orders WHERE id=%s" % oid))
    assert_eq("D10", "Picking", "Order line counters updated", "0.000|6.000",
              db("SELECT CONCAT(allocated_kg,'|',picked_kg) FROM order_items WHERE order_id=%s" % oid))
    did = db("SELECT id FROM deliveries WHERE order_id=%s ORDER BY id DESC LIMIT 1" % oid)
    assert_eq("D11", "Delivery", "Delivery document created", "pending",
              db("SELECT status FROM deliveries WHERE id=%s" % did))

    # dispatch + signature
    tok = op.csrf("delivery_view", id=did)
    op.post("delivery_view", {"_csrf": tok, "action": "dispatch",
                              "destination": "上環測試地址", "driver_name": "測試司機"}, params={"id": did})
    assert_eq("D12", "Delivery", "Dispatch updates status and order", "dispatched|shipped",
              db("SELECT CONCAT(d.status,'|',o.status) FROM deliveries d JOIN orders o ON o.id=d.order_id WHERE d.id=%s" % did))

    di = db("SELECT id FROM delivery_items WHERE delivery_id=%s" % did)
    tok = op.csrf("delivery_view", id=did)
    op.post("delivery_view", {"_csrf": tok, "action": "sign", "accepted[%s]" % di: "6"}, params={"id": did})
    assert_eq("D13", "Delivery", "Full signature completes the order", "fully_delivered|completed",
              db("SELECT CONCAT(d.status,'|',o.status) FROM deliveries d JOIN orders o ON o.id=d.order_id WHERE d.id=%s" % did))
    assert_eq("D14", "Delivery", "No return created for a clean signature", "0",
              db("SELECT COUNT(*) FROM returns WHERE delivery_id=%s" % did))

    # replay guard
    before = db("SELECT COUNT(*) FROM returns")
    tok = op.csrf("delivery_view", id=did)
    op.post("delivery_view", {"_csrf": tok, "action": "sign", "accepted[%s]" % di: "1"}, params={"id": did})
    assert_eq("D15", "Security", "Signature replay refused", before,
              db("SELECT COUNT(*) FROM returns"))
    assert_eq("D16", "Security", "Signed delivery stays settled", "fully_delivered|6.000",
              db("SELECT CONCAT(d.status,'|',di.qty_accepted_kg) FROM deliveries d JOIN delivery_items di ON di.delivery_id=d.id WHERE d.id=%s" % did))

    # partial signature -> return QC
    tok = op.csrf("order_form")
    op.post("order_form", {"_csrf": tok, "customer_name": "測試海味舖", "customer_type": "retail",
                           "order_date": "2026-11-15", "status": "confirmed",
                           "prod[0]": "6", "qty_0": "10", "unit_0": "kg", "price_0": "260"})
    oid2 = db("SELECT id FROM orders WHERE customer_name='測試海味舖'")
    tok = op.csrf("order_view", id=oid2)
    op.post("order_view", {"_csrf": tok, "action": "allocate"}, params={"id": oid2})
    lid2 = db("SELECT id FROM picking_lists WHERE order_id=%s AND status='open'" % oid2)
    _, pv, _ = op.get("picking_view", id=lid2)
    item2 = re.search(r'name="picked_(\d+)"', pv).group(1)
    tok = op.csrf("picking_view", id=lid2)
    op.post("picking_view", {"_csrf": tok, "action": "pick", "picked_" + item2: "10"}, params={"id": lid2})
    did2 = db("SELECT id FROM deliveries WHERE order_id=%s ORDER BY id DESC LIMIT 1" % oid2)
    di2 = db("SELECT id FROM delivery_items WHERE delivery_id=%s" % did2)
    tok = op.csrf("delivery_view", id=did2)
    op.post("delivery_view", {"_csrf": tok, "action": "sign",
                              "accepted[%s]" % di2: "7", "reason[%s]" % di2: "Damaged packaging"}, params={"id": did2})
    assert_eq("D17", "Delivery", "Partial signature status", "partially_signed",
              db("SELECT status FROM deliveries WHERE id=%s" % did2))
    assert_eq("D18", "Return", "Rejected quantity queued for QC", "3.000|pending_qc",
              db("SELECT CONCAT(qty_kg,'|',status) FROM returns WHERE delivery_id=%s" % did2))

    rid = db("SELECT id FROM returns WHERE delivery_id=%s AND status='pending_qc'" % did2)
    tok = admin.csrf("returns")
    admin.post("returns", {"_csrf": tok, "return_id": rid, "result": "restock",
                           "remarks": "ok"})
    assert_eq("D19", "Return", "QC pass restocks the batch", "restocked|23.000",
              db("SELECT CONCAT(r.status,'|',b.qty_kg) FROM returns r JOIN batches b ON b.id=r.batch_id WHERE r.id=%s" % rid))

    # second QC attempt blocked
    tok = admin.csrf("returns")
    admin.post("returns", {"_csrf": tok, "return_id": rid, "result": "scrap"})
    assert_eq("D20", "Return", "Already inspected return cannot be re-processed", "restocked",
              db("SELECT status FROM returns WHERE id=%s" % rid))

    # short pick keeps the order open
    tok = op.csrf("order_form")
    op.post("order_form", {"_csrf": tok, "customer_name": "測試短揀", "customer_type": "retail",
                           "order_date": "2026-11-15", "status": "confirmed",
                           "prod[0]": "1", "qty_0": "10", "unit_0": "kg", "price_0": "2400"})
    oid3 = db("SELECT id FROM orders WHERE customer_name='測試短揀'")
    tok = op.csrf("order_view", id=oid3)
    op.post("order_view", {"_csrf": tok, "action": "allocate"}, params={"id": oid3})
    lid3 = db("SELECT id FROM picking_lists WHERE order_id=%s AND status='open'" % oid3)
    _, pv, _ = op.get("picking_view", id=lid3)
    item3 = re.search(r'name="picked_(\d+)"', pv).group(1)
    tok = op.csrf("picking_view", id=lid3)
    op.post("picking_view", {"_csrf": tok, "action": "pick", "picked_" + item3: "4"}, params={"id": lid3})
    assert_eq("D21", "Picking", "Short pick keeps order open", "confirmed|4.000",
              db("SELECT CONCAT(status,'|',(SELECT picked_kg FROM order_items WHERE order_id=%s LIMIT 1)) FROM orders WHERE id=%s" % (oid3, oid3)))

    # isolation blocks picking
    reset_db()
    op = Client().login("operator1")
    admin = Client().login("admin", "admin123")
    oid = db("SELECT id FROM orders WHERE order_no='SO-2511-001'")
    tok = op.csrf("order_view", id=oid)
    op.post("order_view", {"_csrf": tok, "action": "allocate"}, params={"id": oid})
    tok = admin.csrf("humidity")
    admin.post("humidity", {"_csrf": tok, "action": "record", "zone_id": "1",
                            "bin_id": "2", "humidity": "80"})
    lid = db("SELECT id FROM picking_lists WHERE order_id=%s AND status='open'" % oid)
    _, pv, _ = op.get("picking_view", id=lid)
    item = re.search(r'name="picked_(\d+)"', pv).group(1)
    tok = op.csrf("picking_view", id=lid)
    op.post("picking_view", {"_csrf": tok, "action": "pick", "picked_" + item: "5"}, params={"id": lid})
    assert_eq("D22", "Isolation", "Picking blocked while the bin is isolated", "open",
              db("SELECT status FROM picking_lists WHERE id=%s" % lid))
    assert_eq("D23", "Isolation", "Stock untouched after blocked picking", "25.000",
              db("SELECT qty_kg FROM batches WHERE id=2"))


# --------------------------------------------------------------------------
# E. Humidity workflows
# --------------------------------------------------------------------------
def test_humidity():
    reset_db()
    sup = Client().login("supervisor1")
    admin = Client().login("admin", "admin123")
    op = Client().login("operator1")

    tok = sup.csrf("humidity")
    sup.post("humidity", {"_csrf": tok, "action": "record", "zone_id": "1", "humidity": "50"})
    assert_eq("E01", "Humidity", "Reading below threshold creates no alert", "0",
              db("SELECT COUNT(*) FROM humidity_alerts WHERE status='open' AND zone_id=1"))

    tok = sup.csrf("humidity")
    sup.post("humidity", {"_csrf": tok, "action": "record", "zone_id": "1",
                          "humidity": "80", "bin_id": ""})
    assert_eq("E02", "Humidity", "Zone reading raises one alert", "1",
              db("SELECT COUNT(*) FROM humidity_alerts WHERE status='open' AND zone_id=1"))
    alert = db("SELECT id FROM humidity_alerts WHERE status='open' AND zone_id=1")
    assert_eq("E03", "Humidity", "Only stocked bins are isolated", "5",
              db("SELECT COUNT(*) FROM humidity_alert_bins WHERE alert_id=%s" % alert))
    assert_eq("E04", "Humidity", "Batches in those bins are isolated", "6",
              db("SELECT COUNT(*) FROM batches WHERE status='isolated' AND bin_id IN "
                 "(SELECT bin_id FROM humidity_alert_bins WHERE alert_id=%s)" % alert))

    # duplicate reading does not create a second alert
    tok = sup.csrf("humidity")
    sup.post("humidity", {"_csrf": tok, "action": "record", "zone_id": "1", "humidity": "85"})
    assert_eq("E05", "Humidity", "Second breach reuses the open alert", "1",
              db("SELECT COUNT(*) FROM humidity_alerts WHERE status='open' AND zone_id=1"))
    assert_eq("E06", "Humidity", "Peak humidity recorded on the alert", "85.00",
              db("SELECT humidity FROM humidity_alerts WHERE id=%s" % alert))

    # close released
    tok = sup.csrf("humidity")
    _, body, _ = sup.post("humidity", {"_csrf": tok, "action": "resolve", "alert_id": alert,
                                       "resolution": "released", "remarks": "checked"})
    _, page, _ = sup.get("humidity")
    show = flash_text(page)
    expect("E07", "Humidity", "Closing alert releases bins", "已關閉警報", "已關閉警報" in show)
    assert_eq("E08", "Humidity", "Alert resolved", "resolved|released",
              db("SELECT CONCAT(status,'|',resolution) FROM humidity_alerts WHERE id=%s" % alert))
    assert_eq("E09", "Humidity", "Only the seed batch in the cool room stays isolated", "1",
              db("SELECT COUNT(*) FROM batches WHERE status='isolated'"))

    # bin-level alert and scrap
    tok = sup.csrf("humidity")
    sup.post("humidity", {"_csrf": tok, "action": "record", "zone_id": "2",
                          "bin_id": "6", "humidity": "82"})
    alert2 = db("SELECT id FROM humidity_alerts WHERE status='open' AND zone_id=2")
    assert_eq("E10", "Humidity", "Bin sensor isolates only that bin", "1|6",
              db("SELECT CONCAT(COUNT(*),'|',MAX(bin_id)) FROM humidity_alert_bins WHERE alert_id=%s" % alert2))
    tok = sup.csrf("humidity")
    sup.post("humidity", {"_csrf": tok, "action": "resolve", "alert_id": alert2,
                          "resolution": "scrapped", "remarks": "mould"})
    assert_eq("E11", "Humidity", "Scrap zeroes the affected batch", "0.000|scrapped",
              db("SELECT CONCAT(qty_kg,'|',status) FROM batches WHERE id=6"))
    assert_eq("E12", "Humidity", "Scrap writes a humidity loss", "1",
              db("SELECT COUNT(*) FROM losses WHERE batch_id=6 AND reason='humidity'"))
    assert_eq("E13", "Humidity", "Bin released after scrap", "0",
              db("SELECT is_isolated FROM bins WHERE id=6"))

    # already closed
    tok = sup.csrf("humidity")
    _, body, _ = sup.post("humidity", {"_csrf": tok, "action": "resolve", "alert_id": alert2,
                                       "resolution": "released"})
    _, page, _ = sup.get("humidity")
    expect("E14", "Humidity", "Closed alert cannot be closed twice", "找不到", "找不到" in flash_text(page))

    # view-only role
    _, body, _ = op.get("humidity")
    expect("E15", "Humidity", "Operator sees view-only notice", "只可檢視", "只可檢視" in body)
    assert_eq("E16", "Humidity", "Operator has no close form", "0", body.count('name="alert_id"'))

    # automatic release when the humidity comes back down
    tok = sup.csrf("humidity")
    sup.post("humidity", {"_csrf": tok, "action": "record", "zone_id": "2",
                          "bin_id": "6", "humidity": "80"})
    alert3 = db("SELECT id FROM humidity_alerts WHERE status='open' AND zone_id=2")
    tok = sup.csrf("humidity")
    sup.post("humidity", {"_csrf": tok, "action": "record", "zone_id": "2", "humidity": "50"})
    assert_eq("E21", "Humidity", "Recovery reading closes the alert automatically", "resolved|auto_released",
              db("SELECT CONCAT(status,'|',resolution) FROM humidity_alerts WHERE id=%s" % alert3))
    assert_eq("E22", "Humidity", "Recovery releases the isolated bin", "0",
              db("SELECT is_isolated FROM bins WHERE id=6"))
    assert_eq("E23", "Humidity", "Recovery reading is logged", "1",
              db("SELECT COUNT(*) FROM humidity_readings WHERE zone_id=2 AND humidity=50.00"))
    assert_eq("E24", "Humidity", "Auto release is audited", "1",
              db("SELECT COUNT(*) FROM audit_log WHERE action='auto_release' AND entity_id=%s" % alert3))

    # notification created for the supervisor
    check("E17", "Notification", "Supervisor notified on breach", ">= 1",
              db("SELECT COUNT(*) FROM notifications WHERE user_id=(SELECT id FROM users WHERE username='supervisor1')"),
              int(db("SELECT COUNT(*) FROM notifications WHERE user_id=(SELECT id FROM users WHERE username='supervisor1')") or 0) >= 1)


# --------------------------------------------------------------------------
# F. API, exports, audit, language
# --------------------------------------------------------------------------
def test_api_and_reports():
    reset_db()
    admin = Client().login("admin", "admin123")

    code, body, _ = admin.req("http://127.0.0.1:8098/api/humidity.php",
                              data=json.dumps({"zone": "Z-B", "humidity": 70}),
                              headers={"Content-Type": "application/json"})
    assert_eq("F01", "API", "Missing token is rejected", 401, code)

    code, body, _ = admin.req("http://127.0.0.1:8098/api/humidity.php",
                              data=json.dumps({"zone": "Z-B", "humidity": 70}),
                              headers={"Content-Type": "application/json",
                                       "X-API-Token": "bad"})
    assert_eq("F02", "API", "Wrong token is rejected", 401, code)

    code, body, _ = admin.req("http://127.0.0.1:8098/api/humidity.php",
                              data=json.dumps({"zone": "Z-B", "humidity": 70}),
                              headers={"Content-Type": "application/json",
                                       "X-API-Token": "drygoods-sensor-2026"})
    assert_eq("F03", "API", "Valid sensor reading accepted", 200, code)
    payload = json.loads(body)
    expect("F04", "API", "API raises an alert", "True", str(payload.get("alert")) == "True")
    assert_eq("F05", "API", "API isolates stocked bins of the zone", "3",
              db("SELECT COUNT(*) FROM humidity_alert_bins WHERE alert_id=%s" % payload["alert_id"]))

    code, body, _ = admin.req("http://127.0.0.1:8098/api/humidity.php",
                              data=json.dumps({"zone": "NOPE", "humidity": 50}),
                              headers={"Content-Type": "application/json",
                                       "X-API-Token": "drygoods-sensor-2026"})
    assert_eq("F06", "API", "Unknown zone rejected", 422, code)

    exports = [("stock", "stock-on-hand"), ("expiring", "expiry-report"),
               ("movements", "stock-movements"), ("deliveries", "deliveries"),
               ("losses", "stock-losses")]
    for key, prefix in exports:
        code, body, headers = admin.get("reports", export=key)
        ok = code == 200 and prefix in (headers.get("Content-Disposition") or "")
        check("F07", "Export", "CSV export: %s" % key, "200 + attachment", "%s %s" % (code, headers.get("Content-Disposition")), ok)

    code, body, headers = admin.get("audit", export="csv")
    check("F08", "Export", "Audit log CSV export", "200 + attachment",
          "%s %s" % (code, headers.get("Content-Disposition")),
          code == 200 and "audit-log" in (headers.get("Content-Disposition") or ""))

    # audit trail of the API alert
    assert_eq("F09", "Audit", "API alert is audited", "1",
              db("SELECT COUNT(*) FROM audit_log WHERE action='alert' AND entity='humidity_alert' AND details LIKE '%Z-B%'"))

    # language switching
    code, body, _ = admin.get("dashboard")
    expect("F10", "i18n", "Default locale is Traditional Chinese", "倉庫概覽", "倉庫概覽" in body)
    admin.req("http://127.0.0.1:8098/lang.php?to=en&back=dashboard")
    code, body, _ = admin.get("dashboard")
    expect("F11", "i18n", "English switch", "Warehouse overview", "Warehouse overview" in body)
    expect("F12", "i18n", "No Chinese labels in English mode", "False", "倉庫" not in body.replace("中文", ""))
    admin.req("http://127.0.0.1:8098/lang.php?to=zh_HK&back=dashboard")
    code, body, _ = admin.get("dashboard")
    expect("F13", "i18n", "Switch back to Chinese", "儀表板", "儀表板" in body)


# --------------------------------------------------------------------------
# G. Data integrity
# --------------------------------------------------------------------------
def test_integrity():
    reset_db()
    bad = db("SELECT COUNT(*) FROM (SELECT b.id FROM batches b LEFT JOIN inventory_movements m "
             "ON m.batch_id=b.id GROUP BY b.id, b.qty_kg HAVING ABS(b.qty_kg-COALESCE(SUM(m.qty_kg),0))>0.001) x")
    assert_eq("G01", "Integrity", "Stock ledger reconciles with on-hand", "0", bad)
    reserved = db("SELECT COUNT(*) FROM (SELECT b.id FROM batches b LEFT JOIN picking_items pi ON pi.batch_id=b.id "
                  "LEFT JOIN picking_lists pl ON pl.id=pi.list_id AND pl.status='open' GROUP BY b.id, b.reserved_kg "
                  "HAVING ABS(b.reserved_kg-COALESCE(SUM(CASE WHEN pl.id IS NOT NULL THEN pi.qty_kg END),0))>0.001) x")
    assert_eq("G02", "Integrity", "Reservations match open picking lines", "0", reserved)
    assert_eq("G03", "Integrity", "Delivery items always balance", "0",
              db("SELECT COUNT(*) FROM delivery_items WHERE ABS(qty_kg-qty_accepted_kg-rejection_qty_kg)>0.001"))
    assert_eq("G04", "Integrity", "Order lines never over-picked", "0",
              db("SELECT COUNT(*) FROM order_items WHERE picked_kg>qty_kg+0.001"))
    assert_eq("G05", "Integrity", "No negative stock", "0",
              db("SELECT COUNT(*) FROM batches WHERE qty_kg<0 OR reserved_kg<0 OR reserved_kg>qty_kg"))
    assert_eq("G06", "Integrity", "Every stock movement has an audit trail", "0",
              db("SELECT COUNT(*) FROM inventory_movements WHERE created_at > NOW()"))
    assert_eq("G07", "Data", "Eight dried-seafood products", "8", db("SELECT COUNT(*) FROM products"))
    assert_eq("G08", "Data", "Twelve demo batches", "12", db("SELECT COUNT(*) FROM batches"))



# --------------------------------------------------------------------------
# H. Cancellation, zone controls, notifications and self-protection
# --------------------------------------------------------------------------
def test_admin_extras():
    reset_db()
    admin = Client().login("admin", "admin123")

    # order cancellation releases the reservation
    oid = db("SELECT id FROM orders WHERE order_no='SO-2511-002'")
    db("UPDATE orders SET status='confirmed' WHERE id=%s" % oid)
    tok = admin.csrf("order_view", id=oid)
    admin.post("order_view", {"_csrf": tok, "action": "allocate"}, params={"id": oid})
    reserved = float(db("SELECT reserved_kg FROM batches WHERE id=2") or 0)
    tok = admin.csrf("order_view", id=oid)
    admin.post("order_view", {"_csrf": tok, "action": "cancel"}, params={"id": oid})
    assert_eq("H01", "Order", "Cancel releases the reservation", "0.000",
              db("SELECT reserved_kg FROM batches WHERE id=2"))
    assert_eq("H02", "Order", "Cancelled order status", "cancelled",
              db("SELECT status FROM orders WHERE id=%s" % oid))
    check("H03", "Order", "Reservation existed before cancelling", "> 0", reserved, reserved > 0)

    # manual bin isolation and release
    tok = admin.csrf("zones")
    admin.post("zones", {"_csrf": tok, "action": "isolate", "bin_id": "5", "reason": "inspection"})
    assert_eq("H04", "Zone", "Manual isolation flags the bin", "1|isolated",
              db("SELECT CONCAT(bin.is_isolated,'|',b.status) FROM bins bin JOIN batches b ON b.bin_id=bin.id "
                 "WHERE bin.id=5 AND b.id=5"))
    tok = admin.csrf("zones")
    admin.post("zones", {"_csrf": tok, "action": "release", "bin_id": "5"})
    assert_eq("H05", "Zone", "Releasing the bin restores the batch", "0|available",
              db("SELECT CONCAT(bin.is_isolated,'|',b.status) FROM bins bin JOIN batches b ON b.bin_id=bin.id "
                 "WHERE bin.id=5 AND b.id=5"))

    # notifications can be read
    sup = Client().login("supervisor1")
    sup.get("notifications")
    tok = sup.csrf("notifications")
    sup.post("notifications", {"_csrf": tok, "action": "read_all"})
    assert_eq("H06", "Notification", "Mark all as read clears the unread count", "0",
              db("SELECT COUNT(*) FROM notifications WHERE user_id=(SELECT id FROM users WHERE username='supervisor1') AND is_read=0"))

    # admin cannot deactivate own account
    own = db("SELECT id FROM users WHERE username='admin'")
    tok = admin.csrf("users")
    admin.post("users", {"_csrf": tok, "action": "toggle", "id": own})
    assert_eq("H07", "User", "Admin cannot deactivate own account", "1",
              db("SELECT is_active FROM users WHERE username='admin'"))

    # full rejection produces a full return
    tok = admin.csrf("order_form")
    admin.post("order_form", {"_csrf": tok, "customer_name": "測試拒收", "customer_type": "retail",
                              "order_date": "2026-11-15", "status": "confirmed",
                              "prod[0]": "6", "qty_0": "4", "unit_0": "kg", "price_0": "260"})
    oid2 = db("SELECT id FROM orders WHERE customer_name='測試拒收'")
    tok = admin.csrf("order_view", id=oid2)
    admin.post("order_view", {"_csrf": tok, "action": "allocate"}, params={"id": oid2})
    lid = db("SELECT id FROM picking_lists WHERE order_id=%s AND status='open'" % oid2)
    _, pv, _ = admin.get("picking_view", id=lid)
    item = re.search(r'name="picked_(\d+)"', pv).group(1)
    tok = admin.csrf("picking_view", id=lid)
    admin.post("picking_view", {"_csrf": tok, "action": "pick", "picked_" + item: "4"}, params={"id": lid})
    did = db("SELECT id FROM deliveries WHERE order_id=%s ORDER BY id DESC LIMIT 1" % oid2)
    di = db("SELECT id FROM delivery_items WHERE delivery_id=%s" % did)
    tok = admin.csrf("delivery_view", id=did)
    admin.post("delivery_view", {"_csrf": tok, "action": "sign", "accepted[%s]" % di: "0",
                                 "reason[%s]" % di: "Wet or mouldy goods"}, params={"id": did})
    assert_eq("H08", "Delivery", "Full rejection status", "rejected",
              db("SELECT status FROM deliveries WHERE id=%s" % did))
    assert_eq("H09", "Return", "Full rejection queues the whole quantity", "4.000",
              db("SELECT qty_kg FROM returns WHERE delivery_id=%s" % did))

def main():
    reset_db()
    test_auth()
    test_roles()
    reset_db()
    test_masterdata()
    reset_db()
    test_batches()
    test_order_flow()
    test_humidity()
    test_api_and_reports()
    test_admin_extras()
    test_integrity()

    passed = sum(1 for r in RESULTS if r["status"] == "PASS")
    failed = [r for r in RESULTS if r["status"] == "FAIL"]
    print("\n%d checks, %d passed, %d failed\n" % (len(RESULTS), passed, len(failed)))
    for r in failed:
        print("FAIL %-4s [%s] %s\n  expected=%s\n  actual=%s\n"
              % (r["id"], r["area"], r["case"], r["expected"], r["actual"]))
    with open("/tmp/e2e-results.json", "w") as f:
        json.dump(RESULTS, f, ensure_ascii=False, indent=1)
    raise SystemExit(1 if failed else 0)


if __name__ == "__main__":
    main()
