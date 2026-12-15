CREATE TABLE IF NOT EXISTS shipping_feedback_images (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  feedback_id BIGINT UNSIGNED NOT NULL,
  storage_name VARCHAR(80) NOT NULL UNIQUE,
  mime_type VARCHAR(30) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_shipping_feedback_images_feedback (feedback_id),
  CONSTRAINT fk_shipping_feedback_images_feedback
    FOREIGN KEY (feedback_id) REFERENCES shipping_feedback(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
