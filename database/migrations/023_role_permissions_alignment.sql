-- Selaraskan akses berdasarkan penanggung jawab: Admin/DM, Leader Logistik, Purchasing.
INSERT IGNORE INTO permissions (slug, name, module) VALUES
 ('orders.create_from_lead', 'Buat Pesanan dari Lead', 'orders'),
 ('orders.operations', 'Kelola Operasional dan Log Order', 'orders'),
 ('orders.complaints', 'Kelola Complaint dan Penyelesaian', 'orders');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'admin'
  AND p.slug IN ('orders.view', 'orders.manage', 'orders.create_from_lead', 'orders.operations', 'orders.complaints');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'logistics_leader'
  AND p.slug IN ('orders.operations', 'orders.complaints', 'logistics.manage', 'logistics.ready', 'logistics.assign');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'purchasing'
  AND p.slug IN ('shipping.view', 'shipping.manage', 'orders.operations', 'orders.complaints');

DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id AND r.slug = 'admin'
JOIN permissions p ON p.id = rp.permission_id AND p.slug = 'shipping.manage';
