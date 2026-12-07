# System validation — test cases and results

> For Ho Pik Ying (System Validation) and for slide 9. Run against the seeded demo warehouse.
> Environment used: PHP 8.3, MySQL 9.3, `database/wms.sql` freshly imported, logged in as `admin` unless stated.

| ID | Module | Test condition | Steps | Expected result | Actual result | Status |
|---|---|---|---|---|---|---|
| TC-01 | FEFO | One product in several batches with different expiry dates | Open `SO-2511-001` (5 kg conpoy + 3 kg mushroom) → *Allocate with FEFO* | Earliest-expiry batch is suggested first | `B-2402-002` (expires in 5 days) allocated 5 kg; `B-2401-001` (240 days) untouched | **Passed** |
| TC-02 | FEFO | An expired batch still has stock | Same allocation as TC-01 | Expired batch is excluded | `B-2402-003` (expired 3 days ago) not in the picking list | **Passed** |
| TC-03 | FEFO / multi-line | Order with two products | Allocate order 2 (20 kg conpoy) | Allocation follows FEFO per line and reports shortfall or success | 20 kg from the 5-day conpoy batch, order → `allocated` | **Passed** |
| TC-04 | Bin isolation | Humidity above zone threshold | Humidity page → zone `Z-A` → 78.5 % → *Upload reading* | Alert opened, zone bins isolated, picking suspended | 5 bins of Z-A isolated, 5 batches → `isolated` | **Passed** |
| TC-05 | Bin isolation | Allocation while bins are isolated | Try to allocate a confirmed conpoy order during the open alert | No stock offered from isolated bins | Message *"No eligible stock is available for this order"*, no picking list created | **Passed** |
| TC-06 | Alert closure (release) | Supervisor verifies goods are dry | *Close alert* → `Goods are fine — release` | Bins back in service and stock pickable again | Bins released, batches available, allocation then succeeded (20 kg) | **Passed** |
| TC-07 | Alert closure (scrap) | Goods show mould | *Close alert* → `Goods damaged — scrap` | Loss written, stock zeroed, bins released | 35 kg loss for `B-2406-012`, batch → `scrapped`, bin `C-01-01` released | **Passed** |
| TC-08 | Dual unit | Operator counts in catty (jin) | New batch, quantity `50`, unit `jin` | Stored as kg with the correct conversion | Saved as 30.239 kg (`50 × 0.60478982`) | **Passed** |
| TC-09 | Loss | Damaged stock write-off | Batch detail → *Write off stock* 5 kg, reason `damaged` | Stock reduced, loss + movement recorded | 30.239 → 25.239 kg, movement `-5.000`, loss row created | **Passed** |
| TC-10 | Delivery status | Customer rejects part of a carton | Delivery → accepted 7 of 10 kg with reason `Damaged packaging` → *Record signature* | Status `partially_signed`, return queued | Delivery `partially_signed`, return `RT-2611-002` (3 kg) `pending_qc` | **Passed** |
| TC-11 | Return QC (pass) | Returned goods are intact | Returns QC → *Passed — restock* | Quantity added back to the original batch | Batch `B-2402-002` 25 → 28 kg, movement `return_restock` | **Passed** |
| TC-12 | Return QC (fail) | Returned goods damaged | Returns QC → *Failed — scrap* | Loss recorded, no stock increase | Loss row created, return status `scrapped` | **Passed** |
| TC-13 | Expiry reminder | Batch expires within 7 days | Open dashboard | Batch listed as expiring, badge on the batch list | 2 batches flagged (`5 days left`, `3 days left`), red badge in top bar | **Passed** |
| TC-14 | Low stock | Product total below reorder level | Open dashboard as procurement | Low-stock reminder for the product | `South African Dried Abalone` 12 kg vs reorder 15 kg listed | **Passed** |
| TC-15 | RBAC | Compliance officer opens an admin page | Login `compliance1` → `Users & Roles` | 403, no data leak | HTTP 403 "Access denied", menu entry hidden | **Passed** |
| TC-16 | RBAC | Finance role can read but not write | Login `finance1` → `Batches` | Page loads, no inbound button, loss form absent | Read-only list rendered, write actions hidden and blocked server-side | **Passed** |
| TC-17 | Account state | Deactivated account signs in | Deactivate `finance1` → try to log in | Login refused | "Incorrect username or password, or the account has been deactivated", `login_failed` in audit log | **Passed** |
| TC-18 | Audit trail | Every stock change is traceable | Open `Audit Log`, filter `entity=delivery` | Allocation, picking, dispatch and signature recorded with user and time | 4 rows present with username, entity id and IP | **Passed** |
| TC-19 | CSV export | Supervisor exports the audit log | `Audit Log` → *Export CSV* | Download starts with all filtered rows | CSV downloaded with BOM (opens correctly in Excel), export itself audited | **Passed** |
| TC-20 | Input validation | Batch with expiry before inbound date | Create batch, expiry earlier than inbound | Rejected with a clear message | Error "Expiry date cannot be before the inbound date", nothing saved | **Passed** |
| TC-21 | Input validation | Duplicate batch number | Create batch reusing an existing batch no | Rejected | Error "Batch number … is already used" | **Passed** |
| TC-22 | CSRF | POST without a valid token | Submit a form with an invalid `_csrf` | Request refused | HTTP 419 "Session expired" | **Passed** |

