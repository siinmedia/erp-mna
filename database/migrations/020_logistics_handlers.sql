-- 020: Master handler logistik.
CREATE TABLE IF NOT EXISTS logistics_handlers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_logistics_handlers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO logistics_handlers (name) VALUES
 ('Reza'), ('Wily'), ('Dito'), ('Yajiz'), ('Agus')
ON DUPLICATE KEY UPDATE is_active = 1;

SET @schema_name = DATABASE();
SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = @schema_name AND table_name = 'orders' AND column_name = 'logistics_handler_id') = 0,
  'ALTER TABLE orders ADD COLUMN logistics_handler_id INT UNSIGNED NULL AFTER vendor_id',
  'SELECT 1'
);
PREPARE erp_stmt FROM @ddl;
EXECUTE erp_stmt;
DEALLOCATE PREPARE erp_stmt;
