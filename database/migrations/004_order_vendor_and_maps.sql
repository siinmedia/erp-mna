SET @schema_name = DATABASE();

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'vendor_id') = 0,
  'ALTER TABLE orders ADD COLUMN vendor_id INT UNSIGNED NULL AFTER lead_id',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = @schema_name AND table_name = 'orders' AND index_name = 'idx_orders_vendor') = 0,
  'CREATE INDEX idx_orders_vendor ON orders (vendor_id)',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = @schema_name AND table_name = 'orders' AND constraint_name = 'fk_orders_vendor') = 0,
  'ALTER TABLE orders ADD CONSTRAINT fk_orders_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'package_order_details' AND column_name = 'google_maps_url') = 0,
  'ALTER TABLE package_order_details ADD COLUMN google_maps_url TEXT NULL AFTER package_name_override',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;
