# Windows（XAMPP）相容性檢查報告

- 目的：確認同一份 PHP 程式能在 **Windows + XAMPP（MariaDB）** 完整開啟，不只在你本機的 **macOS + MAMP（MySQL 8）** 正常。
- 結論：已完成檢查與修正，目前專案即為 Windows 相容版本；回歸測試 210/210 通過。
- 重要觀念：問題不是「Mac 檔案在 Windows 出錯」，而是 **MySQL 與 MariaDB 的 SQL 差異**。

---

## 1. 已修正的相容性問題

| # | 檔案 | 原本寫法 | 問題 | 修正 |
|---|---|---|---|---|
| 1 | `app/pages/dashboard.php` | `HAVING on_hand < …`、`ORDER BY (… - on_hand)`（`on_hand` 是 `SUM()` 別名） | MariaDB 回報 `1247 Reference 'on_hand' not supported`，登入後儀表板白屏 | 改成 derived table：先在內層算出 `on_hand`，外層再比較 |
| 2 | `app/pages/reports.php` | `ORDER BY kg`（`kg` 是 `SUM()` 別名） | MariaDB 對聚合別名較嚴格 | 改成 `ORDER BY COALESCE(SUM(...),0) DESC` |
| 3 | `app/pages/losses.php` | `ORDER BY kg`（同上） | 同上 | 改成 `ORDER BY SUM(qty_kg) DESC` |
| 4 | `app/pages/reports.php`、`app/pages/zones.php` | `GROUP BY d.id` 卻選取 `o.order_no`、`z.code` 等 | 嚴格 `ONLY_FULL_GROUP_BY` 環境可能拒絕 | 把相關欄位補進 `GROUP BY` |
| 5 | `app/stock.php` | 單一 `UPDATE` 同時改 `qty_kg`、`reserved_kg`、`status` | 依賴「由左至右」的賦值順序，跨資料庫不完全保證 | 拆成兩個 `UPDATE`（先數量、再狀態） |
| 6 | `app/stock.php` | `file_put_contents(__DIR__.'/../logs/mail.log')` | 全新解壓時沒有 `logs/`，郵件記錄會靜默失敗 | 自动建立 `logs/` 目錄後再寫入 |
| 7 | `logs/.htaccess` | 無 | 若 Apache 允許 `.htaccess`，`mail.log` 可能被直接下載 | 新增 `Require all denied` |

> 若組員手上是舊版解壓檔，只要用目前專案中的這 6 個檔案覆蓋即可，**不需要重新匯入資料庫**：
> `app/pages/dashboard.php`、`app/pages/reports.php`、`app/pages/losses.php`、`app/pages/zones.php`、`app/stock.php`、`logs/.htaccess`

---

## 2. 已全面檢查的項目

### SQL（重點）

- 所有 `HAVING`：只有儀表板低庫存用到聚合別名，已改寫；其餘使用完整聚合表達式。
- 所有 `ORDER BY`：不再使用聚合別名；`ORDER BY expiry_date IS NULL` 這類寫法 MySQL／MariaDB 都支援。
- `GROUP BY`：主要查詢都以主鍵分組；報表與區域頁已把 join 出來的欄位補進 `GROUP BY`。
- 未使用任何 MySQL 專屬語法：`JSON_*`、`REGEXP`、`GROUP_CONCAT`、`ROW_NUMBER`、`WITH`、`ON DUPLICATE KEY`、`FOR UPDATE`。
- 使用中的函式 `COALESCE`、`IF`、`GREATEST`、`DATE_ADD`、`DATE_SUB`、`CASE`、`COUNT(DISTINCT …)`：兩個資料庫都支援。
- `CHECK` 約束：MySQL 8.0.16+ 與 MariaDB 10.2+ 都支援；示範資料符合約束。

### PHP（Windows 的 XAMPP 可能是 PHP 8.1／8.2）

- 全專案以 **PHP 7.4 與 8.3** 兩套 `php -l` 檢查，無語法錯誤。
- 沒有使用 PHP 8 才有的函式（`str_contains`、`str_starts_with` 已移除）。
- 沒有 `shell_exec`、`exec`、`chmod` 等平台相關呼叫。
- 路徑全部用 `__DIR__`／相對路徑，Windows 的反斜線不影響。
- Session 目錄不可寫時有 `sys_get_temp_dir()` 後備。

### Windows 專屬注意

| 項目 | 狀態 |
|---|---|
| 資料庫連線 | `app/config.php` 預設 `3306`、`root`、空密碼，符合 XAMPP |
| Apache `.htaccess` | `app/`、`database/`、`logs/` 都有拒絕直鏈規則（需 `AllowOverride` 生效） |
| 檔案大小寫 | Windows 不敏感；程式沒有依賴大小寫的檔案載入 |
| 換行／編碼 | UTF-8，LF；PHP 不介意 CRLF |
| 圖片與 Bootstrap | 全部本地檔，離線可用 |
| 目錄權限 | Windows 不需要 `chmod`；`logs/` 會自動建立 |

---

## 3. Windows 開啟步驟（最短版）

1. 把整個 `drygoods-wms` 放到 `C:\xampp\htdocs\drygoods-wms`
2. XAMPP 啟動 **Apache** + **MySQL**
3. `http://localhost/phpmyadmin` → Import → `database/wms.sql`
4. 開 `http://localhost/drygoods-wms/`
5. 用 `admin` / `admin123` 登入
6. 若 MySQL 不是 3306 或有密碼，改 `app/config.php`

完整圖文步驟見 `docs/next-member-setup.md`。

---

## 4. 驗證方式

### 快速驗證（3 分鐘）

1. 登入 → 儀表板（這次錯誤的位置）應正常顯示 KPI 與低庫存
2. 開 `報表` → 三個 CSV 匯出都能下載
3. 開 `庫存損耗`、`區域與貨位` 頁
4. 做一次「訂單 → FEFO 分配 → 揀貨」確認庫存扣減
5. 濕度頁上載低於門檻讀數，確認警報自動解除

### 自動化回歸

```bash
tests/run-e2e.sh
```

本次修正後已重跑：**210 檢查、210 通過、0 失敗**。

---

## 5. 仍要注意的地方

1. **資料庫帳密不同**：MAMP 是 `8889`／`root`；XAMPP 是 `3306`／空密碼。這是環境設定，不是程式錯誤。
2. **`AllowOverride` 關閉時**：`.htaccess` 不會生效，`database/wms.sql` 可能可被直接下載；正式部署請把 `database/` 移出網站根目錄，或在 Apache 啟用 `AllowOverride All`。
3. **Linux 主機**：檔名與資料表名大小寫需一致（目前 Mac／Windows 都不敏感）。
4. **舊版快取**：替換檔案後請按 `Ctrl + F5`，避免瀏覽器用舊的 JS/CSS。

---

## 6. 如果再有錯誤

把以下三樣貼給 Harvey：

1. 瀏覽器顯示的 `Fatal error` 全文（含 `SQLSTATE` 與檔案行號）
2. 你使用的是 XAMPP 還是 MAMP
3. 在 phpMyAdmin 執行 `SELECT VERSION();` 的結果

有了這三項，就能判斷是 PHP、MySQL 還是 MariaDB 的差異。
