# Panduan ERP MNA

**Versi dokumen:** 14 Desember 2026  
**Cakupan:** aplikasi PHP native pada workspace ini, alur bisnis yang dikonfirmasi, dan migrasi database sampai `041`. Kondisi server production dapat berbeda jika kode atau migrasinya belum diperbarui.

Dokumen ini menjadi titik awal untuk memahami menu, peran, alur data, aturan status, endpoint, dan pemeliharaan ERP MNA. Flowchart terpisah ada di [ERP-MNA-FLOWCHARTS.md](ERP-MNA-FLOWCHARTS.md).

## Daftar Isi

1. [Ringkasan sistem](#1-ringkasan-sistem)
2. [Peran dan akses](#2-peran-dan-akses)
3. [Order paket dari Lead CRM](#3-order-paket-dari-lead-crm)
4. [Pengiriman order dan feedback](#4-pengiriman-order-dan-feedback)
5. [Stok unit](#5-stok-unit)
6. [Transaksi Bahan Baku](#6-transaksi-bahan-baku)
7. [Pembelian Barang](#7-pembelian-barang)
8. [Dashboard dan laporan](#8-dashboard-dan-laporan)
9. [Data dan audit](#9-data-dan-audit)
10. [Peta halaman dan endpoint](#10-peta-halaman-dan-endpoint)
11. [Database dan migrasi](#11-database-dan-migrasi)
12. [Keamanan dan pemeliharaan](#12-keamanan-dan-pemeliharaan)
13. [Pemecahan masalah](#13-pemecahan-masalah)

## 1. Ringkasan sistem

ERP MNA menghubungkan data closing dari CRM dengan pemrosesan order paket, persiapan bahan baku, pengadaan unit/booth, pengiriman, stok, feedback penerima, laporan, dan audit aktivitas.

### Istilah penting

| Istilah | Arti dalam aplikasi |
| --- | --- |
| Lead | Data closing yang disinkronkan dari CRM. Lead menjadi sumber order paket. |
| Order paket | Pekerjaan pemenuhan paket untuk mitra. Data DM, persiapan bahan baku, vendor booth, dan pengiriman dicatat pada order. |
| Persiapan Bahan Baku | Progres paket yang disiapkan tim Leader Logistik. Ini berbeda dari pembelian barang untuk kebutuhan operasional. |
| Transaksi Bahan Baku | Daftar transaksi lunas dari API eksternal yang disimpan lokal dan diproses Leader Logistik. |
| Pembelian Barang | Pencatatan struk pembelian barang dengan satu transaksi per struk dan beberapa item barang. |
| Unit stok | Unit fisik Gerobak Kontainer atau Gerobak Kayu yang dikelola di inventaris. |
| Complete | Status penutupan proses sesuai jalur kerja dan role yang bertanggung jawab. |

## 2. Peran dan akses

Nama yang dipakai sehari-hari dan slug role aplikasi tidak selalu sama. Admin menjalankan pekerjaan DM. Ari adalah PIC Purchasing dan Nasir adalah PIC Leader Logistik; keduanya dicatat sebagai pengguna/petugas sesuai fitur, bukan otomatis sebagai slug role.

| Role | Tanggung jawab utama |
| --- | --- |
| **Admin / DM** (`admin`) | Meninjau lead closing, membuat order paket, dan melengkapi data mitra, brand/paket, desain, ukuran kontainer, jadwal, sumber paket, serta kebutuhan custom. |
| **Leader Logistik** (`logistics_leader`) | Menugaskan PIC persiapan bahan baku, memperbarui progres/hasil pengecekan transaksi bahan baku, dan mengurus kesiapan barang paket. Dapat mengelola status dan kondisi barang pada Pembelian Barang. |
| **Purchasing** (`purchasing`) | Untuk order paket yang memerlukan unit/booth, memilih vendor, mengelola data unit serta progresnya. Purchasing tidak mengelola jalur paket Hemat/Superhemat. |
| **Finance** (`finance`) | Mencatat pembayaran DP/pelunasan dan checklist input Accurate pada Pembelian Barang. Setelah checklist Accurate tersimpan, perubahan dikunci untuk semua role selain Developer. |
| **Manager** (`manager`) | Akses pengawasan lintas fitur melalui permission bawaan. Dapat melihat proses, laporan, dan konfigurasi sesuai permission aktif. |
| **Developer** (`developer`) | Dukungan teknis dan akses lintas sistem; dapat membantu memperbaiki checklist Accurate yang sudah terkunci. |

Permission aktif dapat berubah di menu **Pengguna & Role** dan tersimpan di `roles`, `permissions`, serta `role_permissions`. Matriks default ada di [`config/permissions.php`](../config/permissions.php); database aktif tetap menjadi penentu akses.

## 3. Order paket dari Lead CRM

### 3.1 Sinkronisasi Lead

1. Pengguna dengan akses sinkronisasi menjalankan sinkronisasi Lead. Sinkronisasi terjadwal juga dapat menggunakan `scripts/lead-sync-cron.php`.
2. Aplikasi mengambil data CRM sesuai URL dan token di konfigurasi sistem. Kredensial tidak disimpan di dokumentasi.
3. Data eksternal dipadankan dengan ID Lead eksternal. Lead baru disimpan; Lead lama diperbarui.
4. Hasil sinkronisasi dan waktu pembaruan disimpan sebagai log.
5. Admin/DM memproses Lead yang belum mempunyai order aktif.

### 3.2 Admin/DM membuat order

Admin/DM memilih brand dan jenis paket, lalu melengkapi detail closing dan kebutuhan order. Paket yang tersedia mengikuti pengaturan jenis paket per brand.

- Jenis booth fisik: **Booth Kontainer** atau **Booth Kayu**.
- Jenis desain: **Standar** atau **Custom**. Desain Custom menggunakan tautan Drive; file tidak diunggah ke ERP.
- Data custom dapat mencakup menu, booth, warna, ukuran, catatan, serta tanggal versi desain.
- Untuk Kontainer, DM memasukkan tinggi, panjang, dan lebar; mengisi jadwal pengiriman dan sumber paket (Jepara/Mobil Towing). Jam kedatangan towing dicatat bila menggunakan Mobil Towing.
- Untuk Booth Kayu, Google Maps tidak diwajibkan pada form order.
- Satu Lead hanya boleh mempunyai satu order aktif. Sistem membuat nomor order dan riwayat status awal.

### 3.3 Jalur kerja order dan batas Complete

Ada dua pekerjaan pada order tertentu: **Persiapan Bahan Baku** oleh Leader Logistik dan **unit/booth** oleh Purchasing. Keduanya dapat berjalan paralel.

| Jenis paket | Persiapan bahan baku | Unit/booth | Siapa menutup Complete |
| --- | --- | --- | --- |
| Paket Superhemat / Hemat | Leader Logistik menugaskan PIC dan memperbarui kesiapan bahan. | Tidak masuk jalur kerja Purchasing. | Leader Logistik setelah bahan siap. |
| Paket lainnya | Leader Logistik menugaskan PIC dan memperbarui kesiapan bahan. | Purchasing memilih vendor dan mengelola Booth Kontainer/Booth Kayu. | Purchasing setelah bahan baku berstatus **Siap**. |

Purchasing dapat melihat progres persiapan bahan baku. Backend menolak `Complete` jika bahan baku belum `Siap`. Status yang dapat ditampilkan bergantung pada jenis paket, status sekarang, dan izin pengguna; service memvalidasi transisi di server.

Status order utama: `Draft`, `Diproses`, `Request`, `Menunggu Dikirim`, `Menunggu Kontainer`, `Barang Ready`, `Pick Up`, `Dalam Perjalanan`, `Sampai`, `Complete`, dan `Cancelled`. Beberapa nilai lama masih diterima demi kompatibilitas. Detail order menggunakan nomor order yang mudah dibaca, bukan ID angka.

## 4. Pengiriman order dan feedback

1. Pengiriman dicatat setelah order/unit masuk tahap siap sesuai alur yang berlaku.
2. Catatan menyimpan nomor pengiriman/faktur, vendor atau ekspedisi, penerima, alamat tujuan, estimasi dan aktual ongkir, serta waktu pengiriman.
3. Status pengiriman `Shipped` memperbarui status order menjadi **Dalam Perjalanan**. `Delivered` memperbarui order menjadi **Sampai**.
4. Tautan feedback publik dibuat untuk penerima. Form meminta status penerimaan; jika ada kerusakan, penerima mengisi keterangan dan dapat melampirkan gambar.
5. Tim meninjau feedback/keluhan dari menu admin dan menindaklanjuti solusi di detail order.

Status shipping yang digunakan service meliputi `Pending`, `Prepared`, `Shipped`, `Delivered`, dan `Cancelled`, sesuai transisi yang diizinkan. Daftar pemantauan ada di `/order-deliveries.php`.

## 5. Stok unit

Halaman utama: `/stock.php`; pengaturan master: `/stock.php?tab=settings`.

- Jenis unit: **Gerobak Kontainer** dan **Gerobak Kayu**.
- Data unit dapat memuat brand, jenis paket, vendor, model, ukuran, kode unit, lokasi, status, dan catatan.
- Pengaturan master mengelola brand, jenis paket per brand, katalog/model stok, ukuran kontainer, dan vendor yang digunakan alur stok/order.
- Status unit dan perpindahannya dicatat dalam tabel movement. Status operasional dapat mencakup `Available`, `Reserved`, `Ready to Ship`, `Shipped`, `Returned`, dan `Damaged`.
- Penerimaan PO unit lama hanya berjalan jika halaman/API PO terkait tersedia dan migration inventaris yang dibutuhkan sudah terpasang. Menu PO yang dihapus dari navigasi tidak berarti service lama otomatis menjadi layar operasional.

## 6. Transaksi Bahan Baku

Menu **Transaksi Bahan Baku** mengambil transaksi dari endpoint sumber `get_bahanbaku.php`. Data yang relevan adalah transaksi dengan status pembayaran **Lunas**. ERP menyimpan snapshot sumber ke database lokal agar daftar dan detail tidak perlu mengunduh seluruh data dari API pada setiap pembukaan halaman.

### Alur kerja

1. Leader Logistik memilih **Muat Ulang Data** untuk mengambil pembaruan API dan menyimpannya ke cache/database lokal.
2. Daftar awal difilter ke transaksi yang **Belum diproses**. Tab/filter **Sudah diproses** menampilkan yang sudah masuk alur.
3. Leader membuka transaksi lunas dan memilih **Tambahkan ke proses**. ID transaksi eksternal dicegah masuk lebih dari sekali.
4. Leader memperbarui status proses, PIC logistik, serta pemeriksaan barang. Status dapat dipilih langsung tanpa mewajibkan urutan satu per satu.
5. Status pengiriman, ekspedisi, dan resi yang berasal dari API bersifat data sumber; status tersebut terpisah dari progres internal persiapan bahan baku.
6. Jika hasil pengecekan menunjukkan barang kurang/diganti, catatan penjelas wajib diisi.
7. Perubahan status, hasil pemeriksaan, catatan, waktu, dan pengguna disimpan ke log lokal.

**Tahap proses internal:** `Menunggu Diproses`, `Sudah Disiapkan`, `Sudah Dipacking`, `Selesai`, `Terkirim`, `Complete`.  
**Hasil pengecekan:** `Belum Dicek`, `Sesuai`, `Barang Kurang`, `Barang Diganti`, `Kurang dan Diganti`.

Menu terkait:

- `/material-transactions.php` — daftar sumber, refresh, detail, dan aksi proses.
- `/material-process.php` — daftar transaksi yang sudah masuk proses, dengan filter status/PIC/tanggal.
- `/material-dashboard.php` — dashboard volume, nominal transaksi, status proses, dan pekerjaan per PIC.
- `/material-shipping-difference.php` — perbandingan selisih ongkir per orang, dengan filter rentang tanggal.

## 7. Pembelian Barang

Menu **Pembelian Barang** adalah pencatatan pembelian operasional, bukan alur order paket dan bukan transaksi API di bagian sebelumnya. **Satu input mewakili satu struk/transaksi** dan transaksi dapat memiliki beberapa baris barang.

### Input transaksi

- PIC pembelian: pilihan kru logistik yang tersedia (Ari atau Nasir).
- Vendor dipilih dari **Pengaturan Vendor Pembelian**. Master ini terpisah dari vendor kontainer/booth.
- Nama barang dicari dari katalog Accurate; satuan mengikuti katalog.
- Jenis belanja membedakan **Offline** dan **Shopee**.
- Shopee menggunakan total final dan wajib dibayar penuh; nomor resi/ekspedisi dicatat untuk pengiriman Shopee.
- Offline dapat mencatat pembayaran **DP** atau **Lunas**. Biaya Kurir, Admin, Fee, dan Parkir dicatat sesuai transaksi.
- Sumber dana, nomor transaksi/struk, tanggal, dan catatan melengkapi header pembelian.
- Setelah disimpan, data, item, dan histori harga barang tersimpan di database.

### Tugas setelah input

| Tugas | Penanggung jawab | Aturan |
| --- | --- | --- |
| Status barang: Pesan / Dalam perjalanan / Sampai | Leader Logistik | Disimpan di halaman detail pembelian. |
| Kondisi barang | Leader Logistik | Diisi pada halaman detail setelah status **Sampai**. Kolom kondisi tidak ditampilkan di tabel daftar. |
| Pembayaran | Finance | Shopee wajib penuh; Offline dapat DP atau Lunas. |
| Checklist input Accurate dan PIC/tanggal | Finance | Jika tanggal kosong saat dicentang, tanggal hari itu digunakan. Setelah tersimpan, hanya Developer yang dapat mengubah checklist; aplikasi meminta konfirmasi sebelum penyimpanan. |
| Vendor pembelian | Pengguna dengan akses kelola | Dikelola pada halaman Pengaturan Vendor Pembelian; vendor transaksi ini terpisah dari vendor paket/unit. |

Dashboard menampilkan total dan rata-rata pembelian per hari, pembelian per vendor/status, nominal, perubahan harga, serta checklist yang terlambat. Alert muncul jika checklist yang diwajibkan belum dicentang dalam tiga hari sesuai aturan di service. Tautan preview transaksi harian bersifat publik, baca-saja, terbatas pada tanggal yang dipilih, dan kedaluwarsa setelah tujuh hari.

URL detail kanonis: `/purchase.php?no=<nomor-transaksi>`. Route lama `/material-purchase-detail.php?id=<angka>` dipertahankan untuk mengalihkan tautan lama ke route kanonis.

Menu terkait:

- `/material-purchases.php` — daftar dan input transaksi.
- `/material-purchase-dashboard.php` — analitik pembelian.
- `/material-purchase-settings.php` — master vendor khusus Pembelian Barang.
- `/material-purchase-share.php?token=…` — tampilan publik untuk token preview yang masih aktif.
- `/purchase.php?no=…` — detail, kondisi barang, status, pembayaran, checklist Accurate, dan riwayat.

## 8. Dashboard dan laporan

- `/dashboard.php` — ringkasan operasional order, unit, pengiriman, dan pekerjaan lain sesuai permission.
- `/reports.php` — analitik order, data pengiriman/selisih ongkir, audit, dan fitur laporan yang tersedia pada build aktif.
- `/material-dashboard.php` — analitik Transaksi Bahan Baku.
- `/material-purchase-dashboard.php` — analitik Pembelian Barang.
- `/developer.php` — koneksi database, konfigurasi, integrasi, dan kesehatan sistem.

Filter, rentang tanggal, dan total pada layar mengikuti query/service masing-masing. Periksa database dan permission aktif bila hasil di browser berbeda dari data lokal.

## 9. Data dan audit

| Area | Tabel utama |
| --- | --- |
| Akun dan izin | `users`, `roles`, `permissions`, `role_permissions`, `password_resets` |
| CRM/order | `leads`, `orders`, `package_order_details`, `order_status_histories`, `order_operation_logs` |
| Stok dan master | `containers`, `stock_movements`, `brands`, `brand_package_types`, `container_sizes`, `vendors`, `stock_product_catalog` |
| Shipping dan feedback | `shippings`, `shipping_feedback`, `shipping_feedback_images` |
| Transaksi Bahan Baku | `material_transaction_source_records`, `material_transactions`, `material_transaction_assignments`, `material_transaction_logs` |
| Pembelian Barang | `material_purchases`, `material_purchase_items`, `material_purchase_logs`, `material_purchase_price_history`, `material_purchase_vendors`, `material_purchase_item_catalog`, `material_purchase_share_links` |
| Sistem | `activity_logs`, `sync_logs`, `system_settings`, `document_sequences` |

Jejak status, log operasional, audit pengguna, dan stock movement memiliki tujuan berbeda. Nama pengguna pada log berasal dari akun yang melakukan perubahan, tidak diisi sebagai placeholder.

## 10. Peta halaman dan endpoint

| Halaman/endpoint | Fungsi |
| --- | --- |
| `/leads.php` | Melihat Lead dan memulai order dari closing. |
| `/orders.php` | Daftar, filter, pagination, dan prioritas order kontainer yang perlu ditinjau. |
| `/order-detail.php?order=<nomor-order>` | Detail order paket berdasarkan nomor order. |
| `/order-deliveries.php` | Pantau pengiriman order. |
| `/shipping-note.php?id=…` | Surat jalan untuk dicetak. |
| `/shipping-feedback.php?t=…` | Form feedback publik bertoken. |
| `/shipping-feedback-admin.php` | Review feedback dan keluhan. |
| `/stock.php` | Stok unit. |
| `/material-transactions.php` | Sumber transaksi lunas dan pemrosesan bahan baku. |
| `/material-process.php` | Daftar proses bahan baku yang sudah dibuat. |
| `/material-dashboard.php` | Dashboard Transaksi Bahan Baku. |
| `/material-shipping-difference.php` | Selisih ongkir per orang. |
| `/material-purchases.php` | Daftar dan input Pembelian Barang. |
| `/purchase.php?no=…` | Detail Pembelian Barang dengan nomor transaksi. |
| `/material-purchase-dashboard.php` | Dashboard Pembelian Barang. |
| `/material-purchase-settings.php` | Vendor khusus Pembelian Barang. |
| `/material-purchase-item-search.php?q=…` | Pencarian item pada katalog Accurate untuk form Pembelian Barang. |
| `/material-purchase-share.php?token=…` | Tautan preview publik baca-saja untuk transaksi pada tanggal tertentu. |
| `/users.php` | Akun, role, dan permission. |
| `/developer.php` | Konfigurasi sistem dan kesehatan integrasi. |
| `/api/lead-sync.php` | Sinkronisasi Lead melalui endpoint aplikasi. |
| `/api/order-action.php`, `/api/shipping-action.php`, `/api/stock-action.php` | Aksi aplikasi untuk order, pengiriman, dan stok. |
| `/api/health-check.php` | Health check yang dibatasi untuk Developer. |

Semua endpoint mutasi harus menggunakan autentikasi, permission, metode POST, validasi server, dan CSRF sesuai implementasinya. Endpoint publik bertoken hanya untuk tampilan/feedback yang memang dirancang publik.

## 11. Database dan migrasi

Migrasi berada di [`database/migrations/`](../database/migrations/). Urutan file merupakan urutan dependency. Untuk instalasi baru gunakan schema awal lalu migrasi lanjutan yang diperlukan; untuk database lama jangan menjalankan ulang schema awal secara sembarang. Pastikan backup dan akun yang menjalankan migrasi memiliki hak DDL yang sesuai.

| Rentang | Perubahan utama |
| --- | --- |
| `001–008` | Schema inti, bahan baku awal, detail order, permission, status PO, serta kategori unit. |
| `009–015` | Brand/vendor/model unit, katalog stok, ukuran, jenis paket per brand, dan hubungan paket-unit. |
| `016–028` | Feedback publik dan gambar, revisi/order operations, handler logistik, jadwal/custom, sinkronisasi permission, perluasan status, kondisi/dimensi kontainer, dan persiapan bahan baku paket. |
| `029–033` | Cache transaksi bahan baku dari API, proses internal, dashboard, assignment PIC, data sumber, dan histori perubahan. |
| `034–041` | Pembelian Barang: header/item/log/histori harga, PIC dan katalog Accurate, satuan, vendor seed, permission Logistik/Finance, pembayaran DP, serta kondisi barang. |

Migrasi terbaru untuk Pembelian Barang yang berkaitan dengan fungsi saat ini: `034`, `035`, `036`, `037`, `038`, `039`, `040`, `041`. Migrasi harus diterapkan pada database yang digunakan server; file SQL yang ada di workspace tidak otomatis berarti sudah diterapkan.

## 12. Keamanan dan pemeliharaan

- Password disimpan dengan hash PHP (`password_hash`), bukan plaintext. Jangan menulis password/API key/token ke dokumentasi atau log yang dapat dibagikan.
- Permission diperiksa pada server; menyembunyikan tombol bukan pengganti Gate/authorization.
- Input form divalidasi di server dan query database menggunakan parameter binding.
- Mutasi form memakai CSRF. Akses gambar/feedback privat melewati route dengan pemeriksaan izin.
- Beberapa data menggunakan soft-delete dan audit log; pastikan memahami retensi sebelum membersihkan data.
- Perubahan kode lokal tidak otomatis masuk ke server. Deploy seluruh file yang saling terkait dan jalankan migrasi yang memang belum diterapkan.
- Error aplikasi dicatat di `storage/logs/error.log`. Detail log dan konfigurasi dapat memuat informasi internal; jangan membagikannya tanpa meninjau/menghapus data sensitif.

## 13. Pemecahan masalah

| Gejala | Langkah pemeriksaan |
| --- | --- |
| 403 saat membuat order dari Lead | Pastikan role mempunyai `orders.create_from_lead` dan Lead belum memiliki order aktif. |
| Detail menampilkan 404 | Pastikan nomor order/transaksi yang dipakai benar dan record belum diarsipkan/dihapus. Order memakai nomor order; Pembelian Barang memakai `purchase.php?no=<nomor-transaksi>`. |
| HTTP 500 | Periksa baris terbaru di `storage/logs/error.log`; cocokkan file/baris, schema database, permission DB, dan migrasi server. Jalankan `php -l` pada file PHP yang berubah untuk menemukan parse error. |
| Tabel Pembelian Barang tidak ditemukan | Periksa penerapan migrasi `034–041` pada database yang benar. |
| Data transaksi bahan baku lambat/tidak terbaru | Daftar mengambil data lokal. Jalankan **Muat Ulang Data** untuk sinkronisasi API, lalu pastikan hasil refresh sukses. |
| Transaksi lunas tidak muncul | Periksa apakah status pembayaran sumber benar-benar `lunas`, lalu refresh sumber. Transaksi yang sudah diproses berada pada filter berbeda. |
| Tombol aksi tidak terlihat | Periksa role aktif dan permission pada menu Pengguna & Role. Developer/Manager tetap tunduk pada kondisi dan validasi domain yang berlaku. |
| Checklist Accurate terkunci | Itu perilaku yang disengaja setelah penyimpanan. Perubahan dilakukan Developer; identitas pelaku perubahan tetap tercatat pada log. |
| Kondisi barang belum bisa diisi | Perbarui status barang menjadi **Sampai** dahulu, lalu simpan kondisi dari halaman detail Pembelian Barang. |
| Dashboard tidak sama dengan daftar | Cocokkan filter tanggal/status dan konfirmasi bahwa semua halaman membaca database/versi aplikasi yang sama. |

### Lokasi kode utama

- [`public/`](../public/) — halaman dan endpoint.
- [`app/Services/`](../app/Services/) — aturan bisnis dan query database.
- [`app/Core/`](../app/Core/) — autentikasi, permission, CSRF, sesi, koneksi database, respons, dan logger.
- [`config/permissions.php`](../config/permissions.php) — role serta permission bawaan.
- [`database/migrations/`](../database/migrations/) — perubahan schema.
