SET @schema_name = DATABASE();

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'package_material_status') = 0,
  "ALTER TABLE orders ADD COLUMN package_material_status VARCHAR(40) NOT NULL DEFAULT 'Belum Disiapkan' AFTER logistics_handler_id",
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'package_material_handler_id') = 0,
  'ALTER TABLE orders ADD COLUMN package_material_handler_id INT UNSIGNED NULL AFTER package_material_status',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'package_material_note') = 0,
  'ALTER TABLE orders ADD COLUMN package_material_note TEXT NULL AFTER package_material_handler_id',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = @schema_name AND table_name = 'orders' AND index_name = 'idx_orders_package_material_handler') = 0,
  'CREATE INDEX idx_orders_package_material_handler ON orders (package_material_handler_id)',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
