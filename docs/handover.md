# 交接文件 — 香港海味乾貨倉庫管理系統（HK Dried Seafood WMS）

- 版本：1.0（課程專案最終交付）
- 完成日期：2026-11-15
- 負責人（本部分）：Harvey — System Implementation（PPT 第 7、8 頁）
- 系統網址（本機）：http://localhost:8888/drygoods-wms/
- 示範帳號：`admin` / `admin123`
- 技術棧：PHP 8（無框架）＋ MariaDB/MySQL 8＋ Bootstrap 5.3（本機檔案，離線可用）
- 測試狀態：**210 / 210 自動化檢查通過**（`docs/test-report.md`）
- 介面語言：繁體中文／English（右上角切換，語言記錄在 session + cookie）

---

## 1. 與原始 PDF（PPT 內容與技術方案參考）的對照

PDF 提供的是 **10 頁簡報結構＋技術方案建議**；實際功能需求來自 Requirement Engineering 文件（A–F）。以下逐頁對照，並標示與 PDF 的差異。

| PDF 頁 | 內容 | 本專案對應成果 | 狀態 |
|---|---|---|---|
| 1 | Project Overview | `README`、`START-HERE.md`、系統名稱與用途 | 完成 |
| 2 | Background & Objectives | 香港潮濕 → 發霉；同貨品不同批次不同效期（入庫早≠早過期） | 完成 |
| 3 | Requirements & Scope | 需求 A–F 與 Scope 15 項；見第 2 節覆蓋表 | 完成（2 項部分） |
| 4 | Warehouse Workflow | 儀表板「印章式」流程：入庫→已確認→FEFO 分配→揀貨→送貨→退貨 QC | 完成 |
| 5 | Use Case Diagram | 6 個角色（操作員、主管、管理員、財務、合規、採購）＋權限矩陣 | 完成 |
| 6 | Sequence Diagram | 已確認訂單→查可用批次→FEFO 排序→生成揀貨建議→揀貨→配送 | 完成（截圖可作依據） |
| 7 | System Design & Implementation Status | 架構、技術、模組狀態（Harvey） | 完成（本文件第 3、4 節） |
| 8 | Core Features | FEFO 與濕度告警（Harvey） | 完成（含自動解除） |
| 9 | System Validation | 210 條自動化測試＋手動測試案例（Ho Pik Ying） | 完成 |
| 10 | Progress & Next Steps | 已完成／限制／後續（Caitlyn） | 完成 素材見第 8 節 |

### 與 PDF 技術方案的差異（重要，簡報要說明）

PDF 曾建議 **Python Flask + SQLite**，並註明「如果團隊還沒有決定技術方案，可以先標註 Proposed Technology Stack」。但團隊最後確認的工具清單（簡報截圖：VS Code、XAMPP／MAMP、PHP、MariaDB、Bootstrap、phpMyAdmin）是 **PHP + MariaDB + Bootstrap**，本專案照此實作。

另外，依你的要求，系統主題由一般「Dry Goods」改為 **香港海味乾貨批發**（瑤柱、花膠、遼參、乾鮑、蝦米、鹹魚、蠔豉、冬菇），示範資料、供應商、客戶、員工名稱與品牌均已改為香港海味情境。

### 需求覆蓋（A–F，20 條）

