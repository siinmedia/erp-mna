-- Add the supplier names used by the manual stock catalog.
-- Existing vendors with the same name are left untouched.
INSERT INTO vendors (code, name, is_active)
SELECT catalog.code, catalog.name, 1
FROM (
  SELECT 'MNL-UNIT-KKN' AS code, 'PT Karya Kontainer Nusantara' AS name
  UNION ALL SELECT 'MNL-UNIT-NKI', 'PT Neonbox Kreatif Indonesia'
  UNION ALL SELECT 'MNL-UNIT-PBI', 'PT Premium Booth Indonesia'
  UNION ALL SELECT 'MNL-UNIT-LKM', 'PT Luxury Kreasi Mandiri'
  UNION ALL SELECT 'MNL-UNIT-KKJ', 'PT Kayu Kreasi Jepara'
  UNION ALL SELECT 'MNL-UNIT-PNI', 'PT Portable Niaga Indonesia'
) AS catalog
WHERE NOT EXISTS (
  SELECT 1 FROM vendors existing WHERE existing.name = catalog.name
)
AND NOT EXISTS (
  SELECT 1 FROM vendors existing WHERE existing.code = catalog.code
);
