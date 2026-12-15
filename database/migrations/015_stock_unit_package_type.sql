-- Requires 012_brand_package_types.sql.
SET @schema_name = DATABASE();

SET @has_package_type_column = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'containers'
    AND COLUMN_NAME = 'brand_package_type_id'
);
SET @sql = IF(@has_package_type_column = 0,
  'ALTER TABLE containers ADD COLUMN brand_package_type_id INT UNSIGNED NULL AFTER brand_id',
  'SELECT 1'
);
PREPARE migration_stmt FROM @sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;

SET @has_package_type_index = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'containers'
    AND INDEX_NAME = 'idx_containers_brand_package_type'
);
SET @sql = IF(@has_package_type_index = 0,
  'CREATE INDEX idx_containers_brand_package_type ON containers (brand_package_type_id)',
  'SELECT 1'
);
PREPARE migration_stmt FROM @sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;

SET @has_package_type_fk = (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @schema_name
    AND TABLE_NAME = 'containers'
    AND CONSTRAINT_NAME = 'fk_containers_brand_package_type'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql = IF(@has_package_type_fk = 0,
  'ALTER TABLE containers ADD CONSTRAINT fk_containers_brand_package_type FOREIGN KEY (brand_package_type_id) REFERENCES brand_package_types(id) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE migration_stmt FROM @sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;