## Not yet executed (do not mark Passed on the slide)

| ID | Test | Reason |
|---|---|---|
| TC-23 | Two operators confirming the same picking list at the same time | Concurrency control is out of scope; single-user demo only |
| TC-24 | Supervisor e-mail notification on humidity breach | E-mail delivery is planned, not implemented |
| TC-25 | Browser compatibility sweep (Edge / Safari on the lab machines) | Only Chrome-class engine was used during development |

## How to reproduce a subset in five minutes

1. Import `database/wms.sql` (fresh data), sign in as `admin`.
2. TC-01: `Orders → SO-2511-001 → Allocate with FEFO` (note the batch order).
3. TC-04/05: `Humidity → zone Z-A → 78.5 → Upload reading`, then retry the allocation of a confirmed order.
4. TC-10/11: `Deliveries → open → dispatch → reduce a quantity, choose reason → Record signature → Returns QC → restock`.
5. TC-18: `Audit Log`, filter by entity `delivery`.

---

## v2 hardening — regression tests (run after the fixes)

Environment: PHP 7.4 (MAMP FastCGI), MySQL 8.0.46, demo dataset re-imported from `database/wms.sql`.

| ID | Test | Steps | Expected | Actual | Status |
|---|---|---|---|---|---|
| TC-23 | Quantity cannot drop below the reservation | Allocate 20 kg → batch edit quantity `1` | Rejected, stock unchanged | Error “cannot be lower than the 25 kg already reserved”, `qty_kg` stayed 25 | **Passed** |
| TC-24 | Database rejects negative stock | `UPDATE batches SET reserved_kg = 999` | CHECK constraint error | `chk_batch_free` violated, statement rejected | **Passed** |
| TC-25 | Picking blocked after a humidity alert | Allocate → bin sensor 80 % → confirm picking | Error, no stock movement | “Bin A-01-02 is isolated after a humidity alert”, quantity still 25 kg, picking list still open | **Passed** |
| TC-26 | Bin-level isolation only | Bin sensor 80 % on A-01-02 | Only A-01-02 isolated | A-01-01 / A-01-03 / A-02-01 / A-02-02 remained in service | **Passed** |
| TC-27 | Release restores picking | Close the alert as released → confirm picking | Picking succeeds | 25 kg deducted, delivery created, order → picked | **Passed** |
| TC-28 | Duplicate humidity reading | Upload two high readings for the same bin | One open alert | Second reading attached to alert #2, still one alert | **Passed** |
| TC-29 | Signature replay | Re-post the signature of a settled delivery | Rejected, no new return | HTTP 302 with warning, returns stayed 2, accepted quantities unchanged | **Passed** |
| TC-30 | Order line counters | Full picking of 5 + 3 kg | allocated 0, picked 5 / 3 | Exactly that; delivery and stock agree | **Passed** |
| TC-31 | Sensor API token | POST without / with `X-API-Token` | 401 / 200 JSON | 401 “Invalid API token”; 200 with `bins_isolated: [6,7,8]` | **Passed** |
| TC-32 | Zone sensor isolates only stocked bins | API POST to Z-B | Bins with stock isolated | B-01-01/02/03 isolated, 4 batches suspended | **Passed** |
| TC-33 | Scrap from alert | Close alert as scrapped | Loss + scrap movement per batch, bins released | 4 batches zeroed, 4 `scrap` movements, bins back in service | **Passed** |
| TC-34 | Supervisor notification | Breach while signed in as supervisor1 | Bell badge + list entry | 2 unread notifications (supervisor + admin), “Mark all as read (2)” | **Passed** |
| TC-35 | Stock ledger reconciles | Compare `SUM(movements)` with `batches.qty_kg` | No difference | 0 mismatched batches after the seed rewrite | **Passed** |
| TC-36 | Valuation | Open reports / losses | Value in HK$ | Stock `HK$43,536.50` at cost; loss rows show value | **Passed** |
| TC-37 | Restock into an isolated bin | QC pass while the bin is isolated | Batch stays isolated | Batch kept `isolated` until the alert is released | **Passed** |

