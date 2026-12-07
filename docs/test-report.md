# 全功能與權限測試報告

- 執行時間：2026-11-15 17:14
- 執行環境：MAMP（PHP 8.3 CLI server + MySQL 8.0）、獨立測試資料庫 `wms_e2e`（不影響示範資料）
- 測試腳本：`tests/e2e_test.py`（210 個檢查）
- 結果：**210 / 210 通過**，失敗 0 個

## 測試範圍

1. 登入與工作階段：匿名導向、錯誤密碼、停用帳號、CSRF。
2. 角色權限矩陣：6 個角色 × 16 個頁面，以及 9 個越權寫入嘗試。
3. 主檔 CRUD：產品、供應商、使用者（新增／修改／刪除保護／停用／驗證）。
4. 批次與損耗：kg/斤換算、批號重複、到期日、報損、低於預留量攔截。
5. 訂單到出庫：建單→確認→FEFO→揀貨→配送→簽收→退貨 QC（含部分揀貨、短揀、重放防護）。
6. 濕度監控：區域／貨位讀數、隔離、重複讀數合併、手動關閉、**濕度回落自動解除**、報廢、稽核。
7. API 與匯出：感測器 Token、未知區域、CSV、稽核 CSV。
8. 雙語：預設繁中、切換英文、無中文殘留、切回繁中。
9. 資料完整性：庫存流水對帳、預留對帳、配送明細平衡、無負庫存、無超揀。

## 結果摘要

| 模組 | 檢查數 | 通過 |
|---|---|---|
| API | 6 | 6 |
| Audit | 1 | 1 |
| Auth | 4 | 4 |
| Batch | 7 | 7 |
| Data | 2 | 2 |
| Delivery | 6 | 6 |
| Export | 6 | 6 |
| FEFO | 5 | 5 |
| Humidity | 20 | 20 |
| Integrity | 6 | 6 |
| Isolation | 2 | 2 |
| Loss | 2 | 2 |
| Notification | 2 | 2 |
| Order | 5 | 5 |
| Picking | 4 | 4 |
| Product | 6 | 6 |
| RBAC | 96 | 96 |
| RBAC write | 10 | 10 |
| Return | 4 | 4 |
| Security | 3 | 3 |
| Supplier | 3 | 3 |
| User | 4 | 4 |
| Zone | 2 | 2 |
| i18n | 4 | 4 |
| **合計** | **210** | **210** |

## 關鍵驗證證據

- FEFO：取最早到期批次，跳過過期與隔離貨位。
- 隔離：貨位感測器只鎖該貨位；區域感測器鎖該區有庫存貨位。
- **濕度回落**：上載低於門檻的讀數後，警報自動以 `auto_released` 結案、貨位解除隔離、批次恢復可用、寫入稽核並通知主管。
- 簽收：全簽完成訂單、部分簽收自動退貨、重放被拒。
- 退貨 QC：放行入庫、報廢記損耗、不可重複處理。
- API：無/錯 Token 401、未知區域 422、正常讀數 200。
- 完整性：流水差異 0、預留差異 0、負庫存 0、超揀 0。

## 全部測試用例

