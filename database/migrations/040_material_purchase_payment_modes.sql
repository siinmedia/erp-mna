ALTER TABLE material_purchases
  ADD COLUMN purchase_channel VARCHAR(20) NOT NULL DEFAULT 'offline' AFTER vendor_name,
  ADD COLUMN payment_status VARCHAR(20) NOT NULL DEFAULT 'Lunas' AFTER purchase_channel,
  ADD COLUMN paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER payment_status;

UPDATE material_purchases
SET purchase_channel = CASE WHEN LOWER(vendor_name) = 'shopee' THEN 'shopee' ELSE 'offline' END,
    payment_status = 'Lunas',
    paid_amount = total_amount;
