# 下一手組員指南：Windows／macOS 安裝、匯入前後端與下一步測試

>
> - **提交版** `HK-Dried-Seafood-WMS-submission.zip`：只有系統本體與文件（沒有測試程式）
>



這是一個 **PHP 伺服器端渲染**的網站：

- **前端** = `assets/`（Bootstrap、CSS、JS、圖片）＋ `app/pages/*.php` 產生的 HTML
- **後端** = `app/*.php`（PHP 8）＋ `api/humidity.php`
- **資料庫** = `database/wms.sql`（21 張表＋示範資料）

所以「匯入前端後端」實際上只有三件事：

1. 把**整個資料夾**放到 Apache 的網站根目錄（`htdocs`）
2. 匯入 `database/wms.sql`
3. 用瀏覽器開啟 URL



---

## 1. 環境需求

| 項目 | 需求 |
|---|---|
| 作業系統 | Windows 10/11 或 macOS（Apple 晶片／Intel 皆可） |
| 伺服器 | **XAMPP**（Windows 建議）或 **MAMP**（macOS 建議） |
| PHP | 7.4 ～ 8.3（XAMPP／MAMP 內建即可） |
| 資料庫 | MariaDB 10.4+ 或 MySQL 8 |
| 瀏覽器 | Chrome／Edge／Safari |
| 網路 | 不需要（Bootstrap、字體、圖片都在本機） |

---

## 2. Windows + XAMPP（建議路徑）

### 2.1 安裝與啟動

1. 安裝 XAMPP（含 Apache、MySQL、PHP、phpMyAdmin）
2. 開啟 **XAMPP Control Panel**
3. 按 **Start**：`Apache`、`MySQL`
4. 兩個模組都變綠燈才繼續

### 2.2 放檔案

1. 解壓 `HK-Dried-Seafood-WMS-*.zip`
2. 把內層 `drygoods-wms` 整個資料夾複製到：
   ```
   C:\xampp\htdocs\drygoods-wms
   ```
3. 確認 `C:\xampp\htdocs\drygoods-wms\index.php` 存在

### 2.3 建資料庫（三選一）

**方法 A：phpMyAdmin（最直觀）**

1. 開 http://localhost/phpmyadmin
2. 左側不用先建庫 → 上方 **Import**
3. 選擇 `C:\xampp\htdocs\drygoods-wms\database\wms.sql`
4. 按 **Go**／**Import**
5. 左側應出現 `drygoods_wms`，內有 21 張表

**方法 B：一鍵安裝頁**

1. 先確認 MySQL 已啟動
2. 開 http://localhost/drygoods-wms/index.php?p=install
3. 按「Create database and load demo data」
4. 完成後開 http://localhost/drygoods-wms/

**方法 C：命令列**

```bat
cd C:\xampp\htdocs\drygoods-wms
C:\xampp\mysql\bin\mysql -u root < database\wms.sql
```

### 2.4 設定（通常不用改）

`app/config.php` 預設值就是 XAMPP：

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_USER', 'root');
define('DB_PASS', '');
```

若你的 MySQL 有設密碼，改 `DB_PASS`；若用 3307 埠，改 `DB_PORT`。

### 2.5 開啟

- 網址：**http://localhost/drygoods-wms/**
- 帳號：`admin` / `admin123`
- 應看到登入頁（左側是香港海味舖照片）

---

## 3. macOS + MAMP（建議路徑）

### 3.1 啟動

1. 開啟 **MAMP** → **Start Servers**
2. 預設：Apache `8888`、MySQL `8889`
3. 兩個燈號都綠才繼續

### 3.2 放檔案

```bash
# 解壓後把整個資料夾複製到 MAMP 的 htdocs
cp -R ~/Downloads/drygoods-wms /Applications/MAMP/htdocs/
ls /Applications/MAMP/htdocs/drygoods-wms/index.php
```

### 3.3 改資料庫設定（MAMP 必改）

編輯 `app/config.php`：

```php
define('DB_PORT', '8889');   // MAMP 預設
define('DB_PASS', 'root');   // MAMP 預設 root/root
```

`DB_HOST` 保持 `127.0.0.1`、`DB_USER` 保持 `root`。

### 3.4 建資料庫

**方法 A：phpMyAdmin**

1. 開 http://localhost:8888/phpMyAdmin5/（或 MAMP 首頁的 phpMyAdmin）
2. 上方 **Import** → 選 `database/wms.sql` → **Go**

**方法 B：一鍵安裝**

開 http://localhost:8888/drygoods-wms/index.php?p=install → 按建立。

**方法 C：命令列**

```bash
/Applications/MAMP/Library/bin/mysql80/bin/mysql -uroot -proot -h127.0.0.1 -P8889 \
  < /Applications/MAMP/htdocs/drygoods-wms/database/wms.sql
