# HK Dried Seafood WMS — Warehouse Management System (Prototype)

> A warehouse-management prototype for a Hong Kong dried-seafood wholesaler (dried scallops, fish maw, sea cucumber, abalone, salted fish, dried shrimp, dried oysters, shiitake mushrooms).
> It covers the **Batch & Inventory / Delivery / Procurement / Picking / Humidity / RBAC** requirements from the course brief,
> and runs locally on XAMPP (Windows) or MAMP (Apple-silicon Mac): **PHP 8 + MariaDB/MySQL + Bootstrap 5**.
> No internet connection is required — Bootstrap CSS/JS is bundled in `assets/`.

---

## 0. Documentation map

- **First install / moving to a new machine**: [docs/next-member-setup.md](docs/next-member-setup.md) (step-by-step for Windows and macOS)
- Full handover notes: [docs/handover.md](docs/handover.md)
- Slide 7–8 text: [docs/ppt-content-7-8.md](docs/ppt-content-7-8.md)

---

## 1. Running it in five minutes

### Step 1: put the folder in the right place

| System | Copy to | URL |
|---|---|---|
| Windows + XAMPP | `C:\xampp\htdocs\drygoods-wms` | `http://localhost/drygoods-wms/` |
| Apple-silicon Mac + MAMP | `/Applications/MAMP/htdocs/drygoods-wms` | `http://localhost:8888/drygoods-wms/` |

### Step 2: start the servers

- XAMPP Control Panel: Start **Apache** + **MySQL**
- MAMP: Start Servers (Apache defaults to port 8888, MySQL to port 8889)

### Step 3: create the database (pick one)

**Option A (recommended — matches the slides)**: open `http://localhost/phpmyadmin`
→ Import → choose `database/wms.sql` → Go. This creates the schema and demo data in one pass.

**Option B**: open `http://localhost/drygoods-wms/index.php?p=install` and click the button once.

### Step 4: sign in

Open `http://localhost/drygoods-wms/` and log in with one of these accounts:

| Username | Password | Role | What they can do |
|---|---|---|---|
| `admin` | `admin123` | System Administrator | Everything, user management, audit log |
| `operator1` | `staff123` | Warehouse Operator | Inbound, batches, picking, delivery, write-offs |
| `supervisor1` | `staff123` | Warehouse Supervisor | All of the above + humidity handling, returns QC, isolation |
| `procurement1` | `staff123` | Procurement Specialist | Suppliers, receiving notes, low-stock reports |
| `finance1` | `staff123` | Finance Staff | Stock/loss reports (read-only) |
| `compliance1` | `staff123` | Compliance Officer | Audit log, batch traceability, reports (read-only) |

### One setting to change on MAMP

MAMP's MySQL uses **port 8889 and root/root** by default. Open `app/config.php` and change two lines:

```php
define('DB_PORT', '8889');
define('DB_PASS', 'root');
```

XAMPP defaults are port 3306 with an empty password, so no change is needed there.

---

## 2. Requirements → features