| 編號 | 需求 | 狀態 | 備註 |
|---|---|---|---|
| A.1 | 批次 CRUD、雙單位（kg／斤） | 完成 | 入庫表單、批次列表、自動換算 |
| A.2 | 保質期、FEFO、到期前 7 天提醒 | 完成 | FEFO 分配、到期徽章、儀表板提醒 |
| A.3 | 儲位綁定、濕度異常只隔離受影響儲位 | 完成 | 可選單一貨位感測；區域感測則隔離該區有貨貨位 |
| A.4 | 人工報損並自動扣庫存 | 完成 | 批次詳情「Write off stock」 |
| A.5 | 退貨 QC（放行入庫／報廢） | 完成 | 簽收拒收自動進入 QC 佇列 |
| A.6 | 低庫存提醒給採購 | 部分 | 儀表板／報表顯示，未做推送或郵件 |
| B.1 | 出庫配送文件（目的地／數量／批次／時間） | 完成 | 由揀貨自動生成，出車時可改目的地與司機 |
| B.2 | 配送狀態（全送達／部分簽收／全拒收） | 完成 | 另加待處理／已出車 |
| B.3 | 拒收原因→退貨 QC 佇列 | 完成 | 預設原因清單＋備註 |
| B.4 | 歷史查詢、匯出、列印配送單 | 完成 | 查詢、CSV、瀏覽器列印 |
| C.1 | 低庫存／效期提醒輔助採購 | 完成 | 儀表板＋報表 |
| C.2 | 供應商驗收單 | 完成 | `Supplier Receipts` |
| D.1 | FEFO 揀貨清單 | 完成 | 依到期日排序、帶儲位與建議數量 |
| D.2 | 常規出入庫＋退貨 | 完成 | 含短揀、部分出貨 |
| E.1 | 接收濕度數據、分區閾值 | 完成 | 手動／模擬＋`api/humidity.php`（Token） |
| E.2 | 超標自動通知主管（站內＋郵件） | 部分 | 站內通知完成；郵件只寫入 `logs/mail.log`，未有 SMTP |
| E.3 | 告警關閉：解除隔離／報廢 | 完成 | 手動放行／報廢；濕度回落自動解除 |
| E.4 | 完整審計日誌、查詢與匯出 | 完成 | 所有寫入操作＋登入，CSV 匯出 |
| F.1 | 角色權限隔離 | 完成 | 6 角色、頁面＋動作雙重檢查 |
| F.2 | 帳號新增／修改／停用 | 完成 | 管理員限定，不可停用自己 |

**小結：18 條完整、2 條部分（A.6、E.2）**；Scope 15 項中 14 項完整，**預訂單（第 9 項）只做標記**，未做到貨自動分配。

---

## 2. 系統範圍（Scope）與邊界

**已包含**：批次與庫存、FEFO 揀貨、庫存分配、訂單與配送、拒收與退貨 QC、報損、濕度監控與隔離、審計、RBAC、供應商與驗收、低庫存／效期報表、中英文介面、模擬感測器 API。

**不包含（與課程文件一致）**：IoT 硬件控制、司機路線／排班、第三方快遞 API、客戶自助登入與線上付款、AI 霉變偵測、低層資料庫併發控制。

---

## 3. 我負責部分（System Implementation）總結

### 做了什麼

1. **整體架構與資料庫**：設計 21 張表（批次、庫存流水、訂單、揀貨、配送、退貨、損耗、濕度讀數／告警／告警貨位、通知、稽核…），以「庫存流水」作帳實對帳基礎。
2. **後端**：PHP 前端控制器＋頁面／服務分層；所有 SQL 用 PDO prepared statement；交易（transaction）保證扣庫、簽收、QC 等操作的原子性。
3. **核心演算法**
   - **FEFO**：可用、未過期、未隔離、未被預留 → 依到期日排序 → 逐批分配 → 產生揀貨單。
   - **濕度隔離**：讀數超標 → 只隔離受影響貨位（單一貨位感測）或該區有貨貨位（區域感測）→ 揀貨即時受阻 → 通知主管。
   - **濕度回落**：讀數回到門檻以下 → 自動解除隔離、以 `auto_released` 結案、寫稽核、通知主管補檢查（可用 `AUTO_RELEASE_ON_RECOVERY=false` 改回全手動）。
