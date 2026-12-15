INSERT INTO permissions (slug, name, module)
SELECT 'orders.create_from_lead', 'Buat Pesanan dari Lead', 'orders'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE slug = 'orders.create_from_lead');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
INNER JOIN permissions p ON p.slug = 'orders.create_from_lead'
WHERE r.slug IN ('manager', 'admin', 'developer');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
INNER JOIN permissions p ON p.slug IN ('shipping.view', 'shipping.manage')
WHERE r.slug = 'purchasing';
