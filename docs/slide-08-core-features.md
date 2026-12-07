> **Final version:** this early draft is superseded by [ppt-content-7-8.md](ppt-content-7-8.md).

# Slide 8 — Core Features (FEFO picking + humidity alerts)

> Harvey. Two features, each explained in one "how it works / what staff see / what it is for" pattern.
> Take the screenshots listed at the end from the running system.

## Feature 1 — FEFO picking suggestion

**How it works**

1. A confirmed order is opened and *Allocate with FEFO* is clicked.
2. For every order line the system queries the batches of that product that are **eligible**:
   status `available`, quantity greater than the reserved quantity, **expiry date not passed**, and the bin **not isolated**.
3. Eligible batches are sorted by `expiry_date ASC`, then `inbound_date ASC` — first-expired, first-out.
4. Quantity is taken from the earliest batch until the line is filled; the picking list stores one line per batch with
   its sequence number, bin location and expiry date.
5. Quantities are **reserved** (`reserved_kg`) so two orders cannot pick the same stock.
6. If the total is not enough, the shortfall is reported per product instead of silently shipping less.

**What staff see**

- A FEFO preview on the order page *before* allocating (which batch, which bin, how much, how many days left).
- A picking list ordered by sequence, with expiry badges (`3 days left`, `Expired`).
- Stock is only deducted when picking is confirmed; a delivery document is created in the same step.

**Why it matters for dry goods**

Different batches of the same product expire on different dates, so "oldest stock first" is not the same as "earliest
expiry first". FEFO stops short-dated consignments being left at the back of the shelf.

## Feature 2 — Humidity alert and targeted isolation

**How it works**

1. Zones carry a configurable humidity threshold (e.g. Cool Dry Room 55 %, ambient racks 65 %).
2. A reading is uploaded (in this prototype readings are **simulated**, no IoT hardware is connected).
3. The reading can come from the UI (simulated), or be pushed to `api/humidity.php` with a token.
   If it is above the zone threshold, the system:
   - stores the reading and opens an alert,
   - **isolates only the affected bin** when a bin sensor is used (a zone sensor isolates every stocked bin
     of that zone) — the rest of the warehouse keeps working,
   - suspends picking for those batches immediately (allocation *and* picking confirmation are blocked),
   - sends an in-app notification to every supervisor and writes the alert e-mail to `logs/mail.log`.
4. When a later reading is back under the threshold the isolation is **released automatically**, the alert is
   closed as `auto_released`, and supervisors are still notified to inspect the goods and report any damage as a loss.
   Manual closure (release / scrap) stays available; `AUTO_RELEASE_ON_RECOVERY` can be switched off to require
   supervisor approval for every alert.

**What staff see**

- Zone cards with the latest reading, threshold and a red/green bar.
- A red banner plus a top-bar badge while any alert is open.
- An allocation attempt during the alert returns *"No eligible stock"* instead of shipping damp goods.
- The closure form records the result, remarks, user and time — all in the audit log.

**Why it matters**

Hong Kong humidity damages conpoy, fish maw, abalone and mushrooms. Isolating one zone (not the whole warehouse) keeps
operations running while protecting the affected consignment.

## Screenshot list for the slide

| # | Page | What to capture |
|---|---|---|
| 1 | `Orders → SO-2511-001` | FEFO preview table (batch, bin, expiry, suggested pick) |
| 2 | `Picking Lists → open list` | Sequence-ordered lines with expiry badges |
| 3 | `Humidity` | Zone cards + open alert + closed alert history |
| 4 | `Batches` | Same product in several batches with different expiry dates |
| 5 | `Audit Log` | Filtered rows for one delivery (allocate → pick → dispatch → sign) |

Use a 1440 px wide window, browser zoom 100 %, and hide the bookmarks bar so the layout matches.

Ready-made captures (1440×1050, taken from this build) are in `docs/screenshots/`:

| File | Page |
|---|---|
| `screenshots/dashboard.png` / `screenshots/zh_dashboard.png` | Warehouse overview (EN / 中文) |
| `screenshots/batches.png` / `screenshots/zh_batches.png` | Batch list (EN / 中文) |
| `screenshots/order.png` | Order detail with the FEFO preview (batch, bin, expiry, suggested pick) |
| `screenshots/humidity.png` | Zone readings, open alert and bin isolation state |
| `screenshots/returns.png` | Return QC queue with restock / scrap decision |
| `screenshots/deliveries.png` | Delivery records and signature status |
| `screenshots/audit.png` | Audit log entries |

## Speaking script (45 seconds)

> "FEFO is implemented as one query in the domain layer: available, not expired, not isolated, sorted by expiry date.
> The order page previews it, allocation reserves the quantity, and picking converts it into a delivery document.
> Humidity works the other way round: a reading above the zone threshold isolates only that zone's bins, so picking
> skips them automatically. When the supervisor releases the goods, they come back into FEFO; if they are damaged,
> closing the alert writes a loss record for every affected batch. Both decisions are audit-logged."
