-- Starter roles, permissions, and master catalog for a fresh ERP installation.
INSERT INTO roles (slug, name, description) VALUES
 ('manager', 'Manager', 'Monitoring operasional, approval, dan laporan lengkap'),
 ('admin', 'Admin', 'Operasional lead, pesanan, stok kontainer, dan pengiriman'),
 ('purchasing', 'Purchasing', 'Pengelolaan Purchase Order dan master vendor supplier'),
 ('developer', 'Developer', 'Konfigurasi sistem dan pengelolaan akses');

INSERT INTO permissions (slug, name, module) VALUES
 ('dashboard.view', 'Lihat Dashboard', 'dashboard'),
 ('leads.view', 'Lihat Data Lead', 'leads'),
 ('leads.sync', 'Sinkronisasi Data Lead', 'leads'),
 ('master.view', 'Lihat Master Data', 'master'),
 ('master.manage', 'Kelola Master Data', 'master'),
 ('stock.view', 'Lihat Stok Kontainer', 'stock'),
 ('stock.manage', 'Kelola Stok Kontainer', 'stock'),
 ('orders.view', 'Lihat Pesanan', 'orders'),
 ('orders.manage', 'Buat dan ubah Pesanan', 'orders'),
 ('orders.create_from_lead', 'Buat Pesanan dari Lead', 'orders'),
 ('orders.delete', 'Hapus Pesanan', 'orders'),
 ('materials.view', 'Lihat Pemesanan Bahan Baku', 'materials'),
 ('materials.manage', 'Buat dan ubah Pemesanan Bahan Baku', 'materials'),
 ('po.view', 'Lihat Purchase Order', 'po'),
 ('po.manage', 'Buat dan ubah Purchase Order', 'po'),
 ('po.delete', 'Hapus Purchase Order', 'po'),
 ('shipping.view', 'Lihat Pengiriman', 'shipping'),
 ('shipping.manage', 'Kelola Pengiriman', 'shipping'),
 ('reports.view', 'Lihat Laporan dan Audit', 'reports'),
 ('users.manage', 'Kelola User, Role, dan Permission', 'configuration'),
 ('developer.setup', 'Konfigurasi Sistem dan Health Check', 'configuration');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug IN ('manager', 'developer');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','leads.view','leads.sync','master.view','stock.view','stock.manage',
 'orders.view','orders.manage','orders.create_from_lead','shipping.view','shipping.manage','reports.view'
) WHERE r.slug = 'admin';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN (
 'dashboard.view','leads.view','master.view','master.manage','stock.view','orders.view','orders.manage','materials.view','materials.manage','po.view','po.manage','shipping.view','shipping.manage','reports.view'
) WHERE r.slug = 'purchasing';

INSERT INTO brands (code, name) VALUES
 ('RAJA-STEAK', 'Raja Steak'), ('KOPI-IBUKOTA', 'Kopi Ibukota'),
 ('MYBESTEA', 'MyBestea'), ('SEBLAK-EXPRESS', 'Seblak Express'),
 ('MENTOAST', 'Mentoast'), ('YO-NEED-MIE', 'YouNeedMie');

INSERT INTO package_types (code, name) VALUES
 ('CAT-GEROBAK', 'Gerobak'), ('CAT-KONTAINER', 'Kontainer'), ('CAT-KOPER', 'Koper');

INSERT INTO container_sizes (code, name, length_m, width_m, height_m, is_default) VALUES
 ('STD-3X2X2', '3 m x 2 m x 2 m', 3, 2, 2, 1),
 ('STD-2X1_5X2', '2 m x 1,5 m x 2 m', 2, 1.5, 2, 0);

INSERT INTO system_settings (setting_group, setting_key, setting_value, is_encrypted, description) VALUES
 ('general', 'timezone', 'Asia/Jakarta', 0, 'Zona waktu aplikasi'),
 ('general', 'session_lifetime_minutes', '480', 0, 'Masa aktif sesi dalam menit'),
 ('general', 'sse_heartbeat_seconds', '15', 0, 'Interval heartbeat SSE dalam detik');