4. **業務流程**：入庫→批次→訂單→FEFO 分配→揀貨→配送→簽收（含部分／拒收）→退貨 QC→報損；支援短揀後訂單保持開啟、剩餘量可再分配。
5. **資料一致性與防錯**
   - 資料庫 CHECK：庫存與預留不可為負、預留不可大於在手。
   - 批次數量不可低於已預留；揀貨前再檢查批次狀態與貨位隔離。
   - 簽收／出車冪等：重放請求直接拒絕，避免重複退貨。
   - 關警只釋放本告警的貨位；被其他未關告警覆蓋的貨位保持隔離。
6. **權限與安全**：6 角色權限矩陣、CSRF、輸出轉義、登入節流（失敗記錄）、稽核日誌、`app/` 與 `database/` 禁止直鏈。
7. **介面**：Bootstrap 5 響應式；繁體中文／English 伺服器端翻譯；紙本賬簿視覺（宋體標題、米紙底、印章標籤、香港海味照片）；列印樣式。
8. **測試**：210 條自動化測試（角色矩陣、全部流程、API、匯出、雙語、資料完整性），0 失敗。

### 技術選型理由（簡報用）

- **PHP + MariaDB**：XAMPP／MAMP 一裝即有 Apache＋PHP＋MySQL＋phpMyAdmin，符合課堂環境與「輕量、拒絕 Java 重型架構」的要求。
- **無框架**：程式碼量可控、依賴少、同學容易接手；以 front controller＋服務層維持結構。
- **Bootstrap 本地檔**：離線展示不受網絡影響。
- **Bootstrap + 少量原生 JS**：表格、表單、Modal 足夠，無需前端 build step。

### 系統架構（文字版）

```
Browser（Bootstrap UI，中／英）
   │  index.php?p=<page>（單一入口）
   ▼
Apache + PHP
   ├─ app/pages/*.php      畫面與表單驗證
   ├─ app/stock.php        FEFO、隔離／解除、揀貨、報廢、濕度自動解除
   ├─ app/auth.php         登入與 6 角色權限
   ├─ app/i18n.php         語言切換與翻譯
   └─ app/db.php           PDO 連線與查詢工具
   ▼
MariaDB（21 張表：主檔、庫存流水、交易、稽核）
```

---

## 4. 如何開啟（三種情境）

### A. 這台 Mac（已安裝，最快）

1. 確認 MAMP 已啟動（Apache 8888／MySQL 8889）。若停了，雙擊桌面 **Start-DryGoods-WMS.command**。
2. 開 http://localhost:8888/drygoods-wms/
3. 登入 `admin` / `admin123`。

### B. Windows + XAMPP（組員電腦）

1. 解壓整個資料夾到 `C:\xampp\htdocs\drygoods-wms`
2. XAMPP Control Panel → Start **Apache**、**MySQL**
3. 開 http://localhost/phpmyadmin → Import → 選 `database/wms.sql` → Go
4. 開 http://localhost/drygoods-wms/ → `admin` / `admin123`
5. 若 MySQL 不是 3306 或 root 有密碼，改 `app/config.php` 的 `DB_PORT` / `DB_PASS`

### C. Mac + MAMP（其他 Apple 晶片電腦）

1. 放到 `/Applications/MAMP/htdocs/drygoods-wms`
2. MAMP → Start Servers（Apache 8888、MySQL 8889）
3. `app/config.php`：`DB_PORT` 改 `8889`、`DB_PASS` 改 `root`
4. phpMyAdmin 匯入 `database/wms.sql`
5. 開 http://localhost:8888/drygoods-wms/

### 重設示範資料

- phpMyAdmin 重新匯入 `database/wms.sql`，或
- 終端機：`mysql -uroot -proot -h127.0.0.1 -P8889 < database/wms.sql`，或
- 瀏覽 `index.php?p=install` 按 Reset（會清空現有資料）

### 常見問題

| 現象 | 處理 |
|---|---|
| 開啟顯示 Database connection failed | MySQL 未啟動／端口或密碼不符，改 `app/config.php` |
| 登入後 419 Session expired | 重新整理登入頁再送出；確認 PHP session 目錄可寫 |
| 頁面沒樣式 | `assets/` 必須完整（Bootstrap 已本地化） |
| 圖片不顯示 | `assets/img/` 四個檔案需一併複製 |
| 登入後一直跳回登入頁 | 瀏覽器封鎖 cookie；或 PHP session 路徑權限 |

