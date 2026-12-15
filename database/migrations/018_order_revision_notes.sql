-- 018: Kolom revisi sudah tersedia pada schema aktif. Migration ini hanya menyelaraskan role/permission.
INSERT IGNORE INTO roles (slug, name, description) VALUES
 ('logistics_leader', 'Leader Logistik', 'Kontrol kesiapan barang, revisi unit, pickup, pengiriman, dan penyelesaian order'),
 ('logistics_admin', 'Admin Logistik', 'Administrasi operasional logistik, jadwal, vendor, dan feedback order');
INSERT IGNORE INTO permissions (slug, name, module) VALUES
 ('orders.feedback', 'Kelola Feedback Pesanan', 'orders'),
 ('logistics.manage', 'Kelola Operasional Logistik', 'shipping'),
 ('logistics.ready', 'Update Barang Ready dan Pickup', 'shipping');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('manager','admin','developer','logistics_leader','purchasing')
AND p.slug IN ('orders.feedback','logistics.manage','logistics.ready');
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'logistics_admin'
AND p.slug IN ('dashboard.view','orders.view','orders.manage','orders.feedback','shipping.view','logistics.manage','logistics.ready','reports.view');
