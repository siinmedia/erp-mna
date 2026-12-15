SET @schema_name = DATABASE();

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'container_height_m') = 0,
  'ALTER TABLE orders ADD COLUMN container_height_m DECIMAL(6,2) NULL AFTER custom_color_detail',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'container_length_m') = 0,
  'ALTER TABLE orders ADD COLUMN container_length_m DECIMAL(6,2) NULL AFTER container_height_m',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'container_width_m') = 0,
  'ALTER TABLE orders ADD COLUMN container_width_m DECIMAL(6,2) NULL AFTER container_length_m',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
