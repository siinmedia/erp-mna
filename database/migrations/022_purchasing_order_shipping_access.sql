-- Purchasing (Pak Ari) mengelola jadwal dan status pengiriman dari detail Order.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'purchasing'
  AND p.slug IN ('shipping.view', 'shipping.manage');
