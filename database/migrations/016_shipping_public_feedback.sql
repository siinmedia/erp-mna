SET @schema_name = DATABASE();

SET @has_feedback_token = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'shippings' AND COLUMN_NAME = 'feedback_token'
);
SET @sql = IF(@has_feedback_token = 0,
  'ALTER TABLE shippings ADD COLUMN feedback_token CHAR(64) NULL AFTER status',
  'SELECT 1'
);
PREPARE migration_stmt FROM @sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;

SET @has_feedback_token_index = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'shippings' AND INDEX_NAME = 'uq_shippings_feedback_token'
);
SET @sql = IF(@has_feedback_token_index = 0,
  'CREATE UNIQUE INDEX uq_shippings_feedback_token ON shippings (feedback_token)',
  'SELECT 1'
);
PREPARE migration_stmt FROM @sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;

CREATE TABLE IF NOT EXISTS shipping_feedback (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shipping_id BIGINT UNSIGNED NOT NULL,
  condition_status ENUM('received', 'damaged') NOT NULL,
  reporter_name VARCHAR(190) NULL,
  complaint TEXT NULL,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shipping_feedback_shipping (shipping_id),
  CONSTRAINT fk_shipping_feedback_shipping FOREIGN KEY (shipping_id) REFERENCES shippings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
