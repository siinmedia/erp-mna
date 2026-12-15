CREATE TABLE IF NOT EXISTS material_transaction_assignments (
  material_transaction_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  logistics_handler_id INT UNSIGNED NULL,
  assigned_by BIGINT UNSIGNED NULL,
  assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_material_tx_assignment_tx FOREIGN KEY (material_transaction_id)
    REFERENCES material_transactions(id) ON DELETE CASCADE,
  CONSTRAINT fk_material_tx_assignment_handler FOREIGN KEY (logistics_handler_id)
    REFERENCES logistics_handlers(id) ON DELETE SET NULL,
  CONSTRAINT fk_material_tx_assignment_user FOREIGN KEY (assigned_by)
    REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
