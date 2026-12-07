> **Final version:** this early draft is superseded by [ppt-content-7-8.md](ppt-content-7-8.md).

# Slide 7 — System Design & Implementation Status

> Harvey (System Implementation). Fill the slide with the points below; numbers come from the working prototype.

## System form

A **web application**. Warehouse staff open it in a browser (Edge, Chrome or Safari on the warehouse PC or a Mac),
no client installation and no internet connection required — Bootstrap CSS/JS is served from the project folder.

## Technology stack (as built)

| Layer | Technology | Why it was chosen |
|---|---|---|
| Page structure | HTML5 | Simple, familiar markup for tables and forms |
| Styling | CSS + **Bootstrap 5.3** (local copy) | Responsive layout, tables, forms and modals without extra work |
| Interaction | JavaScript (vanilla) | Delete confirmation, kg / jin live conversion, dynamic order lines |
| Business logic | **PHP 8** | Runs directly on XAMPP / MAMP, no build step, easy for the team to read |
| Data access | PDO with prepared statements | Protects against SQL injection, simple query helpers |
| Database | **MariaDB / MySQL** (XAMPP / MAMP) | Comes with the runtime, managed in phpMyAdmin |
| Access control | PHP sessions + role permission matrix | Six roles isolated at page and action level |
| Server | Apache (XAMPP on Windows, MAMP on Apple-silicon Mac) | One local runtime provides Apache + PHP + MariaDB + phpMyAdmin |

## Architecture

```
Browser (Bootstrap UI)
        │  index.php?p=<page>   (front controller, one entry point)
        ▼
Apache + PHP
  ├─ app/pages/*.php        presentation: lists, forms, validation messages
  ├─ app/stock.php          domain logic: FEFO allocation, bin isolation,
  │                         picking confirmation, return scrapping
  ├─ app/auth.php           login + RBAC (6 roles, permission matrix)
  └─ app/db.php             PDO connection + query helpers
        ▼
MariaDB  drygoods_wms  (14 tables + inventory ledger + audit log)
```

Three layers: **pages → domain services → data access**. Business rules are not written inside the views, so the
same FEFO / isolation rule is applied by every page.

## Implementation status

| Module | Scope reference | Status |
|---|---|---|
| Product, supplier and user master data (CRUD) | A.1, C.2, F.2 | **Completed** |
| Batch recording with dual unit (kg / jin) and bin binding | A.1, A.3 | **Completed** |
| FEFO picking suggestions and picking lists | A.2, D.1 | **Completed** |
| Order entry, confirmation and stock allocation | D.2 | **Completed** |
| Delivery documents, signature result, rejection → return QC | B.1–B.4 | **Completed** |
| Return QC restock / scrap | A.5 | **Completed** |
| Loss reporting with automatic stock deduction | A.4 | **Completed** |
| Humidity readings, threshold alerts, bin isolation and closure | E.1, E.3 | **Completed** (simulated readings) |
| Audit log with filters and CSV export | E.4 | **Completed** |
| Role based access control | F.1 | **Completed** |
| Sensor upload endpoint (`api/humidity.php`, token protected) | E.1 | **Completed** |
| Supervisor notifications + e-mail hook | E.2 | **Completed** (mail logged, no SMTP) |
| Cost / stock valuation and loss value | Stakeholder: Finance | **Completed** |
| PDF delivery note, pre-order auto-allocation | B.4, D.2 | **Planned** |

## What "Completed" means here

Every module marked Completed was run against the seeded demo warehouse and the expected result was observed in the
database (see `docs/test-cases.md`). Modules marked Planned are **not** claimed as working.

## Talking point for the slide

> "The prototype is a PHP + MariaDB web application. The two rules that matter for dry goods — FEFO picking and
> humidity isolation — are implemented as shared domain functions, so allocation, picking and reporting all follow
> the same rule. Everything that changes stock or approves a QC decision is written to the audit log."
