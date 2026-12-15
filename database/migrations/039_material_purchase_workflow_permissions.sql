INSERT IGNORE INTO permissions (slug, name, module) VALUES
  ('material_purchases.logistics', 'Perbarui Status dan Pemeriksaan Barang', 'material_purchases'),
  ('material_purchases.finance', 'Catat Pembelian ke Accurate', 'material_purchases');

DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id AND r.slug = 'finance'
JOIN permissions p ON p.id = rp.permission_id AND p.slug = 'material_purchases.manage';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('logistics_leader', 'manager', 'developer')
  AND p.slug = 'material_purchases.logistics';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('finance', 'manager', 'developer')
  AND p.slug = 'material_purchases.finance';
