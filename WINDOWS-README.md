# Windows（XAMPP）啟動說明

> 這個壓縮包是 **Windows 用的完整版本**：前端、後端、資料庫、文件、測試都在內。
> 不需要 Node.js、不需要 composer、不需要 build。

## 1. 五步啟動

1. 解壓，把整個 `drygoods-wms` 放到：
   ```
   C:\xampp\htdocs\drygoods-wms
   ```
2. 開啟 **XAMPP Control Panel**，按 Start：
   - Apache
   - MySQL
3. 建資料庫（二選一）：
   - 開 http://localhost/phpmyadmin → Import → 選 `database/wms.sql` → Go
   - 或開 http://localhost/drygoods-wms/index.php?p=install → 按建立
4. 開：
   ```
   http://localhost/drygoods-wms/
   ```
5. 登入：`admin` / `admin123`

## 2. 設定（通常不用改）

`app/config.php` 的預設值就是 XAMPP：

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_USER', 'root');
define('DB_PASS', '');
```

若你的 MySQL 有密碼或不同埠，只改 `DB_PASS` / `DB_PORT`。

## 3. 啟動後檢查

| 檢查 | 預期 |
|---|---|
| 登入頁 | 左側有香港海味舖照片 |
| 儀表板 | 4 個 KPI、印章流程、低庫存 |
| 產品頁 | 8 個海味產品 |
| 批次頁 | 12 個批次 |
| 濕度頁 | Z-C 有 1 個未處理警報 |
| 語言 | 右上角可切 English／中文 |

## 4. 帳號

| 帳號 | 密碼 | 角色 |
|---|---|---|
| admin | admin123 | 系統管理員 |
| supervisor1 | staff123 | 倉庫主管 |
| operator1 | staff123 | 操作員 |
| procurement1 | staff123 | 採購 |
| finance1 | staff123 | 財務 |
| compliance1 | staff123 | 合規 |

## 5. 測試

- 手動測試清單：`docs/next-member-setup.md` 第 7 節
- 自動化測試：`tests/` 與 `docs/test-report.md`（210 條）
  - `tests/run-e2e.sh` 原本是 macOS／MAMP 路徑；Windows 請用 Git Bash／WSL 並修改腳本內路徑，或直接使用手動清單。
  - 最簡單的方式：照第 7 節的 A～E 階段逐項打勾。

## 6. 常見錯誤

| 錯誤 | 處理 |
|---|---|
| `Database connection failed` | MySQL 未啟動，或 `app/config.php` 的埠／密碼不符 |
| `Reference 'on_hand' not supported` | 你用的是舊版；用本壓縮包的 `app/pages/dashboard.php` 覆蓋 |
| `403 Forbidden` | 確認沒有把 `app/.htaccess` 複製到專案根目錄 |
| 登入後 419 | 重新整理登入頁再提交；確認 PHP session 目錄可寫 |
| 沒有樣式／破圖 | `assets/` 與 `assets/img/` 要完整 |
| 開啟 localhost 看到別的網站 | 要加 `/drygoods-wms/` 路徑 |

## 7. 安全提醒

`app/`、`database/`、`logs/` 都有 `.htaccess` 拒絕直鏈。
若 Apache 的 `AllowOverride` 是 `None`，這些規則不會生效；正式部署請把 `database/` 移出網站根目錄，或設定 `AllowOverride All`。

## 8. 文件索引

- `START-HERE.md`：最短快速開始
- `docs/next-member-setup.md`：Windows／macOS 完整安裝與測試
- `docs/windows-compatibility.md`：這次修正的 MariaDB 相容性問題
- `docs/handover.md`：交接、架構、限制、分工
- `docs/ppt-content-7-8.md`：第 7、8 頁 PPT 文字
