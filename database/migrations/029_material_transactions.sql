CREATE TABLE IF NOT EXISTS material_transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  external_transaction_id VARCHAR(80) NOT NULL,
  order_date DATE NULL,
  source_created_at DATETIME NULL,
  buyer_type VARCHAR(40) NULL,
  buyer_id VARCHAR(80) NULL,
  buyer_name VARCHAR(190) NULL,
  recipient_name VARCHAR(190) NULL,
  phone_number VARCHAR(60) NULL,
  domicile VARCHAR(190) NULL,
  product_name VARCHAR(190) NULL,
  destination_address TEXT NULL,
  quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
  nominal_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  estimated_shipping DECIMAL(15,2) NOT NULL DEFAULT 0,
  actual_shipping DECIMAL(15,2) NULL,
  transaction_type VARCHAR(50) NULL,
  payment_status VARCHAR(50) NULL,
  shopee_order_number VARCHAR(120) NULL,
  external_shipment_id VARCHAR(80) NULL,
  courier_name VARCHAR(100) NULL,
  tracking_number VARCHAR(120) NULL,
  external_shipping_status VARCHAR(100) NULL,
  last_tracked_at DATETIME NULL,
  recorded_by_name VARCHAR(190) NULL,
  source_payload LONGTEXT NULL,
  source_synced_at DATETIME NULL,
  process_status VARCHAR(40) NOT NULL DEFAULT 'Menunggu Diproses',
  goods_check_status VARCHAR(40) NOT NULL DEFAULT 'Belum Dicek',
  goods_check_note TEXT NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_material_transactions_external_id (external_transaction_id),
  INDEX idx_material_transactions_process (process_status, id),
  INDEX idx_material_transactions_payment (payment_status),
  INDEX idx_material_transactions_synced (source_synced_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_transaction_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  material_transaction_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  from_status VARCHAR(40) NULL,
  to_status VARCHAR(40) NULL,
  goods_check_status VARCHAR(40) NULL,
  note TEXT NULL,
  actor_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_material_transaction_logs_tx (material_transaction_id, id),
  CONSTRAINT fk_material_transaction_logs_tx FOREIGN KEY (material_transaction_id)
    REFERENCES material_transactions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (slug, name, module) VALUES
  ('material_transactions.view', 'Lihat Transaksi Bahan Baku', 'material_transactions'),
  ('material_transactions.manage', 'Proses Transaksi Bahan Baku', 'material_transactions');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.slug = 'logistics_leader'
  AND p.slug IN ('material_transactions.view', 'material_transactions.manage');

DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id AND r.slug = 'purchasing'
JOIN permissions p ON p.id = rp.permission_id
  AND p.slug IN ('material_transactions.view', 'material_transactions.manage');
