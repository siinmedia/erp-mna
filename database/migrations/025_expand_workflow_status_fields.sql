-- Status ERP berkembang mengikuti workflow order dan pengiriman.
-- Ubah ke VARCHAR agar status seperti Dalam Perjalanan dan Sampai tidak terpotong.
ALTER TABLE orders
  MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'Menunggu Kontainer';

ALTER TABLE shippings
  MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'Prepared';

ALTER TABLE containers
  MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'Available';

ALTER TABLE purchase_orders
  MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'Draft';

ALTER TABLE raw_material_orders
  MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'Draft';
