SET @schema_name = DATABASE();

SET @has_unit_category = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = @schema_name AND table_name = 'containers' AND column_name = 'unit_category'
);
SET @sql = IF(@has_unit_category = 0,
  'ALTER TABLE containers ADD COLUMN unit_category VARCHAR(50) NULL AFTER container_type',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_unit_model = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = @schema_name AND table_name = 'containers' AND column_name = 'unit_model'
);
SET @sql = IF(@has_unit_model = 0,
  'ALTER TABLE containers ADD COLUMN unit_model VARCHAR(150) NULL AFTER unit_category',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_brand_id = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = @schema_name AND table_name = 'containers' AND column_name = 'brand_id'
);
SET @sql = IF(@has_brand_id = 0,
  'ALTER TABLE containers ADD COLUMN brand_id INT UNSIGNED NULL AFTER unit_model',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_vendor_id = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = @schema_name AND table_name = 'containers' AND column_name = 'vendor_id'
);
SET @sql = IF(@has_vendor_id = 0,
  'ALTER TABLE containers ADD COLUMN vendor_id INT UNSIGNED NULL AFTER unit_model',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_vendor_index = (
  SELECT COUNT(*) FROM information_schema.statistics
  WHERE table_schema = @schema_name AND table_name = 'containers' AND index_name = 'idx_containers_vendor_category'
);
SET @sql = IF(@has_vendor_index = 0,
  'CREATE INDEX idx_containers_vendor_category ON containers (vendor_id, unit_category)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_vendor_fk = (
  SELECT COUNT(*) FROM information_schema.key_column_usage
  WHERE table_schema = @schema_name AND table_name = 'containers' AND constraint_name = 'fk_containers_vendor'
);
SET @sql = IF(@has_vendor_fk = 0,
  'ALTER TABLE containers ADD CONSTRAINT fk_containers_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_brand_fk = (
  SELECT COUNT(*) FROM information_schema.key_column_usage
  WHERE table_schema = @schema_name AND table_name = 'containers' AND constraint_name = 'fk_containers_brand'
);
SET @sql = IF(@has_brand_fk = 0,
  'ALTER TABLE containers ADD CONSTRAINT fk_containers_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE containers c
LEFT JOIN purchase_orders po ON po.id = c.po_id
LEFT JOIN packages p ON p.id = po.package_id
LEFT JOIN package_types pt ON pt.id = COALESCE(po.package_type_id, p.package_type_id)
SET c.brand_id = COALESCE(c.brand_id, po.brand_id),
    c.vendor_id = COALESCE(c.vendor_id, po.vendor_id),
    c.unit_category = COALESCE(c.unit_category, pt.name),
    c.unit_model = CASE
      WHEN COALESCE(c.unit_model, c.container_type) LIKE 'Kontainer PO #%'
        THEN COALESCE(p.variant_name, pt.name, 'Kontainer')
      ELSE COALESCE(c.unit_model, p.variant_name, c.container_type)
    END
WHERE c.unit_category IS NULL OR c.unit_model IS NULL OR c.unit_model LIKE 'Kontainer PO #%' OR (c.vendor_id IS NULL AND po.vendor_id IS NOT NULL);