---

## 5. 帳號與 5 分鐘演示腳本

| 帳號 | 密碼 | 角色 | 演示重點 |
|---|---|---|---|
| `admin` | `admin123` | 系統管理員 | 全部功能、使用者、稽核 |
| `supervisor1` | `staff123` | 倉庫主管 | 關閉濕度警報、退貨 QC、隔離 |
| `operator1` | `staff123` | 操作員 | 入庫、揀貨、送貨、報損 |
| `procurement1` | `staff123` | 採購 | 供應商、驗收、低庫存 |
| `finance1` | `staff123` | 財務 | 只讀庫存與損耗報表 |
| `compliance1` | `staff123` | 合規 | 稽核日誌、批次追溯 |

**演示**：
1. 儀表板看印章流程與 KPI。
2. 訂單 `SO-2511-001` → Allocate with FEFO → 顯示先取 5 天到期瑤柱批次。
3. 揀貨確認 → 自動配送單。
4. 出車 → 部分簽收（拒收原因）→ 退貨 QC 放行。
5. 濕度 Z-C 上載 `44.4%` → 警報自動解除、貨位恢復（可先展示超標隔離）。
6. 稽核日誌篩選 `entity=delivery`，匯出 CSV。
7. 切換 English 展示雙語。

---

## 6. 測試與驗證

- 自動化：`tests/e2e_test.py`，**210 個檢查**，涵蓋 6 角色 × 16 頁面、9 個越權寫入、主檔 CRUD、批次／損耗、訂單到出貨、濕度（含自動解除）、API、CSV、雙語、資料完整性。
- 報告：`docs/test-report.md`（逐條預期／實際結果）。
- 重跑：`tests/run-e2e.sh`（會建立獨立 `wms_e2e` 資料庫與 8098 埠，不影響示範資料）。
- 手動案例：`docs/test-cases.md`（TC-01 ~ TC-48）。
- 建議驗證順序：FEFO → 隔離 → 自動解除 → 簽收／退貨 → 權限 → 稽核。

---

## 7. 已知限制（寫進第 10 頁）

1. 濕度為**模擬**數據；`api/humidity.php` 可接收外部推送，但未接真實感測器（課程範圍外）。
2. 超標通知只有**站內通知**；郵件鉤子寫入 `logs/mail.log`，未有 SMTP。
3. 預訂單只做標記，未做到貨自動分配。
4. 未做併發壓測；單機示範用交易保證一致性。
5. 配送單列印用瀏覽器列印，未生成伺服器 PDF。
6. 濕度回落會**自動解除隔離**（原型設定）；嚴格審批可把 `AUTO_RELEASE_ON_RECOVERY` 設為 `false`。
7. 示範資料為虛構；圖片授權見 `assets/img/CREDITS.md`（CC BY-SA 4.0／CC0）。

---

## 8. 交接給下一位（按分工）

### 8.1 Ho Pik Ying — System Validation（第 9 頁）

- 起點：`docs/test-cases.md` + `docs/test-report.md`
- 要做：把 210 條自動化結果整理成 3–5 個代表案例（FEFO、濕度隔離／自動解除、部分簽收→退貨 QC、權限 403、資料完整性），填「預期／實際／狀態」。
- 可直接重跑：`tests/run-e2e.sh`（需 MAMP PHP 路徑；腳本已處理）。
- 證據截圖：`docs/screenshots/`（含中英文）。
- 注意：測試用獨立 `wms_e2e` 資料庫；示範資料不會被改動。

### 8.2 Caitlyn — System Evolution（第 10 頁）

