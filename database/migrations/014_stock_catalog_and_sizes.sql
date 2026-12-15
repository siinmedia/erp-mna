INSERT INTO stock_product_catalog (category_name, product_name, vendor_id, sort_order, is_active)
VALUES
  ('Gerobak Kontainer', 'Kontainer Reguler', NULL, 10, 1),
  ('Gerobak Kontainer', 'Kontainer Platinum Neon Box', NULL, 20, 1),
  ('Gerobak Kontainer', 'Kontainer Premium Neon Box', NULL, 30, 1),
  ('Gerobak Kontainer', 'Kontainer Luxury Neon Box', NULL, 40, 1),
  ('Gerobak Kayu', 'Gerobak Kayu Reguler', NULL, 50, 1),
  ('Gerobak Kayu', 'Gerobak Kayu Platinum', NULL, 60, 1),
  ('Gerobak Kayu', 'Portable Reguler', NULL, 70, 1),
  ('Gerobak Kayu', 'Portable Platinum', NULL, 80, 1)
ON DUPLICATE KEY UPDATE
  sort_order = VALUES(sort_order),
  is_active = 1;

UPDATE container_sizes
SET is_default = 0
WHERE code <> 'STD-3X2X2' AND deleted_at IS NULL;

INSERT INTO container_sizes (code, name, length_m, width_m, height_m, is_default, is_custom, is_active)
VALUES
  ('STD-3X2X2', '3 m x 2 m x 2 m', 3, 2, 2, 1, 0, 1),
  ('STD-2X1_5X2', '2 m x 1,5 m x 2 m', 2, 1.5, 2, 0, 0, 1)
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  length_m = VALUES(length_m),
  width_m = VALUES(width_m),
  height_m = VALUES(height_m),
  is_default = VALUES(is_default),
  is_custom = 0,
  is_active = 1,
  deleted_at = NULL,
  deleted_by = NULL;
