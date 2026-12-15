-- Pastikan izin assignment tersedia dan dibatasi ke role logistik.
INSERT IGNORE INTO permissions (slug, name, module) VALUES
 ('logistics.manage', 'Kelola Operasional Logistik', 'shipping'),
 ('logistics.ready', 'Update Barang Ready dan Pickup', 'shipping'),
 ('logistics.assign', 'Pilih Handler Logistik', 'shipping');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'logistics_leader'
  AND p.slug IN ('dashboard.view', 'orders.view', 'orders.operations', 'orders.complaints', 'logistics.manage', 'logistics.ready', 'logistics.assign');

DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id AND r.slug IN ('admin', 'purchasing')
JOIN permissions p ON p.id = rp.permission_id
  AND p.slug IN ('logistics.manage', 'logistics.ready', 'logistics.assign');
