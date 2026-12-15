-- Requires 012_brand_package_types.sql. Seeds the 12 operational package choices for every non-deleted brand.
INSERT INTO brand_package_types (brand_id, package_name, sort_order, is_active)
SELECT b.id, packages.package_name, packages.sort_order, 1
FROM brands b
CROSS JOIN (
  SELECT 1 AS sort_order, 'Paket Superhemat' AS package_name
  UNION ALL SELECT 2, 'Paket Hemat'
  UNION ALL SELECT 3, 'Paket Portable'
  UNION ALL SELECT 4, 'Paket Koper'
  UNION ALL SELECT 5, 'Paket Platinum'
  UNION ALL SELECT 6, 'Paket Kontainer Reguler'
  UNION ALL SELECT 7, 'Paket Kontainer Platinum Neon Box'
  UNION ALL SELECT 8, 'Paket Kontainer Premium Neon Box'
  UNION ALL SELECT 9, 'Paket Kontainer Luxury Neon Box'
  UNION ALL SELECT 10, 'Paket Kontainer Custom'
  UNION ALL SELECT 11, 'Paket Kontainer Full Branding'
  UNION ALL SELECT 12, 'Paket Kontainer Custom Neon Box'
) AS packages
WHERE b.deleted_at IS NULL
ON DUPLICATE KEY UPDATE
  sort_order = VALUES(sort_order),
  is_active = 1;