```

### 3.5 權限（若出現 403 或無法寫入）

```bash
chmod -R u+rwX,go+rX /Applications/MAMP/htdocs/drygoods-wms
```

### 3.6 開啟

- 網址：**http://localhost:8888/drygoods-wms/**
- 帳號：`admin` / `admin123`

> 若 Apache 是 80 埠，則是 `http://localhost/drygoods-wms/`；請以 MAMP 首頁顯示的埠為準。

---

## 4. macOS + XAMPP（可選）

1. 安裝 XAMPP for OS X，放檔案到 `/Applications/XAMPP/xamppfiles/htdocs/drygoods-wms`
2. XAMPP Manager 啟動 Apache／MySQL
3. `app/config.php` 用 XAMPP 預設（3306、空密碼）
4. 開 http://localhost/drygoods-wms/

> 少數 macOS 的 XAMPP 需要 `sudo` 啟動 80 埠；若不想用 sudo，直接用 MAMP 的 8888。

---

## 5. 前後端檔案在哪裡（改東西看這裡）

```
drygoods-wms/
├── index.php              後端入口（所有請求進來這裡）
├── lang.php               語言切換
├── app/
│   ├── config.php         資料庫、Token、開關（AUTO_RELEASE_ON_RECOVERY）
│   ├── db.php             PDO 連線
│   ├── helpers.php        CSRF、flash、日期、CSV、審計
│   ├── auth.php           登入、6 角色權限
│   ├── i18n.php           中英翻譯
│   ├── layout.php         側欄／頂欄／通知鈴
│   ├── stock.php          FEFO、隔離、揀貨、濕度自動解除
│   ├── lang/              中文詞庫與訊息規則
│   └── pages/             23 個頁面（畫面＋表單處理）
├── assets/
│   ├── bootstrap.*        前端框架（本地檔）
│   ├── app.css            版面與配色（紙本賬簿風）
│   ├── app.js             小互動（換算、確認對話框）
│   └── img/               香港海味照片＋授權
├── api/humidity.php       感測器上傳接口（Token）
├── database/wms.sql       建庫＋21 張表＋示範資料
├── docs/                  交接、PPT 文字、截圖
└── tests/                 自動化測試（只有完整版有）
```

**常見修改位置**

| 想改 | 改哪裡 |
|---|---|
| 畫面文字／表單 | `app/pages/*.php` |
| 中文翻譯 | `app/lang/zh_HK.php`、`zh_messages.php`、`zh_dynamic.php` |
| 業務規則（FEFO／隔離／揀貨） | `app/stock.php` |
| 角色權限 | `app/auth.php` |
| 配色／版面 | `assets/app.css` |
| 資料表／示範資料 | `database/wms.sql` |
| 濕度自動解除開關 | `app/config.php` 的 `AUTO_RELEASE_ON_RECOVERY` |

---

## 6. 開啟後先做 6 個「環境驗證」

| # | 檢查 | 預期 |
|---|---|---|
| 1 | 登入頁 | 左側看到海味舖照片、標題「登入」 |
| 2 | 登入 `admin` / `admin123` | 進入儀表板，看到 4 個 KPI 與印章流程 |
| 3 | 圖片與樣式 | 儀表板頂部有瑤柱照片；沒有破圖 |
| 4 | 資料庫 | 產品頁有 **8 件**、批次頁有 **12 個批次** |
| 5 | 語言 | 右上角切 English，再切回中文 |
| 6 | 權限 | 登出後用 `operator1` / `staff123`，`使用者與角色` 應回 403 |

任何一項不符，先看第 10 節疑難排解。

---


---

## 8. 重設示範資料（每次測試前）

**Windows**

```bat
cd C:\xampp\htdocs\drygoods-wms
C:\xampp\mysql\bin\mysql -u root < database\wms.sql
```

**macOS**

```bash
/Applications/MAMP/Library/bin/mysql80/bin/mysql -uroot -proot -h127.0.0.1 -P8889 \
  < /Applications/MAMP/htdocs/drygoods-wms/database/wms.sql
```

或開 `index.php?p=install` 按「Reset and reload demo data」（會清空現有資料）。

重設後：8 產品、12 批次、1 個未處理濕度警報、6 個帳號。

---

## 11. 帳號表

| 帳號 | 密碼 | 角色 |
|---|---|---|
| `admin` | `admin123` | 系統管理員 |
| `supervisor1` | `staff123` | 倉庫主管 |
| `operator1` | `staff123` | 倉庫操作員 |
| `procurement1` | `staff123` | 採購專員 |
| `finance1` | `staff123` | 財務 |
| `compliance1` | `staff123` | 合規主任 |

---

## 12. 交接文件索引

| 文件 | 用途 |
|---|---|
| `START-HERE.md` | 最短的快速開始 |
| `docs/handover.md` | 完整交接（PDF 對照、架構、限制、逐人分工） |
| `docs/ppt-content-7-8.md` | 第 7、8 頁 PPT 文字與講稿 |
| `docs/next-member-setup.md` | 本文件（安裝＋測試） |
| `docs/screenshots/` | 中英文介面截圖（可作測試對照） |

> 示範資料、公司與人名均為虛構；照片授權見 `assets/img/CREDITS.md`。