| Ref | Requirement | Where it lives | Status |
|---|---|---|---|
| A.1 | Batch CRUD (lot no. / inbound date / quantity / category / origin / year, dual units) | `Batches & Stock`, `Products`; automatic kg ⇄ jin conversion | Done |
| A.2 | Shelf-life management, FEFO suggestions, 7-day expiry reminders | FEFO sort on the batch page, expiry badges, dashboard alerts | Done |
| A.3 | Bin binding; a humidity anomaly isolates only the affected bin | Sensor readings can target a single bin | Done |
| A.4 | Manual write-off with automatic stock deduction | `Write off stock` on the batch detail page | Done |
| A.5 | Returns QC flow (pass → restock / fail → scrap) | `Returns QC` | Done |
| A.6 | Low-stock alerts for procurement | Dashboard low-stock card, `Inventory & Alerts` | Partial (display only, no push) |
| B.1 | Delivery notes (destination / quantity / batch / time) | `Deliveries` (created automatically from picking) | Done |
| B.2 | Delivery status: fully delivered / partially accepted / fully rejected | Sign-off form in `Deliveries` | Done |
| B.3 | Rejection reasons → automatic returns-QC queue | Reason captured at sign-off, `returns` row created | Done |
| B.4 | History, export, printing of delivery notes | Delivery list + CSV + browser print | Done |
| C.1 | Low-stock and shelf-life alerts to support procurement | Dashboard + reports | Done |
| C.2 | Record supplier receiving notes | `Supplier Receipts` | Done |
| D.1 | Generate FEFO picking lists | `Picking Lists` (sorted by expiry, bin shown) | Done |
| D.2 | Regular inbound/outbound plus returns handling | Batches, picking, returns QC | Done |
| E.1 | Ingest humidity data, per-area thresholds | `Humidity` (manual/simulated) + `api/humidity.php` sensor endpoint | Done |
| E.2 | Notify supervisors when a threshold is exceeded | In-app notification centre + e-mail hook (writes `logs/mail.log` without SMTP) | Partial (no SMTP) |
| E.3 | Alert closure: release isolation / record a scrap loss | `Close alert` on the alert card; auto-release when readings recover | Done |
| E.4 | Complete, queryable, exportable audit log | `Audit Log` (every write plus logins) | Done |
| F.1 | Role-based access control | 6 roles, page + permission matrix | Done |
| F.2 | Create, edit and deactivate accounts | `Users & Roles` | Done |

Out of scope (as agreed in the brief): IoT hardware control, driver scheduling/routing, third-party courier APIs, customer self-service login, online payment.

---

## 3. Five-minute demo script

1. **Dashboard**: stock overview (scallops, fish maw, sea cucumber, abalone…), batches expiring within 7 days, isolated stock, returns awaiting QC.
2. **Batches**: `Record inbound` for a new batch, enter the quantity in **jin (斤)**, and the saved record shows kg — the dual-unit conversion in action.
3. **Orders**: open `SO-2511-001` → `Allocate with FEFO`; the preview picks the earliest-expiring batches and skips expired ones.
4. **Picking**: open the picking list → `Confirm picking & create delivery`; stock is deducted and a delivery note is generated.
5. **Delivery**: `Mark as dispatched` → reduce one line's quantity in the sign-off form and pick a rejection reason → `Record signature`; a returns-QC record is created automatically.
6. **Returns QC**: `Inspect` → `Passed — restock` puts the stock back on its original batch; `Failed — scrap` records a loss.
7. **Humidity**: `Simulate high reading` → `Upload reading`; the affected bin is isolated immediately and FEFO can no longer allocate from it. Upload a reading below the threshold and the **alert is released automatically**.
8. **Audit log**: filter `entity=delivery` — every step above is recorded and can be exported with `Export CSV`.
9. **RBAC**: sign in as `compliance1`; `Users & Roles` returns 403 while the audit log stays readable.

---

## 4. Visual design

- A warm "rice paper + terracotta + deep brown" palette, deliberately avoiding the blue/teal gradients typical of AI templates.
- A Hong Kong dried-seafood shop photo on the login page, scallop/fish-maw photography on the dashboard and product pages (local files, works offline).
- Image credits: `assets/img/CREDITS.md` (Wikimedia Commons, CC BY-SA 4.0 / CC0).
- The UI switches between Traditional Chinese and English; all strings and messages are translated server-side in PHP.

---

## 5. Project layout

```
drygoods-wms/
├── index.php                 Front controller (routes: index.php?p=page)
├── assets/                   Bootstrap 5.3 + Icons + custom styles (offline-capable)
├── app/
│   ├── config.php            Database, time zone, conversion constants, dropdown options
│   ├── db.php                PDO connection + query helpers
│   ├── helpers.php           CSRF, flash messages, formatting, pagination, CSV, audit writes
│   ├── auth.php              Login, roles, permission matrix
│   ├── layout.php            Sidebar / top bar / alert badges
│   ├── stock.php             Core logic: FEFO allocation, isolation, picking confirmation, write-offs
│   └── pages/                One file per screen (dashboard, batches, orders …)
├── api/humidity.php          Simulated sensor ingestion endpoint (token-protected)
├── assets/img/               Dried-seafood photos + credits
├── database/wms.sql          Schema + demo data (import via phpMyAdmin)
├── tests/                    Automated test scripts (internal test pack)
└── docs/                     Handover notes, slide text, screenshots, test report
```

