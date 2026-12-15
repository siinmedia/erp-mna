SET @schema_name = DATABASE();
SET @has_package_type_code = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = @schema_name AND table_name = 'package_types' AND column_name = 'code'
);
SET @package_type_insert = IF(
  @has_package_type_code > 0,
  'INSERT INTO package_types (code, name, is_active) VALUES (''CAT-GEROBAK'', ''Gerobak'', 1), (''CAT-KONTAINER'', ''Kontainer'', 1), (''CAT-KOPER'', ''Koper'', 1) ON DUPLICATE KEY UPDATE name = VALUES(name), is_active = 1',
  'INSERT INTO package_types (name, is_active) VALUES (''Gerobak'', 1), (''Kontainer'', 1), (''Koper'', 1) ON DUPLICATE KEY UPDATE is_active = 1'
);
PREPARE package_type_stmt FROM @package_type_insert;
EXECUTE package_type_stmt;
DEALLOCATE PREPARE package_type_stmt;

INSERT INTO container_sizes (code, name, length_m, width_m, height_m, is_default, is_custom, is_active)
VALUES ('STD-2X1_5X2', '2 m x 1,5 m x 2 m', 2, 1.5, 2, 0, 0, 1)
ON DUPLICATE KEY UPDATE
  name = VALUES(name), length_m = VALUES(length_m), width_m = VALUES(width_m), height_m = VALUES(height_m),
  is_custom = 0, is_active = 1, deleted_at = NULL, deleted_by = NULL;
