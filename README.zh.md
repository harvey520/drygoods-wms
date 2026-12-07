# HK Dried Seafood WMS — 香港海味乾貨倉庫管理系統（原型）

> 香港海味批發（瑤柱、花膠、海參、乾鮑、鹹魚、蝦米、蠔豉、冬菇）倉庫管理原型，對應課程需求文件中的 **Batch & Inventory / Delivery / Procurement / Picking / Humidity / RBAC**，
> 采用 XAMPP（Windows）或 MAMP（Apple 芯片 Mac）本机运行：**PHP 8 + MariaDB/MySQL + Bootstrap 5**，
> 不需要互联网，Bootstrap 的 CSS/JS 已经放在 `assets/` 里。

---

## 0. 文件導覽

- **第一次安裝／換電腦**：[docs/next-member-setup.md](docs/next-member-setup.md)（Windows／macOS 逐步說明）
- 完整交接：[docs/handover.md](docs/handover.md)
- 第 7、8 頁 PPT 文字：[docs/ppt-content-7-8.md](docs/ppt-content-7-8.md)

---

## 1. 五分钟跑起来

### 步骤 1：放对文件夹

| 系统 | 复制到 | 访问地址 |
|---|---|---|
| Windows + XAMPP | `C:\xampp\htdocs\drygoods-wms` | `http://localhost/drygoods-wms/` |
| Apple 芯片 Mac + MAMP | `/Applications/MAMP/htdocs/drygoods-wms` | `http://localhost:8888/drygoods-wms/` |

### 步骤 2：启动服务

- XAMPP Control Panel：Start **Apache** + **MySQL**
- MAMP：Start Servers（Apache 端口默认 8888，MySQL 端口 8889）

### 步骤 3：建库（二选一）

**方式 A（推荐，和 PPT 里说的一致）**：浏览器打开 `http://localhost/phpmyadmin`
→ Import → 选择 `database/wms.sql` → Go。建库、建表、演示数据一次完成。

**方式 B**：浏览器打开 `http://localhost/drygoods-wms/index.php?p=install`，点一次按钮即可。

### 步骤 4：登录

打开 `http://localhost/drygoods-wms/`，用下面的账号登录：

| 账号 | 密码 | 角色 | 能做什么 |
|---|---|---|---|
| `admin` | `admin123` | System Administrator | 全部功能、用户管理、审计日志 |
| `operator1` | `staff123` | Warehouse Operator | 入库、批次、拣货、出库、报损 |
| `supervisor1` | `staff123` | Warehouse Supervisor | 以上 + 湿度处理、退货 QC、隔离区 |
| `procurement1` | `staff123` | Procurement Specialist | 供应商、验收单、低库存报告 |
| `finance1` | `staff123` | Finance Staff | 库存/损耗报表（只读） |
| `compliance1` | `staff123` | Compliance Officer | 审计日志、批次追溯、报表（只读） |

### MAMP 需要改一处配置

MAMP 的 MySQL 默认 **端口 8889、root 密码 root**。打开 `app/config.php` 改两行：

```php
define('DB_PORT', '8889');
define('DB_PASS', 'root');
```

XAMPP 默认是 3306 + 空密码，不用改。

---

## 2. 需求 → 功能对照

