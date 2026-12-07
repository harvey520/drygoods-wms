-- ============================================================
-- Dry Goods Warehouse Management System (WMS)
-- Schema + demo seed data
-- Works on MariaDB 10.4+ (XAMPP) and MySQL 8+ (MAMP)
-- Import through phpMyAdmin:  Import -> choose this file -> Go
-- ============================================================

CREATE DATABASE IF NOT EXISTS drygoods_wms
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE drygoods_wms;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_log, notifications, humidity_alert_bins,
  humidity_alerts, humidity_readings, returns,
  losses, delivery_items, deliveries, picking_items, picking_lists,
  order_items, orders, inventory_movements, batches, bins, zones,
  products, suppliers, supplier_receipts, users;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- Users and access control
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(40)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(80)  NOT NULL,
  role          ENUM('admin','operator','supervisor','finance','compliance','procurement') NOT NULL DEFAULT 'operator',
  email         VARCHAR(120) DEFAULT NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login    DATETIME     DEFAULT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Warehouse locations
-- ------------------------------------------------------------
CREATE TABLE zones (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  code               VARCHAR(10) NOT NULL UNIQUE,
  name               VARCHAR(60) NOT NULL,
  humidity_threshold DECIMAL(5,2) NOT NULL DEFAULT 65.00,
  notes              VARCHAR(190) DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE bins (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  code              VARCHAR(20) NOT NULL UNIQUE,
  zone_id           INT NOT NULL,
  is_isolated       TINYINT(1) NOT NULL DEFAULT 0,
  isolated_at       DATETIME DEFAULT NULL,
  isolation_reason  VARCHAR(190) DEFAULT NULL,
  CONSTRAINT fk_bins_zone FOREIGN KEY (zone_id) REFERENCES zones(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Suppliers, products, batches (stock ledger)
-- ------------------------------------------------------------
CREATE TABLE suppliers (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(100) NOT NULL,
  contact_person VARCHAR(60)  DEFAULT NULL,
  phone          VARCHAR(30)  DEFAULT NULL,
  email          VARCHAR(120) DEFAULT NULL,
  address        VARCHAR(190) DEFAULT NULL,
  is_active      TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE products (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  sku              VARCHAR(30) NOT NULL UNIQUE,
  name             VARCHAR(100) NOT NULL,
  category         VARCHAR(40) NOT NULL DEFAULT 'Other',
  sales_unit       ENUM('kg','jin') NOT NULL DEFAULT 'kg',
  reorder_level_kg DECIMAL(12,3) NOT NULL DEFAULT 0,
  unit_cost        DECIMAL(10,2) NOT NULL DEFAULT 0,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE batches (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  batch_no       VARCHAR(40) NOT NULL UNIQUE,
  product_id     INT NOT NULL,
  supplier_id    INT DEFAULT NULL,
  origin         VARCHAR(60) DEFAULT NULL,
  production_year SMALLINT DEFAULT NULL,
  inbound_date   DATE NOT NULL,
  expiry_date    DATE DEFAULT NULL,
  qty_received_kg DECIMAL(12,3) NOT NULL DEFAULT 0,
  qty_kg         DECIMAL(12,3) NOT NULL DEFAULT 0,
  reserved_kg    DECIMAL(12,3) NOT NULL DEFAULT 0,
  unit_cost      DECIMAL(10,2) NOT NULL DEFAULT 0,
  bin_id         INT DEFAULT NULL,
  status         ENUM('available','isolated','quarantine','depleted','scrapped') NOT NULL DEFAULT 'available',
  notes          VARCHAR(190) DEFAULT NULL,
  created_by     INT DEFAULT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_batch_product  FOREIGN KEY (product_id)  REFERENCES products(id),
  CONSTRAINT fk_batch_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_batch_bin      FOREIGN KEY (bin_id)      REFERENCES bins(id),
  CONSTRAINT chk_batch_qty      CHECK (qty_kg >= 0),
  CONSTRAINT chk_batch_reserved CHECK (reserved_kg >= 0),
  CONSTRAINT chk_batch_free     CHECK (reserved_kg <= qty_kg),
  INDEX idx_batch_expiry (expiry_date),
  INDEX idx_batch_status (status)
) ENGINE=InnoDB;

CREATE TABLE inventory_movements (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  batch_id      INT NOT NULL,
  movement_type ENUM('inbound','outbound','loss','return_restock','scrap','adjustment') NOT NULL,
  qty_kg        DECIMAL(12,3) NOT NULL,
  ref_type      VARCHAR(30) DEFAULT NULL,
  ref_id        INT DEFAULT NULL,
  note          VARCHAR(255) DEFAULT NULL,
  user_id       INT DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mv_batch FOREIGN KEY (batch_id) REFERENCES batches(id),
  INDEX idx_mv_batch (batch_id),
  INDEX idx_mv_created (created_at)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Customer orders, allocation and picking
-- ------------------------------------------------------------
CREATE TABLE orders (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  order_no       VARCHAR(30) NOT NULL UNIQUE,
  customer_name  VARCHAR(100) NOT NULL,
  customer_type  ENUM('retail','wholesale') NOT NULL DEFAULT 'retail',
  order_date     DATE NOT NULL,
  status         ENUM('draft','confirmed','allocated','picked','shipped','completed','cancelled') NOT NULL DEFAULT 'draft',
  is_preorder    TINYINT(1) NOT NULL DEFAULT 0,
  notes          VARCHAR(255) DEFAULT NULL,
  created_by     INT DEFAULT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  order_id     INT NOT NULL,
  product_id   INT NOT NULL,
  qty_kg       DECIMAL(12,3) NOT NULL,
  allocated_kg DECIMAL(12,3) NOT NULL DEFAULT 0,
  picked_kg    DECIMAL(12,3) NOT NULL DEFAULT 0,
  unit_price   DECIMAL(10,2) NOT NULL DEFAULT 0,
  line_note    VARCHAR(190) DEFAULT NULL,
  CONSTRAINT fk_oi_order   FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE picking_lists (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  list_no    VARCHAR(30) NOT NULL UNIQUE,
  order_id   INT NOT NULL,
  status     ENUM('open','picked','cancelled') NOT NULL DEFAULT 'open',
  created_by INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  picked_at  DATETIME DEFAULT NULL,
  picked_by  INT DEFAULT NULL,
  CONSTRAINT fk_pl_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

CREATE TABLE picking_items (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  list_id    INT NOT NULL,
  batch_id   INT NOT NULL,
  product_id INT NOT NULL,
  qty_kg     DECIMAL(12,3) NOT NULL,
  picked_kg  DECIMAL(12,3) NOT NULL DEFAULT 0,
  seq        INT NOT NULL DEFAULT 1,
  CONSTRAINT fk_pi_list  FOREIGN KEY (list_id) REFERENCES picking_lists(id) ON DELETE CASCADE,
  CONSTRAINT fk_pi_batch FOREIGN KEY (batch_id) REFERENCES batches(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Deliveries and returns
-- ------------------------------------------------------------
CREATE TABLE deliveries (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  delivery_no   VARCHAR(30) NOT NULL UNIQUE,
  order_id      INT NOT NULL,
  destination   VARCHAR(190) NOT NULL,
  driver_name   VARCHAR(60) DEFAULT NULL,
  dispatched_at DATETIME DEFAULT NULL,
  signed_at     DATETIME DEFAULT NULL,
  status        ENUM('pending','dispatched','fully_delivered','partially_signed','rejected') NOT NULL DEFAULT 'pending',
  notes         VARCHAR(255) DEFAULT NULL,
  created_by    INT DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_del_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

CREATE TABLE delivery_items (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  delivery_id      INT NOT NULL,
  batch_id         INT NOT NULL,
  product_id       INT NOT NULL,
  qty_kg           DECIMAL(12,3) NOT NULL,
  qty_accepted_kg  DECIMAL(12,3) NOT NULL DEFAULT 0,
  rejection_qty_kg DECIMAL(12,3) NOT NULL DEFAULT 0,
  rejection_reason VARCHAR(120) DEFAULT NULL,
  CONSTRAINT fk_di_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(id) ON DELETE CASCADE,
  CONSTRAINT fk_di_batch    FOREIGN KEY (batch_id) REFERENCES batches(id)
) ENGINE=InnoDB;

CREATE TABLE returns (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  return_no  VARCHAR(30) NOT NULL UNIQUE,
  delivery_id INT DEFAULT NULL,
  batch_id   INT NOT NULL,
  qty_kg     DECIMAL(12,3) NOT NULL,
  reason     VARCHAR(120) DEFAULT NULL,
  status     ENUM('pending_qc','restocked','scrapped') NOT NULL DEFAULT 'pending_qc',
  qc_result  VARCHAR(190) DEFAULT NULL,
  handled_by INT DEFAULT NULL,
  handled_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ret_batch FOREIGN KEY (batch_id) REFERENCES batches(id)
) ENGINE=InnoDB;

CREATE TABLE losses (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  batch_id    INT NOT NULL,
  qty_kg      DECIMAL(12,3) NOT NULL,
  reason      ENUM('damaged','expired','humidity','other') NOT NULL DEFAULT 'damaged',
  note        VARCHAR(255) DEFAULT NULL,
  reported_by INT DEFAULT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_loss_batch FOREIGN KEY (batch_id) REFERENCES batches(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Humidity monitoring
-- ------------------------------------------------------------
CREATE TABLE humidity_readings (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  zone_id     INT NOT NULL,
  bin_id      INT DEFAULT NULL,
  humidity    DECIMAL(5,2) NOT NULL,
  recorded_at DATETIME NOT NULL,
  source      ENUM('sensor','simulated') NOT NULL DEFAULT 'simulated',
  created_by  INT DEFAULT NULL,
  CONSTRAINT fk_hr_zone FOREIGN KEY (zone_id) REFERENCES zones(id),
  CONSTRAINT fk_hr_bin  FOREIGN KEY (bin_id)  REFERENCES bins(id),
  INDEX idx_hr_zone_time (zone_id, recorded_at)
) ENGINE=InnoDB;

CREATE TABLE humidity_alerts (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  zone_id     INT NOT NULL,
  bin_id      INT DEFAULT NULL,
  reading_id  INT DEFAULT NULL,
  threshold   DECIMAL(5,2) NOT NULL,
  humidity    DECIMAL(5,2) NOT NULL,
  scope       ENUM('zone','bin') NOT NULL DEFAULT 'zone',
  status      ENUM('open','resolved') NOT NULL DEFAULT 'open',
  raised_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME DEFAULT NULL,
  resolution  ENUM('released','scrapped','auto_released') DEFAULT NULL,
  recovered_at DATETIME DEFAULT NULL,
  recovered_humidity DECIMAL(5,2) DEFAULT NULL,
  remarks     VARCHAR(255) DEFAULT NULL,
  handled_by  INT DEFAULT NULL,
  CONSTRAINT fk_ha_zone FOREIGN KEY (zone_id) REFERENCES zones(id),
  CONSTRAINT fk_ha_bin  FOREIGN KEY (bin_id) REFERENCES bins(id)
) ENGINE=InnoDB;

CREATE TABLE humidity_alert_bins (
  alert_id INT NOT NULL,
  bin_id   INT NOT NULL,
  PRIMARY KEY (alert_id, bin_id),
  CONSTRAINT fk_hab_alert FOREIGN KEY (alert_id) REFERENCES humidity_alerts(id) ON DELETE CASCADE,
  CONSTRAINT fk_hab_bin   FOREIGN KEY (bin_id)   REFERENCES bins(id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  title      VARCHAR(120) NOT NULL,
  body       VARCHAR(255) DEFAULT NULL,
  link       VARCHAR(190) DEFAULT NULL,
  level      ENUM('info','warning','danger') NOT NULL DEFAULT 'info',
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at    DATETIME DEFAULT NULL,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_notif_user (user_id, is_read)
) ENGINE=InnoDB;

CREATE TABLE supplier_receipts (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  receipt_no    VARCHAR(30) NOT NULL UNIQUE,
  supplier_id   INT NOT NULL,
  batch_id      INT DEFAULT NULL,
  received_date DATE NOT NULL,
  notes         VARCHAR(255) DEFAULT NULL,
  created_by    INT DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sr_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_sr_batch    FOREIGN KEY (batch_id) REFERENCES batches(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Audit trail
-- ------------------------------------------------------------
CREATE TABLE audit_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT DEFAULT NULL,
  username   VARCHAR(40) NOT NULL,
  action     VARCHAR(40) NOT NULL,
  entity     VARCHAR(30) NOT NULL,
  entity_id  VARCHAR(30) DEFAULT NULL,
  details    VARCHAR(500) DEFAULT NULL,
  ip         VARCHAR(45) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_created (created_at),
  INDEX idx_audit_entity (entity, entity_id)
) ENGINE=InnoDB;

-- ============================================================
-- Demo seed data — Hong Kong dried seafood wholesaler
-- ============================================================
-- Demo passwords:  admin123  (admin)
--                  staff123  (all other accounts)
INSERT INTO users (username, password_hash, full_name, role, email) VALUES
('admin',        '$2y$10$WQ3VwjNfwFhmsG0EeEANAuntpP6JC0Mc8LFVoky.7mWXV6mDbxLUi', 'Chan Kwok Keung', 'admin',       'admin@swseafood.hk'),
('supervisor1',  '$2y$10$V1Kd057KC71o4slR3Vhm1.gxWi.7FCG52N4RHo9ahDcYUzmThzeL.', 'Wong Mei Ling',   'supervisor',  'meiling@swseafood.hk'),
('operator1',    '$2y$10$V1Kd057KC71o4slR3Vhm1.gxWi.7FCG52N4RHo9ahDcYUzmThzeL.', 'Lee Ka Wing',     'operator',    'kawing@swseafood.hk'),
('finance1',     '$2y$10$V1Kd057KC71o4slR3Vhm1.gxWi.7FCG52N4RHo9ahDcYUzmThzeL.', 'Cheung Tsz Hin',  'finance',     'tszhin@swseafood.hk'),
('compliance1',  '$2y$10$V1Kd057KC71o4slR3Vhm1.gxWi.7FCG52N4RHo9ahDcYUzmThzeL.', 'Ng Siu Ming',     'compliance',  'siuming@swseafood.hk'),
('procurement1', '$2y$10$V1Kd057KC71o4slR3Vhm1.gxWi.7FCG52N4RHo9ahDcYUzmThzeL.', 'Lam Yuk Ching',   'procurement', 'yukching@swseafood.hk');

INSERT INTO zones (code, name, humidity_threshold, notes) VALUES
('Z-A', 'Ambient Dried Seafood A', 65.00, 'Conpoy, fish maw and abalone racking'),
('Z-B', 'Ambient Dried Seafood B', 65.00, 'Salted fish, oysters and shrimp'),
('Z-C', 'Cool Dry Room',           55.00, 'Air-conditioned room for premium fish maw and sea cucumber');

INSERT INTO bins (code, zone_id) VALUES
('A-01-01', 1), ('A-01-02', 1), ('A-01-03', 1), ('A-02-01', 1), ('A-02-02', 1),
('B-01-01', 2), ('B-01-02', 2), ('B-01-03', 2),
('C-01-01', 3), ('C-01-02', 3);

INSERT INTO suppliers (name, contact_person, phone, email, address) VALUES
('Hokkaido Seafood Trading (HK) Ltd', 'Mr. Leung Chi Fai',  '2851 3366', 'sales@hokkaidoseafood.hk', 'Connaught Road West, Sheung Wan'),
('Lau Fau Shan Oyster Cooperative',   'Ms. Chan Mei Lin',   '2471 8899', 'order@lfsoyster.hk',       'Lau Fau Shan, Yuen Long'),
('Tai O Dried Fish Supply',           'Mr. Ho Kam Chuen',   '2985 7711', 'info@taodriedfish.hk',     'Tai O, Lantau Island');

INSERT INTO products (sku, name, category, sales_unit, reorder_level_kg, unit_cost) VALUES
('P-CONP-001', 'Hokkaido Dried Scallop (Grade A)', 'Dried Shellfish',        'jin',  25.000, 1800.00),
('P-FMAW-001', 'Premium Fish Maw',                 'Fish Maw & Sea Cucumber','jin',  15.000, 2600.00),
('P-SCUC-001', 'Japanese Sea Cucumber (Kanto)',    'Fish Maw & Sea Cucumber','jin',  12.000, 3200.00),
('P-ABAL-001', 'South African Dried Abalone',      'Dried Shellfish',        'jin',  15.000, 4200.00),
('P-SHRP-001', 'Dried Shrimp',                     'Dried Fish & Shrimp',    'jin',  30.000,  320.00),
('P-SFIS-001', 'Salted Fish Fillet',               'Dried Fish & Shrimp',    'jin',  20.000,  160.00),
('P-OYST-001', 'Dried Oyster',                     'Dried Shellfish',        'jin',  20.000,  420.00),
('P-MUSH-001', 'Dried Shiitake Mushroom',          'Mushroom',               'jin',  25.000,  300.00);

INSERT INTO batches (batch_no, product_id, supplier_id, origin, production_year, inbound_date, expiry_date,
                     qty_received_kg, qty_kg, bin_id, status, unit_cost, notes, created_by) VALUES
('B-2401-001', 1, 1, 'Japan',        2025, DATE_SUB(CURDATE(), INTERVAL 60 DAY), DATE_ADD(CURDATE(), INTERVAL 240 DAY), 60.000, 60.000, 1, 'available', 1800.00, 'Grade A conpoy from Hokkaido', 3),
('B-2402-002', 1, 1, 'Japan',        2025, DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_ADD(CURDATE(), INTERVAL   5 DAY), 25.000, 25.000, 2, 'available', 1800.00, 'Short shelf life, move first', 3),
('B-2402-003', 1, 1, 'Japan',        2024, DATE_SUB(CURDATE(), INTERVAL 95 DAY), DATE_SUB(CURDATE(), INTERVAL   3 DAY),  8.000,  3.000, 3, 'available', 1800.00, 'Expired lot, awaiting disposal', 3),
('B-2403-004', 2, 1, 'Japan',        2025, DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 180 DAY), 35.000, 35.000, 4, 'available', 2600.00, 'Premium thick fish maw', 3),
('B-2403-005', 3, 1, 'Japan',        2025, DATE_SUB(CURDATE(), INTERVAL 25 DAY), DATE_ADD(CURDATE(), INTERVAL 150 DAY), 22.000, 22.000, 5, 'available', 3200.00, 'Kanto sea cucumber, dried', 3),
('B-2404-006', 8, 3, 'China',        2025, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_ADD(CURDATE(), INTERVAL  15 DAY), 18.000, 16.000, 6, 'available',  300.00, 'Keep dry, check weekly', 3),
('B-2404-007', 4, 1, 'South Africa', 2024, DATE_SUB(CURDATE(), INTERVAL 45 DAY), DATE_ADD(CURDATE(), INTERVAL 300 DAY), 12.000, 12.000, 7, 'available', 4200.00, 'Whole dried abalone, premium grade', 3),
('B-2404-008', 6, 3, 'Hong Kong',    2025, DATE_SUB(CURDATE(), INTERVAL 15 DAY), DATE_ADD(CURDATE(), INTERVAL  90 DAY), 40.000, 30.000, 8, 'available',  160.00, 'Tai O salted fish, sliced', 3),
('B-2405-009', 5, 2, 'Hong Kong',    2025, DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 120 DAY), 45.000, 45.000, 5, 'available',  320.00, 'Lau Fau Shan dried shrimp', 3),
('B-2405-010', 7, 2, 'Hong Kong',    2025, DATE_SUB(CURDATE(), INTERVAL  8 DAY), DATE_ADD(CURDATE(), INTERVAL 150 DAY), 30.000, 30.000, 8, 'available',  420.00, 'Golden dried oyster', 3),
('B-2405-011', 8, 3, 'China',        2025, DATE_SUB(CURDATE(), INTERVAL  5 DAY), DATE_ADD(CURDATE(), INTERVAL   3 DAY), 12.000, 12.000, 6, 'available',  300.00, 'Second shipment, short shelf life', 3),
('B-2406-012', 2, 1, 'Japan',        2025, DATE_SUB(CURDATE(), INTERVAL  2 DAY), DATE_ADD(CURDATE(), INTERVAL 200 DAY), 35.000, 35.000, 9, 'available', 2600.00, 'Held back by humidity alert', 3);

-- One lot already held back by an active humidity alert in the cool dry room (bin C-01-01)
UPDATE bins SET is_isolated = 1, isolated_at = DATE_SUB(NOW(), INTERVAL 3 HOUR),
  isolation_reason = 'Humidity above threshold (72.4% > 55%)'
WHERE code = 'C-01-01';
UPDATE batches SET status = 'isolated' WHERE batch_no = 'B-2406-012';

INSERT INTO inventory_movements (batch_id, movement_type, qty_kg, ref_type, ref_id, note, user_id, created_at) VALUES
(1,  'inbound',  60.000, 'batch', 1,  'Opening balance: Grade A conpoy from Hokkaido Seafood Trading', 3, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(2,  'inbound',  25.000, 'batch', 2,  'Opening balance: conpoy, short shelf life lot', 3, DATE_SUB(NOW(), INTERVAL 40 DAY)),
(3,  'inbound',   8.000, 'batch', 3,  'Opening balance: conpoy clearance lot', 3, DATE_SUB(NOW(), INTERVAL 95 DAY)),
(4,  'inbound',  35.000, 'batch', 4,  'Opening balance: premium fish maw', 3, DATE_SUB(NOW(), INTERVAL 30 DAY)),
(5,  'inbound',  22.000, 'batch', 5,  'Opening balance: Kanto sea cucumber', 3, DATE_SUB(NOW(), INTERVAL 25 DAY)),
(6,  'inbound',  18.000, 'batch', 6,  'Opening balance: shiitake mushroom', 3, DATE_SUB(NOW(), INTERVAL 20 DAY)),
(7,  'inbound',  12.000, 'batch', 7,  'Opening balance: South African dried abalone', 3, DATE_SUB(NOW(), INTERVAL 45 DAY)),
(8,  'inbound',  40.000, 'batch', 8,  'Opening balance: Tai O salted fish', 3, DATE_SUB(NOW(), INTERVAL 15 DAY)),
(9,  'inbound',  45.000, 'batch', 9,  'Opening balance: Lau Fau Shan dried shrimp', 3, DATE_SUB(NOW(), INTERVAL 10 DAY)),
(10, 'inbound',  30.000, 'batch', 10, 'Opening balance: dried oyster', 3, DATE_SUB(NOW(), INTERVAL 8 DAY)),
(11, 'inbound',  12.000, 'batch', 11, 'Opening balance: shiitake mushroom second shipment', 3, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(12, 'inbound',  35.000, 'batch', 12, 'Opening balance: fish maw into the cool dry room', 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(3,  'loss',     -5.000, 'loss',  1, 'Expired conpoy disposed, see loss record', 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(6,  'loss',     -2.000, 'loss',  2, 'Moisture damage on mushroom carton', 3, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(8,  'outbound',-10.000, 'delivery', 1, 'Outbound for delivery DN-2511-001', 3, DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO orders (order_no, customer_name, customer_type, order_date, status, is_preorder, notes, created_by) VALUES
('SO-2511-001', 'Chan Chi Keung',              'retail',    CURDATE(), 'confirmed', 0, 'Walk-in customer, collect at shop', 3),
('SO-2511-002', 'Golden Dragon Restaurant',    'wholesale', CURDATE(), 'draft',     0, 'Weekly wholesale order for banquet dishes', 3),
('SO-2511-003', 'Sheung Wan Dried Seafood Shop','wholesale', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'completed', 0, 'Delivered by van, one carton rejected', 3);

INSERT INTO order_items (order_id, product_id, qty_kg, allocated_kg, unit_price) VALUES
(1, 1,  5.000,  0.000, 2600.00),
(1, 8,  3.000,  0.000,  480.00),
(2, 1, 20.000,  0.000, 2200.00),
(3, 6, 10.000, 10.000,  260.00);

INSERT INTO picking_lists (list_no, order_id, status, created_by, created_at, picked_at, picked_by) VALUES
('PK-2511-001', 3, 'picked', 3, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), 3);

INSERT INTO picking_items (list_id, batch_id, product_id, qty_kg, picked_kg, seq) VALUES
(1, 8, 6, 10.000, 10.000, 1);

INSERT INTO deliveries (delivery_no, order_id, destination, driver_name, dispatched_at, signed_at, status, notes, created_by) VALUES
('DN-2511-001', 3, 'Sheung Wan Dried Seafood Shop, 120 Des Voeux Road West', 'Kwok Chi Fai',
 DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 20 HOUR), 'partially_signed',
 'Customer rejected one carton, goods returned for QC', 3);

INSERT INTO delivery_items (delivery_id, batch_id, product_id, qty_kg, qty_accepted_kg, rejection_qty_kg, rejection_reason) VALUES
(1, 8, 6, 10.000, 7.000, 3.000, 'Damaged packaging');

INSERT INTO returns (return_no, delivery_id, batch_id, qty_kg, reason, status) VALUES
('RT-2511-001', 1, 8, 3.000, 'Damaged packaging', 'pending_qc');

INSERT INTO losses (batch_id, qty_kg, reason, note, reported_by, created_at) VALUES
(3, 5.000, 'expired', 'Past expiry date, conpoy disposed with supervisor approval', 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(6, 2.000, 'damaged', 'Carton exposed to moisture in the ambient rack', 3, DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO humidity_readings (zone_id, bin_id, humidity, recorded_at, source, created_by) VALUES
(1, NULL, 58.40, DATE_SUB(NOW(), INTERVAL 6 HOUR), 'simulated', 3),
(2, NULL, 61.20, DATE_SUB(NOW(), INTERVAL 5 HOUR), 'simulated', 3),
(3, 9,    72.40, DATE_SUB(NOW(), INTERVAL 3 HOUR), 'simulated', 3),
(1, NULL, 57.10, DATE_SUB(NOW(), INTERVAL 1 HOUR), 'simulated', 3);

INSERT INTO humidity_alerts (zone_id, bin_id, reading_id, threshold, humidity, scope, status, raised_at, remarks) VALUES
(3, 9, 3, 55.00, 72.40, 'bin', 'open', DATE_SUB(NOW(), INTERVAL 3 HOUR), 'Bin sensor above threshold, C-01-01 isolated for inspection');

INSERT INTO humidity_alert_bins (alert_id, bin_id) VALUES (1, 9);

INSERT INTO supplier_receipts (receipt_no, supplier_id, batch_id, received_date, notes, created_by) VALUES
('RC-2511-001', 1, 1, DATE_SUB(CURDATE(), INTERVAL 60 DAY), '60 kg Grade A conpoy accepted, cartons intact', 3),
('RC-2511-002', 3, 8, DATE_SUB(CURDATE(), INTERVAL 15 DAY), '40 kg salted fish accepted, one carton held for QC', 3);

INSERT INTO notifications (user_id, title, body, link, level, created_at)
SELECT id, 'Humidity alert: Z-C 72.40%',
       'Bin C-01-01 above 55.00% · 1 batch isolated pending inspection',
       'index.php?p=humidity&id=1', 'danger', DATE_SUB(NOW(), INTERVAL 3 HOUR)
FROM users WHERE role IN ('supervisor','admin');

INSERT INTO audit_log (user_id, username, action, entity, entity_id, details, ip, created_at) VALUES
(3, 'operator1', 'login',   'user',   '3', 'Signed in', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(3, 'operator1', 'create',  'batch',  '12', 'Inbound batch B-2406-012, 35.000 kg of fish maw into bin C-01-01', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(1, 'admin',     'isolate', 'bin',    '9', 'Zone Z-C humidity 72.40% above 55.00%, bin C-01-01 isolated', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 3 HOUR));
