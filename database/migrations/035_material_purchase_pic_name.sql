SET @has_pic_name = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'material_purchases' AND COLUMN_NAME = 'logistics_pic_name'
);
SET @add_pic_name_sql = IF(
  @has_pic_name = 0,
  'ALTER TABLE material_purchases ADD COLUMN logistics_pic_name VARCHAR(60) NULL AFTER logistics_pic_id',
  'SELECT 1'
);
PREPARE add_pic_name_stmt FROM @add_pic_name_sql;
EXECUTE add_pic_name_stmt;
DEALLOCATE PREPARE add_pic_name_stmt;

UPDATE material_purchases p
LEFT JOIN users u ON u.id = p.logistics_pic_id
SET p.logistics_pic_name = u.name
WHERE p.logistics_pic_name IS NULL AND p.logistics_pic_id IS NOT NULL;
