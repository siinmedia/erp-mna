-- 019: Workflow operations. Kolom orders sudah tersedia pada schema aktif.
CREATE TABLE IF NOT EXISTS order_operation_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(50) NOT NULL,
  note TEXT NULL,
  actor_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_order_operation_logs_order (order_id, id),
  CONSTRAINT fk_order_operation_logs_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO permissions (slug, name, module) VALUES
 ('orders.operations', 'Kelola Operasional dan Log Order', 'orders'),
 ('orders.complaints', 'Kelola Complaint dan Penyelesaian', 'orders');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('manager','admin','purchasing','logistics_leader','logistics_admin')
AND p.slug IN ('orders.operations','orders.complaints');
