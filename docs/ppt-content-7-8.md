# Slide 7 & 8 — text for the deck (Harvey / System Implementation)

> Copy-paste ready. Bullets are short enough for the slide; the speaker notes are what you say.
> Screenshots live in `docs/screenshots/` (choose the `zh_` or English version to match the deck language).

---

## Slide 7 — System Design & Implementation Status

**Title:** System Design & Implementation Status
**Subtitle:** A web application for a Hong Kong dried-seafood wholesaler

**On the slide — left column (system & stack)**

- **Form:** browser-based web application, no client installation
- **Frontend:** HTML5, CSS, vanilla JavaScript, Bootstrap 5.3 (bundled locally, works offline)
- **Backend:** PHP 8, front controller + service layer, PDO prepared statements
- **Database:** MariaDB / MySQL 8 — 21 tables, stock ledger + audit log
- **Server:** Apache on XAMPP (Windows) or MAMP (Apple-silicon Mac)
- **Access:** session login, 6 roles, role-based permission matrix
- **Language:** Traditional Chinese / English, switchable at runtime

**On the slide — right column (status table)**

| Module | Status |
|---|---|
| Batch inbound & stock (kg / catty) | **Completed** |
| FEFO allocation & picking list | **Completed** |
| Order → delivery → signature | **Completed** |
| Return QC (release / scrap) | **Completed** |
| Humidity alerts, isolation, auto-release | **Completed** |
| Loss reporting & valuation | **Completed** |
| Audit log, export, RBAC | **Completed** |
| Sensor upload API (token) | **Completed** |
| Supervisor notifications | **Completed** (in-app) |
| E-mail delivery (SMTP) | **Planned** |
| Pre-order auto-allocation | **Planned** |
| PDF delivery note | **Planned** |

**Footer line:** *Core modules implemented and covered by 210 automated checks — 0 failures.*

**Speaker notes (~50 s):**
> “The system is a PHP web application that runs on the same XAMPP or MAMP stack we already use in class.
> The browser talks to one entry point; the business rules live in a shared service layer, so allocation, picking and
> reporting always follow the same rules. MariaDB stores 21 tables, including a stock ledger and a full audit log.
> Everything we planned as core is completed — the items marked *Planned* are honest: e-mail delivery and pre-order
> auto-allocation are not implemented, so I do not claim them.”

**Why PHP, not Flask/SQLite:** the early proposal in the planning PDF suggested Flask + SQLite, but the team confirmed
VS Code + XAMPP/MAMP + PHP + MariaDB + Bootstrap (shown in the earlier slides). The prototype follows that confirmed stack.

---

## Slide 8 — Core Features

**Title:** Core Features — FEFO picking and humidity control
**Subtitle:** Two rules that directly reduce spoilage losses

**Left half — FEFO (First-Expired, First-Out)**

- Checks stock that is **available, not expired, not isolated, not reserved**
- Sorts batches by **expiry date**, then inbound date
- Reserves stock and generates a picking list with **bin + expiry + quantity**
- Skips short-dated or expired lots automatically
- *Evidence:* a 5-day conpoy lot is picked before the 240-day lot

**Right half — Humidity alert**

- Zone or single-bin reading (UI, or `api/humidity.php`)
- Threshold breach → **only the affected bin(s) isolated**, picking blocked
- Supervisors notified; dashboard shows an open-alert badge
- **Recovery reading → isolation released automatically**, alert closed as `auto_released`
- Manual **release / scrap** still available; strict approval mode by config switch

**Screenshot placement**

| Slide half | Image |
|---|---|
| FEFO | `docs/screenshots/order.png` (FEFO preview) or `zh_order.png` |
| Humidity | `docs/screenshots/humidity.png` or `zh_humidity.png` |

**Footer line:** *FEFO reduces expiry-driven spoilage; humidity control reduces mould and moisture damage.*

**Speaker notes (~60 s):**
> “Two features attack the original pain. FEFO is one query in the service layer: only stock that is available, not
> expired, not isolated and not reserved can be allocated, and it is sorted by expiry date. The order screen previews
> this, allocation reserves the quantity, and picking turns it into a delivery document.
> Humidity works the other way: a reading above the zone threshold isolates only that zone’s stocked bins, so picking
> for those batches is blocked while the rest of the warehouse keeps working. When the humidity comes back under the
> threshold, the system releases the bins automatically and closes the alert, and the supervisor still gets a
> notification to inspect the goods and record any loss. If the goods are damaged, the supervisor records a loss or
> scrapped QC result.”

**Hand-off to Slide 9 (Ho Pik Ying):**
> “Ho Pik Ying will now show how we validated these two features, plus the role permissions and the stock integrity checks.”

---

## Optional appendix — numbers to quote

| Item | Value |
|---|---|
| Automated checks | **210 / 210 passed** |
| Roles | 6 (admin, supervisor, operator, procurement, finance, compliance) |
| Screens | 23 routes / 20+ pages |
| Database tables | 21 |
| Languages | 2 (zh-HK, en) |
| Demo data | 8 products, 12 batches, 1 open humidity alert |
| Core code | PHP, no framework, no build step |
| Tests | `tests/e2e_test.py`, `tests/run-e2e.sh` |

---

## Q&A preparation

**Q: Is the humidity data real?**
A: No — readings are simulated. The prototype exposes a token-protected endpoint (`api/humidity.php`) so a real sensor
could push the same JSON; no IoT hardware is controlled.

**Q: Why did you choose PHP instead of the Flask/SQLite idea in the plan?**
A: The team confirmed the local stack from the tool slides — XAMPP/MAMP with PHP and MariaDB. It avoids a second runtime
and matches the machines we demo on.

**Q: How do you stop over-selling or negative stock?**
A: Allocation reserves stock; databases CHECK constraints forbid negative or reserved-above-on-hand stock; batch edits
cannot drop below the reservation; picking re-validates batch status and bin isolation before deducting.

**Q: What happens if goods are damaged even though humidity recovered?**
A: Auto-release only lifts the isolation. The supervisor still receives a notification and can record a loss or scrap the
batch, which is written to the stock ledger and the audit log.

**Q: What is not finished?**
A: E-mail delivery (only logged), pre-order auto-allocation, PDF delivery note, and real sensor hardware. All are listed
on the “Current limitations” slide.

**Q: How was it tested?**
A: 210 automated checks against an isolated database, covering every role’s page access, over-permission attempts,
the full order-to-delivery flow, humidity flows, API, CSV exports, bilingual UI and stock-integrity reconciliation.
