-- Simpan hasil pemeriksaan kondisi kontainer per pesanan.
SET @schema_name = DATABASE();
SET @column_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'orders'
    AND COLUMN_NAME = 'container_condition'
);
SET @ddl = IF(
  @column_exists = 0,
  'ALTER TABLE orders ADD COLUMN container_condition VARCHAR(40) NULL AFTER custom_color_detail',
  'SELECT 1'
);
PREPARE migration_stmt FROM @ddl;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;