## 6. Database (21 tables)

`users` `zones` `bins` `products` `suppliers` `batches` `inventory_movements`
`orders` `order_items` `picking_lists` `picking_items` `deliveries` `delivery_items`
`returns` `losses` `humidity_readings` `humidity_alerts` `humidity_alert_bins`
`supplier_receipts` `notifications` `audit_log`

Key rules:

- Stock is always stored in **kg** (`DECIMAL(12,3)`) and converted for display: `1 jin = 0.60478982 kg`.
- A batch carries `qty_kg` (on hand), `reserved_kg` (held by orders) and `status` (available / isolated / quarantine / depleted / scrapped).
- Every stock change writes an `inventory_movements` row (signed quantity, source document, operator).
- Every write action writes an `audit_log` row (user, action, entity, details, IP, timestamp).

## 7. Sensor endpoint (optional demo)

```bash
curl -X POST http://localhost:8888/drygoods-wms/api/humidity.php \
  -H "X-API-Token: drygoods-sensor-2026" \
  -H "Content-Type: application/json" \
  -d '{"zone":"Z-C","bin":"C-01-01","humidity":78.5}'
```

- `bin` is optional: without it the reading is treated as a zone-level sensor and only **stocked bins** in that zone are isolated.
- The token is `INGEST_TOKEN` in `app/config.php` (default `drygoods-sensor-2026`).
- The response is JSON: `alert` / `alert_id` / `bins_isolated` / `message`.

## 8. Data-consistency rules (v2 hardening)

| Rule | Where |
|---|---|
| Batch quantity can never drop below the reserved amount, and `qty_kg ≥ reserved_kg ≥ 0` (database CHECK constraint) | `batch_form.php` + `batches` table |
| Batch status and bin isolation are re-validated before picking, so isolated stock cannot be deducted | `stock.php::confirm_picking()` |
| Sign-off / dispatch is idempotent: replaying a request for an already-signed delivery is rejected and creates no duplicate return | `delivery_view.php` |
| Closing an alert releases only the bins that alert registered; bins covered by another open alert stay isolated | `stock.php::resolve_humidity_alert()` |
| When restocking a return whose original bin is still isolated, the batch stays `isolated` and does not silently become pickable | `returns.php` |
| A new reading for a bin/zone that already has an open alert merges into that alert instead of opening a duplicate | `stock.php::record_humidity()` |
| One consistent stock definition: on hand / reserved / expired / isolated / free | `stock.php::product_stock()` |

## 9. Known limitations (the "Current limitations" slide)

1. Humidity data is **simulated**: entered on the `Humidity` page, pushed to `api/humidity.php`, or generated with "Simulate high reading". No real sensors are connected (hardware is out of scope for requirement E).
2. Threshold alerts create in-app notifications and call the e-mail hook; without SMTP on the machine, mail is only logged to `logs/mail.log`.
3. Pre-orders are flagged only; there is no "auto-allocate on arrival".
4. Documents are printed with the browser (`@media print`); no server-side PDF is generated.
5. No concurrency control or stress testing; stock deduction relies on row-level transactions, which is sufficient for a single-machine demo.

## 10. Testing and verification

- Automated test script: [tests/e2e_test.py](tests/e2e_test.py) (210 checks covering the six roles, all business flows, the API, exports, bilingual UI and data integrity)
- Test report (every case and result): [docs/test-report.md](docs/test-report.md)
- One-command re-run (uses a separate `wms_e2e` database, leaving demo data untouched): `tests/run-e2e.sh`

## 11. Troubleshooting

| Symptom | Fix |
|---|---|
| "Database connection failed" on open | Make sure MySQL is running; check the port/password in `app/config.php` |
| "Session expired" (419) after login | Reload the login page and submit again; make sure PHP's session directory is writable |
| Pages render without styling | Make sure `assets/` is complete (Bootstrap is bundled locally, no CDN needed) |
| Need to reset the demo data | Re-import `database/wms.sql`, or open `index.php?p=install` and choose Reset |