| 需求编号 | 需求 | 在系统里的位置 | 状态 |
|---|---|---|---|
| A.1 | 批次 CRUD（批号/入库日/数量/品类/产地/年份，双单位） | `Batches & Stock`、`Products`；kg / 斤 自动换算 | 完成 |
| A.2 | 保质期管理、FEFO 建议、到期前 7 天提醒 | 批次页 FEFO 排序、到期徽章、Dashboard 提醒 | 完成 |
| A.3 | 储位绑定；湿度异常只隔离对应储位 | 传感器可选「单个储位」，只隔离该储位 | 完成 |
| A.4 | 人工报损并自动扣库存 | 批次详情页 `Write off stock` | 完成 |
| A.5 | 退货 QC 流程（通过入库 / 不合格报废） | `Returns QC` | 完成 |
| A.6 | 低库存提醒给采购 | Dashboard 低库存卡、`Inventory & Alerts` | 部分（只显示，未推送） |
| B.1 | 出库配送单（目的地/数量/批次/时间） | `Deliveries`（由拣货自动生成） | 完成 |
| B.2 | 配送状态：全部送达 / 部分签收 / 全部拒收 | `Deliveries` 签收表单 | 完成 |
| B.3 | 拒收原因 → 自动进入退货 QC 队列 | 签收时填原因，自动建 `returns` | 完成 |
| B.4 | 历史查询、导出、打印配送单 | 配送列表 + CSV + 浏览器打印 | 完成 |
| C.1 | 查看低库存/保质期提醒辅助采购 | Dashboard + 报表 | 完成 |
| C.2 | 记录供应商验收单 | `Supplier Receipts` | 完成 |
| D.1 | 生成 FEFO 拣货清单 | `Picking Lists`（按到期日排序、带储位） | 完成 |
| D.2 | 常规出入库 + 退货处理 | 批次、拣货、退货 QC | 完成 |
| E.1 | 接收湿度数据、按区域配置阈值 | `Humidity` 手动/模拟 + `api/humidity.php` 传感器接口 | 完成 |
| E.2 | 超阈值自动通知主管 | 站内通知中心 + 邮件钩子（未配 SMTP 时写 `logs/mail.log`） | 部分（无 SMTP） |
| E.3 | 告警关闭：解除隔离 / 记损失报废 | 告警卡 `Close alert`；湿度过低自动解除 | 完成 |
| E.4 | 完整审计日志，可查询导出 | `Audit Log`（所有写操作 + 登录） | 完成 |
| F.1 | 基于角色的访问控制 | 6 个角色，页面+权限矩阵 | 完成 |
| F.2 | 账号增改、停用 | `Users & Roles` | 完成 |

范围外（与需求文档一致）：IoT 硬件控制、司机排班/路线、第三方快递 API、客户自助登录、在线支付。

---

## 3. 五分鐘演示腳本

1. **Dashboard**：庫存總覽（瑤柱、花膠、海參、乾鮑…）、7 天內到期批次、隔離中的庫存、待 QC 退貨。
2. **Batches**：`Record inbound` 新增批次，数量用 **jin（斤）** 输入，保存后显示 kg，证明双单位换算。
3. **Orders**：打开 `SO-2511-001` → `Allocate with FEFO`，看 FEFO 预览（先到期的批次被优先选中，已过期批次的批次被跳过）。
4. **Picking**：打开拣货单 → `Confirm picking & create delivery`，库存扣减、配送单自动生成。
5. **Delivery**：`Mark as dispatched` → 在签收表把某行数量改小、选拒收原因 → `Record signature`，自动生成退货 QC 记录。
6. **Returns QC**：`Inspect` → `Passed — restock`，库存回到原批次；选 `Failed — scrap` 则记一条损耗。
7. **Humidity**：`Simulate high reading` → `Upload reading`，受影响的 bin 立即隔离、FEFO 无法分配；再上载低于门槛的读数，**警报会自动解除**。
8. **Audit log**：筛选 `entity=delivery`，刚才每一步都有记录，可 `Export CSV`。
9. **RBAC**：用 `compliance1` 登录，`Users & Roles` 返回 403，但审计日志可看。

---

## 4. 視覺設計

- 暖色「米紙 + 陶土紅 + 深褐」配色，避開一般 AI 模板的藍綠／深藍漸變。
- 登入頁用香港海味舖實景、儀表板與產品頁用瑤柱／花膠照片（本機檔案，離線可用）。
- 圖片授權：`assets/img/CREDITS.md`（Wikimedia Commons，CC BY-SA 4.0／CC0）。
- 介面提供繁體中文／English 切換，所有文字與訊息由 PHP 端翻譯。

---

## 5. 文件結構

```
drygoods-wms/
├── index.php                 前端控制器（路由：index.php?p=页面）
├── assets/                   Bootstrap 5.3 + Icons + 自定义样式（离线可用）
├── app/
│   ├── config.php            数据库、时区、换算常数、下拉选项
│   ├── db.php                PDO 连接 + 查询小工具
│   ├── helpers.php           CSRF、flash、格式化、分页、CSV、审计写入
│   ├── auth.php              登录、角色、权限矩阵
│   ├── layout.php            侧边栏/顶栏/告警徽章
│   ├── stock.php             核心业务：FEFO 分配、隔离、拣货确认、报废
│   └── pages/                每个页面一个文件（dashboard、batches、orders…）
├── api/humidity.php          模拟传感器上传接口（Token）
├── assets/img/               海味照片 + 授权说明
├── database/wms.sql          建库建表 + 演示数据（phpMyAdmin 导入）
├── tests/                    自动化测试脚本（内部测试包）
└── docs/                     交接文件、PPT 文字、截图、测试报告
```

