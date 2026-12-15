CREATE TABLE IF NOT EXISTS material_purchase_vendors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL UNIQUE,
  contact_person VARCHAR(150) NULL,
  phone VARCHAR(60) NULL,
  address TEXT NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mpv_active_name (is_active, name),
  CONSTRAINT fk_mpv_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_purchases (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_number VARCHAR(32) NOT NULL UNIQUE,
  purchase_date DATE NOT NULL,
  logistics_pic_id BIGINT UNSIGNED NULL,
  vendor_id INT UNSIGNED NULL,
  vendor_name VARCHAR(190) NOT NULL,
  fund_source VARCHAR(120) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'Pesan',
  courier_name VARCHAR(100) NULL,
  tracking_number VARCHAR(120) NULL,
  courier_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  admin_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  fee_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  parking_cost DECIMAL(15,2) NOT NULL DEFAULT 0,
  shopee_final_total DECIMAL(15,2) NULL,
  total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  accurate_entered TINYINT(1) NOT NULL DEFAULT 0,
  accurate_pic_id BIGINT UNSIGNED NULL,
  accurate_date DATE NULL,
  arrived_at DATETIME NULL,
  goods_checked TINYINT(1) NOT NULL DEFAULT 0,
  goods_checked_by BIGINT UNSIGNED NULL,
  goods_checked_at DATETIME NULL,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_material_purchases_date (purchase_date),
  INDEX idx_material_purchases_status (status),
  INDEX idx_material_purchases_alert (status, created_at, goods_checked),
  CONSTRAINT fk_mp_pic FOREIGN KEY (logistics_pic_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_mp_vendor FOREIGN KEY (vendor_id) REFERENCES material_purchase_vendors(id) ON DELETE SET NULL,
  CONSTRAINT fk_mp_accurate_pic FOREIGN KEY (accurate_pic_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_mp_checked_by FOREIGN KEY (goods_checked_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_mp_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_mp_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_purchase_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  item_name VARCHAR(190) NOT NULL,
  quantity DECIMAL(12,3) NOT NULL DEFAULT 1,
  unit_name VARCHAR(40) NULL,
  unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(15,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mpi_item (item_name, created_at),
  CONSTRAINT fk_mpi_purchase FOREIGN KEY (purchase_id) REFERENCES material_purchases(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_purchase_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  details TEXT NULL,
  actor_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mpl_purchase (purchase_id, id),
  CONSTRAINT fk_mpl_purchase FOREIGN KEY (purchase_id) REFERENCES material_purchases(id) ON DELETE CASCADE,
  CONSTRAINT fk_mpl_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_purchase_price_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  item_name VARCHAR(190) NOT NULL,
  vendor_name VARCHAR(190) NOT NULL,
  unit_price DECIMAL(15,2) NOT NULL,
  previous_price DECIMAL(15,2) NULL,
  actor_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mpph_item (item_name, created_at),
  CONSTRAINT fk_mpph_purchase FOREIGN KEY (purchase_id) REFERENCES material_purchases(id) ON DELETE CASCADE,
  CONSTRAINT fk_mpph_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_purchase_share_links (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  purchase_date DATE NOT NULL,
  expires_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mppsl_date (purchase_date),
  CONSTRAINT fk_mppsl_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO roles (slug, name, description)
VALUES ('finance', 'Finance', 'Mengelola pencatatan dan pemantauan pembelian barang.');

INSERT IGNORE INTO permissions (slug, name, module) VALUES
  ('material_purchases.view', 'Lihat Pembelian Barang', 'material_purchases'),
  ('material_purchases.manage', 'Kelola Pembelian Barang', 'material_purchases');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('logistics_leader', 'finance', 'manager', 'developer')
  AND p.slug IN ('material_purchases.view', 'material_purchases.manage');
