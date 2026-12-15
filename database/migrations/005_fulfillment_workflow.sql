SET @schema_name = DATABASE();

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'leads' AND column_name = 'domisili') = 0,
  'ALTER TABLE leads ADD COLUMN domisili VARCHAR(255) NULL AFTER address',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;

UPDATE leads
SET domisili = NULLIF(JSON_UNQUOTE(JSON_EXTRACT(raw_payload, '$.domisili')), '')
WHERE (domisili IS NULL OR domisili = '')
  AND raw_payload IS NOT NULL
  AND JSON_VALID(raw_payload) = 1
  AND JSON_EXTRACT(raw_payload, '$.domisili') IS NOT NULL;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'shippings' AND column_name = 'domisili') = 0,
  'ALTER TABLE shippings ADD COLUMN domisili VARCHAR(255) NULL AFTER destination_address',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;

UPDATE shippings s
INNER JOIN orders o ON o.id = s.order_id
INNER JOIN leads l ON l.id = o.lead_id
SET s.domisili = l.domisili
WHERE (s.domisili IS NULL OR s.domisili = '')
  AND l.domisili IS NOT NULL AND l.domisili <> '';

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'shippings' AND column_name = 'courier_name') = 0,
  'ALTER TABLE shippings ADD COLUMN courier_name VARCHAR(190) NULL AFTER domisili',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;
