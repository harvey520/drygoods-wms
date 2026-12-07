<?php
/**
 * Traditional Chinese patterns for text that changes with the data
 * (counts, quantities, percentages). Tried after the exact dictionary.
 */
return [
    ['/^([\d.,]+) jin · (HK\$[\d.,]+) at cost$/', '$1 斤 · 成本價 $2'],
    ['/^([\d.,]+) kg held in isolated bins$/', '隔離貨位存放 $1 kg'],
    ['/^([\d.,]+) kg awaiting inspection$/', '$1 kg 待檢驗'],
    ['/^([\d.,]+) kg · ([\d.,]+) jin( · (HK\$[\d.,]+))?$/', '$1 kg · $2 斤$3'],
    ['/^(\d+) days? left$/', '剩 $1 天'],
    ['/^(\d+) batch\(es\)$/', '$1 個批次'],
    ['/^(\d+) bin\(s\)$/', '$1 個貨位'],
    ['/^(\d+) bin\(s\) isolated:$/', '$1 個貨位已隔離：'],
    ['/^(\d+) bin\(s\) isolated: (.+)$/', '$1 個貨位已隔離：$2'],
    ['/^(\d+) open humidity alert\(s\)\.$/', '$1 個未處理濕度警報。'],
    ['/^(\d+) carton\(s\) queued for return QC\.$/', '$1 箱已進入退貨 QC。'],
    ['/^threshold ([\d.]+)%$/', '閾值 $1%'],
    ['/^Default entry unit: (\w+) · (\d+) batch\(es\)$/', '預設輸入單位：$1 · $2 個批次'],
    ['/^on hand ([\d.,]+) · reserved ([\d.,]+)$/', '在手 $1 · 已預留 $2'],
    ['/^on hand ([\d.,]+) · reserved ([\d.,]+) · expired ([\d.,]+)$/', '在手 $1 · 已預留 $2 · 已過期 $3'],
    ['/^reserved ([\d.,]+)$/', '已預留 $1'],
    ['/^Harvest (\d{4})$/', '收成 $1'],
    ['/^(\d+) \/ (\d+) kg$/', '$1 / $2 kg'],
    ['/^(\d+) batch\(es\) · ([\d.,]+) kg · ([\d.,]+) jin$/', '$1 個批次 · $2 kg · $3 斤'],
    ['/^(\d+) record\(s\)$/', '$1 筆記錄'],
    ['/^(\d+) delivery record\(s\)$/', '$1 筆送貨記錄'],
    ['/^(\d+) order\(s\)$/', '$1 張訂單'],
    ['/^(\d+) product\(s\)$/', '$1 件產品'],
    ['/^(\d+) entr(?:y|ies)$/', '$1 項'],
    ['/^(\d+) isolated$/', '$1 個已隔離'],
    ['/^(\d+) line\(s\) · ([\d.,]+) kg \(([\d.,]+) jin\)$/', '$1 行 · $2 kg（$3 斤）'],
    ['/^(\d+) active of (\d+) accounts\.$/', '共 $2 個帳號，$1 個啟用中。'],
    ['/^([\d.,]+) kg · ([\d.,]+) jin$/', '$1 kg · $2 斤'],
    ['/^([\d.,]+) kg estimated$/', '預計 $1 kg'],
    ['/^([\d.,]+) kg\)$/', '$1 kg）'],
    ['/^Picked ([\d.,]+) kg$/', '已揀 $1 kg'],
    ['/^Threshold ([\\d.]+)% · bin (\\S+) isolated · (.+)$/', '閾值 $1% · 貨位 $2 已隔離 · $3'],
    ['/^Dry Goods WMS · prototype for the Dry Goods Warehouse Management System · (.+)$/', '乾貨倉庫管理系統 · 系統原型 · $1'],
    ['/^user #(\\d+)$/', '使用者 #$1'],
    ['/^([\\d.,]+) kg · (HK\$[\\d.,]+)$/', '$1 kg · $2'],
    ['/^Last reading (.+) · simulated · zone sensor$/', '最近讀數 $1 · 模擬 · 區域感測器'],
    ['/^Last reading (.+) · simulated · bin (.+)$/', '最近讀數 $1 · 模擬 · 貨位 $2'],
    ['/^raised (.+)$/', '於 $1 觸發'],
    ['/^(.+) · Retail · ordered (.+)$/', '$1 · 零售 · 訂購於 $2'],
    ['/^(.+) · Wholesale · ordered (.+)$/', '$1 · 批發 · 訂購於 $2'],
];