- 起點：本文件第 7 節「已知限制」＋ `README.md` 限制章節。
- 可延伸：SMTP 真郵件、預訂單自動分配、真實感測器接入、PDF 配送單、成本／估值報表、併發優化。
- 開關：`app/config.php`（`AUTO_RELEASE_ON_RECOVERY`、`ALERT_EMAIL`、`INGEST_TOKEN`）。

### 8.3 Ocean — Requirement Engineering（第 1–3 頁）

- 起點：`docs/handover.md` 第 1 節覆蓋表、`README.md` 功能對照。
- 要點：說明與 PDF 技術方案的差異（PHP/MariaDB 而非 Flask/SQLite），以及 2 項部分完成（低庫存推送、郵件）。
- 系統邊界（Out of Scope）按課程文件陳述即可。

### 8.4 Qin Yitong — System Modeling（第 4–6 頁）

- Workflow：直接用儀表板印章流程截圖（`docs/screenshots/dashboard.png`）。
- Use Case：6 角色，Operator 做入庫／揀貨，Supervisor 關警報／QC。
- Sequence：`order_view` 的 FEFO 預覽 → 揀貨單 → 配送單，三步截圖即可畫順序圖。
- 狀態流：`draft → confirmed → allocated → picked → shipped → completed`。

### 8.5 下一位接手工程（任何組員）

1. 讀 `START-HERE.md` → `docs/handover.md`（本文件）。
2. 解壓 → 放到 htdocs → 匯入 SQL → 登入。
3. 先跑 `tests/run-e2e.sh` 確認環境正常。
4. 改東西的路徑：
   - 介面文字：`app/pages/*.php`、`app/layout.php`
   - 中文翻譯：`app/lang/zh_HK.php`、`zh_messages.php`、`zh_dynamic.php`
   - 業務邏輯：`app/stock.php`
   - 權限：`app/auth.php`
   - 配色／版面：`assets/app.css`
   - 資料表／示範資料：`database/wms.sql`
5. 改完跑 `tests/run-e2e.sh`，再重新截圖（可參考 `docs/screenshots/` 的尺寸設定）。

---

## 9. 檔案清單（交付包）

```
drygoods-wms/
├── START-HERE.md                  ← 先看這頁
├── README.md                      ← 安裝、功能、限制
├── index.php / lang.php           入口與語言切換
├── app/
│   ├── config.php                 DB、Token、開關
│   ├── db.php helpers.php auth.php layout.php
│   ├── i18n.php                  語言
│   ├── stock.php                 FEFO／隔離／揀貨／濕度自動解除
│   ├── lang/                     zh_HK.php、zh_messages.php、zh_dynamic.php
│   └── pages/                    23 個頁面
├── assets/                       Bootstrap、app.css、app.js、img/
├── api/humidity.php              感測器上傳（Token）
├── database/wms.sql              建庫＋示範資料（21 表）
├── docs/
│   ├── handover.md               本文件
│   ├── ppt-content-7-8.md        第 7、8 頁文字與講稿
│   ├── test-report.md            210 條測試結果
│   ├── test-cases.md             手動案例
│   ├── slide-07/08*.md           早期草稿（已被 ppt-content 取代）
│   └── screenshots/              16 張中英文截圖
└── tests/                        e2e_test.py、run-e2e.sh
```

---

## 10. 版本與變更摘要（給第 10 頁用）

| 日期 | 變更 |
|---|---|
| v0.1 | 建立資料庫、批次／FEFO／訂單／配送基本流程 |
| v0.2 | 濕度隔離、退貨 QC、報損、審計、RBAC |
| v0.3 | 通知中心、感測器 API、成本估值、短揀／部分出貨 |
| v0.4 | 繁體中文／English、Bootstrap 本地化、紙本賬簿視覺、香港海味照片 |
| v1.0 | 濕度回落自動解除、210 條測試全通過、交接文件與 PPT 素材 |

> 注意：示範資料、公司與人名均為虛構，只供課堂展示；照片授權見 `assets/img/CREDITS.md`。
