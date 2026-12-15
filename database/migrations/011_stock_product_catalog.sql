CREATE TABLE IF NOT EXISTS stock_product_catalog (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(50) NOT NULL,
  product_name VARCHAR(150) NOT NULL,
  vendor_id INT UNSIGNED NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_stock_product_category_name (category_name, product_name),
  KEY idx_stock_product_active_sort (is_active, sort_order),
  CONSTRAINT fk_stock_product_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO stock_product_catalog (category_name, product_name, vendor_id, sort_order, is_active)
SELECT catalog.category_name, catalog.product_name, vendors.id, catalog.sort_order, 1
FROM (
  SELECT 'Gerobak Kontainer' AS category_name, 'Kontainer Reguler' AS product_name, 'MNL-UNIT-KKN' AS vendor_code, 10 AS sort_order
  UNION ALL SELECT 'Gerobak Kontainer', 'Kontainer Platinum Neon Box', 'MNL-UNIT-NKI', 20
  UNION ALL SELECT 'Gerobak Kontainer', 'Kontainer Premium Neon Box', 'MNL-UNIT-PBI', 30
  UNION ALL SELECT 'Gerobak Kontainer', 'Kontainer Luxury Neon Box', 'MNL-UNIT-LKM', 40
  UNION ALL SELECT 'Gerobak Kayu', 'Gerobak Kayu Reguler', 'MNL-UNIT-KKJ', 50
  UNION ALL SELECT 'Gerobak Kayu', 'Gerobak Kayu Platinum', 'MNL-UNIT-KKJ', 60
  UNION ALL SELECT 'Gerobak Kayu', 'Portable Reguler', 'MNL-UNIT-PNI', 70
  UNION ALL SELECT 'Gerobak Kayu', 'Portable Platinum', 'MNL-UNIT-PNI', 80
) AS catalog
LEFT JOIN vendors ON vendors.code = catalog.vendor_code AND vendors.deleted_at IS NULL
ON DUPLICATE KEY UPDATE vendor_id = COALESCE(stock_product_catalog.vendor_id, VALUES(vendor_id));