## 6. 資料庫（21 張表）

`users` `zones` `bins` `products` `suppliers` `batches` `inventory_movements`
`orders` `order_items` `picking_lists` `picking_items` `deliveries` `delivery_items`
`returns` `losses` `humidity_readings` `humidity_alerts` `humidity_alert_bins`
`supplier_receipts` `notifications` `audit_log`

关键规则：

- 库存统一存 **kg**（`DECIMAL(12,3)`），展示时换算成斤：`1 斤 = 0.60478982 kg`。
- 批次有 `qty_kg`（在手）、`reserved_kg`（被订单占用）、`status`（available / isolated / quarantine / depleted / scrapped）。
- 任何库存变化都写 `inventory_movements`（正负数量 + 来源单据 + 操作人）。
- 任何写操作都写 `audit_log`（用户、动作、对象、详情、IP、时间）。

## 7. 感測器接口（可選演示）

```bash
curl -X POST http://localhost:8888/drygoods-wms/api/humidity.php \
  -H "X-API-Token: drygoods-sensor-2026" \
  -H "Content-Type: application/json" \
  -d '{"zone":"Z-C","bin":"C-01-01","humidity":78.5}'
```

- `bin` 可省略：省略时按区域传感器处理，只隔离该区域**有库存的储位**。
- Token 在 `app/config.php` 的 `INGEST_TOKEN`（默认 `drygoods-sensor-2026`）。
- 返回 JSON：`alert` / `alert_id` / `bins_isolated` / `message`。

## 8. 資料一致性規則（v2 加固）

| 規則 | 位置 |
|---|---|
| 批次数量不可低于已预留量，且 `qty_kg ≥ reserved_kg ≥ 0`（数据库 CHECK 约束） | `batch_form.php` + `batches` 表 |
| 拣货前再次校验批次状态与储位隔离，隔离期间无法扣减库存 | `stock.php::confirm_picking()` |
| 签收/调度幂等：已签收的配送单重放请求直接拒绝，不产生重复退货 | `delivery_view.php` |
| 关警只释放本告警登记的储位，且被其他未关闭告警覆盖的储位保持隔离 | `stock.php::resolve_humidity_alert()` |
| 退货回库若原储位仍隔离，批次保持 `isolated`，不会偷偷变回可拣 | `returns.php` |
| 同一储位/区域已有未关闭告警时，新读数并入原告警，不重复开单 | `stock.php::record_humidity()` |
| 库存口径统一：在手 / 已预留 / 已过期 / 隔离中 / 可拣（free） | `stock.php::product_stock()` |

## 9. 已知限制（寫進 PPT 的 Current limitations）

1. 湿度数据是**模拟**的：`Humidity` 页手动录入、`api/humidity.php` 推送或按“Simulate high reading”生成，没有接真实传感器（需求 E 范围外）。
2. 超阈值告警写站内通知并调用邮件钩子；本机没有 SMTP，邮件只记录在 `logs/mail.log`。
3. 预订单只做标记，不做“到货自动分配”。
4. 单据打印使用浏览器打印（`@media print`），未生成 PDF 服务器端文件。
5. 未做并发控制与压力测试；库存扣减用行级事务保证单机演示一致性。

## 10. 測試與驗證

- 自動化測試腳本：[tests/e2e_test.py](tests/e2e_test.py)（210 個檢查，涵蓋 6 個角色權限、全部業務流程、API、匯出、雙語、資料完整性）
- 測試報告（含全部用例與結果）：[docs/test-report.md](docs/test-report.md)
- 一鍵重跑（使用獨立庫 `wms_e2e`，不影響示範資料）：`tests/run-e2e.sh`

## 11. 常見問題

| 现象 | 处理 |
|---|---|
| 打开就提示 Database connection failed | 确认 MySQL 已启动；核对 `app/config.php` 的端口/密码 |
| 登录后提示 Session expired（419） | 刷新登录页重新提交；确认 PHP 的 session 目录可写 |
| 页面没有样式 | 确认 `assets/` 目录完整（Bootstrap 已本地化，不依赖 CDN） |
| 想重置演示数据 | 重新导入 `database/wms.sql`，或访问 `index.php?p=install` 点 Reset |
