<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Response;

Auth::requireAuth();
Gate::authorize('shipping.view');

$shippingId = (int) ($_GET['id'] ?? 0);
$note = Database::getInstance()->fetch(
    "SELECT s.*, COALESCE(s.domisili, l.domisili) AS domisili,
            o.order_number, l.name AS lead_name, l.phone, l.mitra_id,
            COALESCE(pod.product_name_override, b.name, l.product_name) AS product_name,
            COALESCE(pod.package_name_override, p.variant_name, l.package_name) AS package_name,
            c.container_code, COALESCE(c.custom_size, cs.name) AS container_size,
            v.name AS vendor_name
     FROM shippings s
     INNER JOIN orders o ON o.id = s.order_id
     LEFT JOIN leads l ON l.id = o.lead_id
     LEFT JOIN brands b ON b.id = o.brand_id
     LEFT JOIN packages p ON p.id = o.package_id
     LEFT JOIN package_order_details pod ON pod.order_id = o.id
     LEFT JOIN containers c ON c.id = o.container_id
     LEFT JOIN container_sizes cs ON cs.id = COALESCE(c.container_size_id, o.container_size_id)
     LEFT JOIN vendors v ON v.id = o.vendor_id
     WHERE s.id = :id AND s.deleted_at IS NULL LIMIT 1",
    ['id' => $shippingId]
);
if ($note === null) {
    Response::abort(404, 'Data pengiriman tidak ditemukan.');
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Surat Jalan <?= Response::e($note['invoice_number']) ?></title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #ececea; color: #202124; font: 14px/1.5 Arial, sans-serif; }
    .toolbar { max-width: 800px; margin: 20px auto 12px; display: flex; justify-content: flex-end; }
    button { border: 0; border-radius: 4px; padding: 10px 16px; background: #20262d; color: #fff; font-weight: 700; cursor: pointer; }
    main { max-width: 800px; min-height: 1040px; margin: 0 auto 24px; padding: 48px 54px; background: #fff; }
    header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 20px; border-bottom: 2px solid #20262d; }
    h1 { margin: 0; font-size: 26px; letter-spacing: .4px; }
    .subtitle { margin-top: 5px; color: #555; }
    .invoice { text-align: right; }
    .invoice strong { display: block; font-size: 16px; }
    h2 { margin: 28px 0 10px; font-size: 15px; text-transform: uppercase; letter-spacing: .5px; }
    dl { display: grid; grid-template-columns: 170px 1fr; margin: 0; }
    dt, dd { margin: 0; padding: 8px 0; border-bottom: 1px solid #e4e4e2; }
    dt { color: #555; }
    dd { font-weight: 600; overflow-wrap: anywhere; }
    .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 50px; margin-top: 64px; text-align: center; }
    .signatures div { min-height: 100px; border-top: 1px solid #707070; padding-top: 8px; }
    a { color: #23415e; }
    @media print {
      @page { size: A4; margin: 14mm; }
      body { background: #fff; font-size: 12px; }
      .toolbar { display: none; }
      main { max-width: none; min-height: 0; margin: 0; padding: 0; }
      h1 { font-size: 22px; }
      h2 { margin-top: 20px; }
      .signatures { margin-top: 48px; }
    }
    @media (max-width: 620px) {
      main { min-height: 0; margin: 0 10px 10px; padding: 24px 18px; }
      header { display: block; }
      .invoice { margin-top: 14px; text-align: left; }
      dl { grid-template-columns: 115px 1fr; }
      .signatures { gap: 20px; }
    }
  </style>
</head>
<body>
  <div class="toolbar"><button type="button" onclick="window.print()">Cetak Surat Jalan</button></div>
  <main>
    <header>
      <div><h1>SURAT JALAN</h1><p class="subtitle">Dokumen pengantar pengiriman pesanan</p></div>
      <div class="invoice"><strong><?= Response::e($note['invoice_number']) ?></strong><span>Order <?= Response::e($note['order_number']) ?></span></div>
    </header>

    <h2>Tujuan Pengiriman</h2>
    <dl>
      <dt>Penerima</dt><dd><?= Response::e($note['recipient_name']) ?></dd>
      <dt>Telepon</dt><dd><?= Response::e($note['phone'] ?? '-') ?></dd>
      <dt>Alamat</dt><dd><?= nl2br(Response::e($note['destination_address'])) ?></dd>
      <dt>Domisili</dt><dd><?= Response::e($note['domisili'] ?? '-') ?></dd>
      <dt>Google Maps</dt><dd><?= App\Helpers\maps_link($note['google_maps_url'], 'Buka lokasi') ?></dd>
    </dl>

    <h2>Barang dan Pengiriman</h2>
    <dl>
      <dt>Produk / Paket</dt><dd><?= Response::e(trim(($note['product_name'] ?? '') . ' · ' . ($note['package_name'] ?? ''), ' ·') ?: '-') ?></dd>
      <dt>Kontainer</dt><dd><?= Response::e($note['container_code'] ?? '-') ?></dd>
      <dt>Ukuran</dt><dd><?= Response::e($note['container_size'] ?? '-') ?></dd>
      <dt>Vendor</dt><dd><?= Response::e($note['vendor_name'] ?? '-') ?></dd>
      <dt>Pengirim / Ekspedisi</dt><dd><?= Response::e(App\Helpers\nama_ekspedisi((string) ($note['courier_name'] ?? ''))) ?></dd>
      <dt>Estimasi Ongkir</dt><dd><?= App\Helpers\rupiah($note['estimated_shipping_cost']) ?></dd>
      <dt>Status</dt><dd><?= Response::e($note['status']) ?></dd>
    </dl>

    <div class="signatures"><div>Pengirim / Ekspedisi</div><div>Penerima</div></div>
  </main>
</body>
</html>