| ID | 模組 | 用例 | 預期 | 實際 | 結果 |
|---|---|---|---|---|---|
| A01 | Auth | Anonymous user is redirected to login | 302 | 302 | PASS |
| A02 | Auth | Admin can open dashboard | 200 | 200 | PASS |
| A03 | Auth | Wrong password keeps the session anonymous | 302 | 302 | PASS |
| A04 | Auth | Deactivated account cannot sign in | 302 | 302 | PASS |
| A05 | Security | POST without CSRF token is refused (419) | 419 | 419 | PASS |
| A11 | RBAC | admin → dashboard | 200 | 200 | PASS |
| A12 | RBAC | admin → batches | 200 | 200 | PASS |
| A13 | RBAC | admin → products | 200 | 200 | PASS |
| A14 | RBAC | admin → orders | 200 | 200 | PASS |
| A15 | RBAC | admin → picking | 200 | 200 | PASS |
| A16 | RBAC | admin → deliveries | 200 | 200 | PASS |
| A17 | RBAC | admin → returns | 200 | 200 | PASS |
| A18 | RBAC | admin → losses | 200 | 200 | PASS |
| A19 | RBAC | admin → zones | 200 | 200 | PASS |
| A20 | RBAC | admin → humidity | 200 | 200 | PASS |
| A21 | RBAC | admin → suppliers | 200 | 200 | PASS |
| A22 | RBAC | admin → receipts | 200 | 200 | PASS |
| A23 | RBAC | admin → users | 200 | 200 | PASS |
| A24 | RBAC | admin → audit | 200 | 200 | PASS |
| A25 | RBAC | admin → reports | 200 | 200 | PASS |
| A26 | RBAC | admin → notifications | 200 | 200 | PASS |
| A27 | RBAC | supervisor1 → dashboard | 200 | 200 | PASS |
| A28 | RBAC | supervisor1 → batches | 200 | 200 | PASS |
| A29 | RBAC | supervisor1 → products | 200 | 200 | PASS |
| A30 | RBAC | supervisor1 → orders | 200 | 200 | PASS |
| A31 | RBAC | supervisor1 → picking | 200 | 200 | PASS |
| A32 | RBAC | supervisor1 → deliveries | 200 | 200 | PASS |
| A33 | RBAC | supervisor1 → returns | 200 | 200 | PASS |
| A34 | RBAC | supervisor1 → losses | 200 | 200 | PASS |
| A35 | RBAC | supervisor1 → zones | 200 | 200 | PASS |
| A36 | RBAC | supervisor1 → humidity | 200 | 200 | PASS |
| A37 | RBAC | supervisor1 → suppliers | 200 | 200 | PASS |
| A38 | RBAC | supervisor1 → receipts | 200 | 200 | PASS |
| A39 | RBAC | supervisor1 → users | 403 | 403 | PASS |
| A40 | RBAC | supervisor1 → audit | 200 | 200 | PASS |
| A41 | RBAC | supervisor1 → reports | 200 | 200 | PASS |
| A42 | RBAC | supervisor1 → notifications | 200 | 200 | PASS |
| A43 | RBAC | operator1 → dashboard | 200 | 200 | PASS |
| A44 | RBAC | operator1 → batches | 200 | 200 | PASS |
| A45 | RBAC | operator1 → products | 200 | 200 | PASS |
| A46 | RBAC | operator1 → orders | 200 | 200 | PASS |
| A47 | RBAC | operator1 → picking | 200 | 200 | PASS |
| A48 | RBAC | operator1 → deliveries | 200 | 200 | PASS |
| A49 | RBAC | operator1 → returns | 200 | 200 | PASS |
| A50 | RBAC | operator1 → losses | 200 | 200 | PASS |
| A51 | RBAC | operator1 → zones | 200 | 200 | PASS |
| A52 | RBAC | operator1 → humidity | 200 | 200 | PASS |
| A53 | RBAC | operator1 → suppliers | 200 | 200 | PASS |
| A54 | RBAC | operator1 → receipts | 200 | 200 | PASS |
| A55 | RBAC | operator1 → users | 403 | 403 | PASS |
| A56 | RBAC | operator1 → audit | 403 | 403 | PASS |
| A57 | RBAC | operator1 → reports | 200 | 200 | PASS |
| A58 | RBAC | operator1 → notifications | 200 | 200 | PASS |
| A59 | RBAC | finance1 → dashboard | 200 | 200 | PASS |
| A60 | RBAC | finance1 → batches | 200 | 200 | PASS |
| A61 | RBAC | finance1 → products | 200 | 200 | PASS |
| A62 | RBAC | finance1 → orders | 200 | 200 | PASS |
| A63 | RBAC | finance1 → picking | 403 | 403 | PASS |
| A64 | RBAC | finance1 → deliveries | 200 | 200 | PASS |
| A65 | RBAC | finance1 → returns | 200 | 200 | PASS |
| A66 | RBAC | finance1 → losses | 200 | 200 | PASS |
| A67 | RBAC | finance1 → zones | 403 | 403 | PASS |
| A68 | RBAC | finance1 → humidity | 403 | 403 | PASS |
| A69 | RBAC | finance1 → suppliers | 403 | 403 | PASS |
| A70 | RBAC | finance1 → receipts | 403 | 403 | PASS |
| A71 | RBAC | finance1 → users | 403 | 403 | PASS |
| A72 | RBAC | finance1 → audit | 403 | 403 | PASS |
| A73 | RBAC | finance1 → reports | 200 | 200 | PASS |
| A74 | RBAC | finance1 → notifications | 200 | 200 | PASS |
| A75 | RBAC | compliance1 → dashboard | 200 | 200 | PASS |
| A76 | RBAC | compliance1 → batches | 200 | 200 | PASS |
| A77 | RBAC | compliance1 → products | 200 | 200 | PASS |
| A78 | RBAC | compliance1 → orders | 200 | 200 | PASS |
| A79 | RBAC | compliance1 → picking | 403 | 403 | PASS |
| A80 | RBAC | compliance1 → deliveries | 200 | 200 | PASS |
| A81 | RBAC | compliance1 → returns | 200 | 200 | PASS |
| A82 | RBAC | compliance1 → losses | 200 | 200 | PASS |
| A83 | RBAC | compliance1 → zones | 403 | 403 | PASS |
| A84 | RBAC | compliance1 → humidity | 200 | 200 | PASS |
| A85 | RBAC | compliance1 → suppliers | 403 | 403 | PASS |
| A86 | RBAC | compliance1 → receipts | 403 | 403 | PASS |
| A87 | RBAC | compliance1 → users | 403 | 403 | PASS |
| A88 | RBAC | compliance1 → audit | 200 | 200 | PASS |
| A89 | RBAC | compliance1 → reports | 200 | 200 | PASS |
| A90 | RBAC | compliance1 → notifications | 200 | 200 | PASS |
| A91 | RBAC | procurement1 → dashboard | 200 | 200 | PASS |
| A92 | RBAC | procurement1 → batches | 200 | 200 | PASS |
| A93 | RBAC | procurement1 → products | 200 | 200 | PASS |
| A94 | RBAC | procurement1 → orders | 200 | 200 | PASS |
| A95 | RBAC | procurement1 → picking | 403 | 403 | PASS |
| A96 | RBAC | procurement1 → deliveries | 403 | 403 | PASS |
| A97 | RBAC | procurement1 → returns | 403 | 403 | PASS |
| A98 | RBAC | procurement1 → losses | 403 | 403 | PASS |
| A99 | RBAC | procurement1 → zones | 403 | 403 | PASS |
| A100 | RBAC | procurement1 → humidity | 403 | 403 | PASS |
| A101 | RBAC | procurement1 → suppliers | 200 | 200 | PASS |
| A102 | RBAC | procurement1 → receipts | 200 | 200 | PASS |
| A103 | RBAC | procurement1 → users | 403 | 403 | PASS |
| A104 | RBAC | procurement1 → audit | 403 | 403 | PASS |
| A105 | RBAC | procurement1 → reports | 200 | 200 | PASS |
| A106 | RBAC | procurement1 → notifications | 200 | 200 | PASS |
| A107 | RBAC write | operator1 POST products is refused | 403 | 403 | PASS |
| A108 | RBAC write | operator1 POST humidity is refused | 403 | 403 | PASS |
| A109 | RBAC write | operator1 POST zones is refused | 403 | 403 | PASS |
| A110 | RBAC write | operator1 POST returns is refused | 403 | 403 | PASS |
| A111 | RBAC write | finance1 POST products is refused | 403 | 403 | PASS |
| A112 | RBAC write | supervisor1 POST users is refused | 403 | 403 | PASS |
| A113 | RBAC write | compliance1 POST humidity is refused | 403 | 403 | PASS |
| A114 | RBAC write | procurement1 POST products is refused | 403 | 403 | PASS |
| A115 | RBAC write | procurement1 can create a supplier | 302 | 302 | PASS |
| A115 | RBAC write | supplier row created | 1 | 1 | PASS |
| B01 | Product | Create product redirects | 302 | 302 | PASS |
| B02 | Product | Product stored with category | 測試瑤柱\|Dried Shellfish\|999.00 | 測試瑤柱\|Dried Shellfish\|999.00 | PASS |
| B03 | Product | Search finds the new product | 測試瑤柱 |  | PASS |
| B04 | Product | Edit product | 測試瑤柱（改）\|8.000 | 測試瑤柱（改）\|8.000 | PASS |
| B05 | Product | Duplicate SKU rejected | already exists |  | PASS |
| B06 | Product | Product with batches cannot be deleted | 1 | 1 | PASS |
| B07 | Supplier | Create supplier | 1 | 1 | PASS |
| B08 | Supplier | Delete unused supplier | 0 | 0 | PASS |
| B09 | Supplier | Supplier with batches cannot be deleted | 1 | 1 | PASS |
| B10 | User | Create account | 1\|operator | 1\|operator | PASS |
| B11 | User | Invalid username is not created | 0 | 0 | PASS |
| B12 | User | Deactivate account | 0 | 0 | PASS |
| C01 | Batch | Inbound batch in kg | 302 | 302 | PASS |
| C02 | Batch | Batch quantity and movement stored | 10.000\|10.000\|inbound | 10.000\|10.000\|inbound | PASS |
| C03 | Batch | Inbound batch in catty (jin) is converted | 30.239 | 30.239 | PASS |
| C04 | Batch | Duplicate batch number rejected | 1 | 1 | PASS |
| C05 | Batch | Expiry before inbound rejected | 0 | 0 | PASS |
| C06 | Loss | Loss deducts stock and writes movement | 8.000\|-2.000\|1 | 8.000\|-2.000\|1 | PASS |
| C07 | Loss | Loss above free stock rejected | free to write off |  | PASS |
| C08 | Batch | Quantity cannot drop below reservation | cannot be lower |  | PASS |
| C09 | Batch | Reserved stock is unchanged after rejected edit | 25.000 | 25.000 | PASS |
| D01 | Order | Create and confirm order | 302 | 302 | PASS |
| D02 | Order | Order line stored | 6.000\|0.000 | 6.000\|0.000 | PASS |
| D03 | FEFO | Allocation succeeds | 302 | 302 | PASS |
| D04 | FEFO | Earliest expiry batch picked | B-2402-002 | B-2402-002 | PASS |
| D05 | FEFO | Expired batch excluded | 0 | 0 | PASS |
| D06 | FEFO | Reservation written | 6.000 | 6.000 | PASS |
| D07 | FEFO | Order status allocated | allocated | allocated | PASS |
| D08 | Picking | Stock deducted and reservation released | 19.000\|0.000 | 19.000\|0.000 | PASS |
| D09 | Picking | Order marked picked | picked | picked | PASS |
| D10 | Picking | Order line counters updated | 0.000\|6.000 | 0.000\|6.000 | PASS |
| D11 | Delivery | Delivery document created | pending | pending | PASS |
| D12 | Delivery | Dispatch updates status and order | dispatched\|shipped | dispatched\|shipped | PASS |
| D13 | Delivery | Full signature completes the order | fully_delivered\|completed | fully_delivered\|completed | PASS |
| D14 | Delivery | No return created for a clean signature | 0 | 0 | PASS |
| D15 | Security | Signature replay refused | 1 | 1 | PASS |
| D16 | Security | Signed delivery stays settled | fully_delivered\|6.000 | fully_delivered\|6.000 | PASS |
| D17 | Delivery | Partial signature status | partially_signed | partially_signed | PASS |
| D18 | Return | Rejected quantity queued for QC | 3.000\|pending_qc | 3.000\|pending_qc | PASS |
| D19 | Return | QC pass restocks the batch | restocked\|23.000 | restocked\|23.000 | PASS |
| D20 | Return | Already inspected return cannot be re-processed | restocked | restocked | PASS |
| D21 | Picking | Short pick keeps order open | confirmed\|4.000 | confirmed\|4.000 | PASS |
| D22 | Isolation | Picking blocked while the bin is isolated | open | open | PASS |
| D23 | Isolation | Stock untouched after blocked picking | 25.000 | 25.000 | PASS |
| E01 | Humidity | Reading below threshold creates no alert | 0 | 0 | PASS |
| E02 | Humidity | Zone reading raises one alert | 1 | 1 | PASS |
| E03 | Humidity | Only stocked bins are isolated | 5 | 5 | PASS |
| E04 | Humidity | Batches in those bins are isolated | 6 | 6 | PASS |
| E05 | Humidity | Second breach reuses the open alert | 1 | 1 | PASS |
| E06 | Humidity | Peak humidity recorded on the alert | 85.00 | 85.00 | PASS |
| E07 | Humidity | Closing alert releases bins | 已關閉警報 |  | PASS |
| E08 | Humidity | Alert resolved | resolved\|released | resolved\|released | PASS |
| E09 | Humidity | Only the seed batch in the cool room stays isolated | 1 | 1 | PASS |
| E10 | Humidity | Bin sensor isolates only that bin | 1\|6 | 1\|6 | PASS |
| E11 | Humidity | Scrap zeroes the affected batch | 0.000\|scrapped | 0.000\|scrapped | PASS |
| E12 | Humidity | Scrap writes a humidity loss | 1 | 1 | PASS |
| E13 | Humidity | Bin released after scrap | 0 | 0 | PASS |
| E14 | Humidity | Closed alert cannot be closed twice | 找不到 |  | PASS |
| E15 | Humidity | Operator sees view-only notice | 只可檢視 |  | PASS |
| E16 | Humidity | Operator has no close form | 0 | 0 | PASS |
| E21 | Humidity | Recovery reading closes the alert automatically | resolved\|auto_released | resolved\|auto_released | PASS |
| E22 | Humidity | Recovery releases the isolated bin | 0 | 0 | PASS |
| E23 | Humidity | Recovery reading is logged | 1 | 1 | PASS |
| E24 | Humidity | Auto release is audited | 1 | 1 | PASS |
| E17 | Notification | Supervisor notified on breach | >= 1 | 5 | PASS |
| F01 | API | Missing token is rejected | 401 | 401 | PASS |
| F02 | API | Wrong token is rejected | 401 | 401 | PASS |
| F03 | API | Valid sensor reading accepted | 200 | 200 | PASS |
| F04 | API | API raises an alert | True |  | PASS |
| F05 | API | API isolates stocked bins of the zone | 3 | 3 | PASS |
| F06 | API | Unknown zone rejected | 422 | 422 | PASS |
| F07 | Export | CSV export: stock | 200 + attachment | 200 attachment; filename="stock-on-hand-20261115-171357.csv" | PASS |
| F07 | Export | CSV export: expiring | 200 + attachment | 200 attachment; filename="expiry-report-20261115-171357.csv" | PASS |
| F07 | Export | CSV export: movements | 200 + attachment | 200 attachment; filename="stock-movements-20261115-171357.csv" | PASS |
| F07 | Export | CSV export: deliveries | 200 + attachment | 200 attachment; filename="deliveries-20261115-171357.csv" | PASS |
| F07 | Export | CSV export: losses | 200 + attachment | 200 attachment; filename="stock-losses-20261115-171357.csv" | PASS |
| F08 | Export | Audit log CSV export | 200 + attachment | 200 attachment; filename="audit-log-20261115-171357.csv" | PASS |
| F09 | Audit | API alert is audited | 1 | 1 | PASS |
| F10 | i18n | Default locale is Traditional Chinese | 倉庫概覽 |  | PASS |
| F11 | i18n | English switch | Warehouse overview |  | PASS |
| F12 | i18n | No Chinese labels in English mode | False |  | PASS |
| F13 | i18n | Switch back to Chinese | 儀表板 |  | PASS |
| H01 | Order | Cancel releases the reservation | 0.000 | 0.000 | PASS |
| H02 | Order | Cancelled order status | cancelled | cancelled | PASS |
| H03 | Order | Reservation existed before cancelling | > 0 | 20.0 | PASS |
| H04 | Zone | Manual isolation flags the bin | 1\|isolated | 1\|isolated | PASS |
| H05 | Zone | Releasing the bin restores the batch | 0\|available | 0\|available | PASS |
| H06 | Notification | Mark all as read clears the unread count | 0 | 0 | PASS |
| H07 | User | Admin cannot deactivate own account | 1 | 1 | PASS |
| H08 | Delivery | Full rejection status | rejected | rejected | PASS |
| H09 | Return | Full rejection queues the whole quantity | 4.000 | 4.000 | PASS |
| G01 | Integrity | Stock ledger reconciles with on-hand | 0 | 0 | PASS |
| G02 | Integrity | Reservations match open picking lines | 0 | 0 | PASS |
| G03 | Integrity | Delivery items always balance | 0 | 0 | PASS |
| G04 | Integrity | Order lines never over-picked | 0 | 0 | PASS |
| G05 | Integrity | No negative stock | 0 | 0 | PASS |
| G06 | Integrity | Every stock movement has an audit trail | 0 | 0 | PASS |
| G07 | Data | Eight dried-seafood products | 8 | 8 | PASS |
| G08 | Data | Twelve demo batches | 12 | 12 | PASS |

## 重現方式

```bash
tests/run-e2e.sh
```

腳本會建立／重建 `wms_e2e`、啟動 8098 的獨立 server、執行 `tests/e2e_test.py`，不影響 `drygoods_wms` 示範資料。
