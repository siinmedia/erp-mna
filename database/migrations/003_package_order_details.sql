CREATE TABLE IF NOT EXISTS package_order_details (
  order_id BIGINT UNSIGNED PRIMARY KEY,
  product_name_override VARCHAR(190) NULL,
  package_name_override VARCHAR(190) NULL,
  estimated_shipping_cost DECIMAL(15,2) NULL,
  actual_shipping_cost DECIMAL(15,2) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_package_order_details_order FOREIGN KEY (order_id)
    REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
