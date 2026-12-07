# START HERE — 香港海味乾貨倉庫管理系統（HK Dried Seafood WMS）

> 這是課程專案的最終交付包。**先看這頁，再看** [docs/handover.md](docs/handover.md)。

## 一句話

一套給香港海味批發商使用的網頁倉庫系統：批次入庫、FEFO 揀貨、訂單分配、送貨簽收、退貨 QC、濕度監控（含自動解除）、報損、審計與角色權限，支援**繁體中文／English** 切換。

## 立即開啟（本機已安裝）

- 網址：**http://localhost:8888/drygoods-wms/**
- 帳號：`admin` / `admin123`（其他角色見下方）
- 服務：MAMP Apache 8888、MySQL 8889（若停了，雙擊桌面 `Start-DryGoods-WMS.command`）

| 帳號 | 密碼 | 角色 |
|---|---|---|
| `admin` | `admin123` | 系統管理員（全部權限） |
| `supervisor1` | `staff123` | 倉庫主管（關閉警報、退貨 QC） |
| `operator1` | `staff123` | 倉庫操作員（入庫、揀貨、送貨） |
| `procurement1` | `staff123` | 採購（供應商、低庫存） |
| `finance1` | `staff123` | 財務（只讀報表） |
| `compliance1` | `staff123` | 合規（稽核、批次追溯） |

## 換電腦開啟（Windows XAMPP）

1. 把整個資料夾放到 `C:\xampp\htdocs\drygoods-wms`
2. Start Apache + MySQL
3. phpMyAdmin 匯入 `database/wms.sql`（或開 `index.php?p=install` 一鍵安裝）
4. 開 `http://localhost/drygoods-wms/`，用 `admin` / `admin123` 登入
5. XAMPP 預設 3306／空密碼，`app/config.php` 不用改；MAMP 要改 8889／`root`

## 五分鐘演示路線

1. 儀表板：印章式流程（入庫 → 已確認 → FEFO → 揀貨 → 送貨 → 退貨 QC）
2. 訂單 `SO-2511-001` → **Allocate with FEFO**（先取 5 天到期瑤柱批次）
3. 揀貨單 → 確認揀貨 → 自動產生送貨單
4. 送貨單 → 出車 → 部分簽收（填拒收原因）→ 自動退貨
5. 退貨 QC → 放行回庫
6. 濕度監控 → Z-C 選「全區」→ 輸入 `44.4` → 警報自動解除、貨位恢復
7. 稽核記錄 → 篩選／匯出 CSV

## 檔案導覽

| 位置 | 內容 |
|---|---|
| `app/` | 後端：頁面、服務邏輯、RBAC、i18n |
| `assets/` | 前端：Bootstrap、CSS、JS、圖片 |
| `database/wms.sql` | 建庫建表＋示範資料（一鍵匯入） |
| `docs/next-member-setup.md` | **Windows／macOS 安裝與下一步測試** |
| `docs/windows-compatibility.md` | Windows（XAMPP／MariaDB）相容性檢查與修正 |
| `WINDOWS-README.md` | Windows 五步啟動與檢查 |
| `docs/handover.md` | 完整交接文件（PDF 對照、分工） |
| `docs/ppt-content-7-8.md` | 第 7、8 頁 PPT 文字與講稿 |
| `docs/test-report.md` | 210 條自動化測試結果 |
| `tests/` | 可重跑的自動化測試 |
| `api/humidity.php` | 模擬感測器上傳接口 |

## 常用指令

```bash
# 重設示範資料
mysql -uroot -proot -h127.0.0.1 -P8889 < database/wms.sql

# 重跑全套測試（用獨立資料庫，不影響示範資料）
tests/run-e2e.sh
```