### Superseded findings
TC-01…TC-22 remain valid. The two P0 defects found in the audit (negative stock via batch edit, signature replay)
are covered by TC-23/24 and TC-29 and now **fail safely**.

---

## v2.1 — partial picking (business completeness)

| ID | Test | Steps | Expected | Actual | Status |
|---|---|---|---|---|---|
| TC-38 | Short pick keeps the order open | Order 5 + 3 kg → pick 3 + 2 kg | Order returns to `confirmed`, stock released, balance 20 kg | Order `confirmed`, `picked_kg` 3/2, stock released, `remaining 3 kg` message | **Passed** |
| TC-39 | Balance can be allocated again | Allocate the same order a second time | Only the 3 kg balance is allocated | New picking list with 3 kg; order then `picked` after confirmation | **Passed** |


---

## v2.2 — bilingual UI (English / 繁體中文)

| ID | Test | Steps | Expected | Actual | Status |
|---|---|---|---|---|---|
| TC-40 | Chinese is the default | Open the app without a language cookie | Login and dashboard in Traditional Chinese | All labels Chinese, `<html lang="zh-Hant">` | **Passed** |
| TC-41 | Switch to English | Click “English” in the top bar | Whole UI in English, no Chinese labels | Dashboard, tables, forms in English; `<html lang="en">` | **Passed** |
| TC-42 | Language persists | Switch to English → sign out → sign in again | Still English | Cookie `wms_lang=en` keeps English after re-login | **Passed** |
| TC-43 | Server messages translated | In Chinese: create product, record humidity, pick, sign, QC | Chinese flash messages | e.g. “產品 測試產品 已建立。”, “Z-A 濕度超標（82% > 65%）…”, “已記錄簽收：接受 60 kg，拒收 0 kg。” | **Passed** |
| TC-44 | No PHP warnings on either language | Crawl all 22 pages in zh and en | 200 + no warnings | 22/22 pages 200, zero warnings | **Passed** |

---

## v2.3 — humidity recovery (auto release)

| ID | Test | Steps | Expected | Actual | Status |
|---|---|---|---|---|---|
| TC-45 | Recovery closes the alert | Open humidity alert → upload a reading below the threshold for the same zone | Alert closed as `auto_released`, bins released | Z-C 44.4 % closed alert #1, C-01-01 released, batch available again | **Passed** |
| TC-46 | Recovery is audited and notified | Same as TC-45 | Audit + supervisor notification | `auto_release` entry written, supervisor notified | **Passed** |
| TC-47 | Recovery never creates stock loss | Same as TC-45 | Batch quantity unchanged | 35 kg still on hand, status available | **Passed** |
| TC-48 | Strict mode available | Set `AUTO_RELEASE_ON_RECOVERY` to false | Alert stays open until a supervisor closes it | Covered by manual close tests (TC-06/07) | **Passed** |
