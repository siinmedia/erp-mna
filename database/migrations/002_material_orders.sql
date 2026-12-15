CREATE TABLE IF NOT EXISTS raw_material_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(80) NOT NULL UNIQUE,
  supplier_name VARCHAR(190) NOT NULL,
  status VARCHAR(50) NOT NULL DEFAULT 'Draft',
  expected_delivery DATE NULL,
  estimated_shipping_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  actual_shipping_cost DECIMAL(15,2) NULL,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  deleted_at DATETIME NULL,
  deleted_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_raw_material_orders_status (status),
  INDEX idx_raw_material_orders_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS raw_material_order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  material_name VARCHAR(190) NOT NULL,
  unit VARCHAR(50) NOT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_raw_material_order_items_order (order_id, id),
  CONSTRAINT fk_raw_material_items_order FOREIGN KEY (order_id)
    REFERENCES raw_material_orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (slug, name, module) VALUES
  ('materials.view', 'Lihat Pemesanan Bahan Baku', 'materials'),
  ('materials.manage', 'Buat dan ubah Pemesanan Bahan Baku', 'materials');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.slug IN ('manager', 'developer', 'purchasing')
  AND p.slug IN ('materials.view', 'materials.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug = 'orders.view'
WHERE r.slug = 'purchasing';
