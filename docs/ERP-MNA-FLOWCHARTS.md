# Flowchart ERP MNA

Diagram ini merangkum alur kerja utama. Ringkasan definisi, akses, halaman, dan database ada di [Panduan ERP MNA](ERP-MNA-FEATURES-AND-FLOWS.md).

## 1. Alur besar aplikasi

```mermaid
flowchart LR
    CRM[CRM: data closing] --> LEAD[Leads ERP]
    LEAD -->|Admin / DM| ORDER[Order paket]
    ORDER --> DEC{Jenis paket?}
    DEC -->|Hemat / Superhemat| LEADONLY[Leader Logistik: persiapan bahan]
    DEC -->|Paket lainnya| PAR{Pekerjaan paralel}
    PAR --> RAW[Leader Logistik: persiapan bahan]
    PAR --> UNIT[Purchasing: vendor dan booth]
    LEADONLY --> READY{Bahan siap?}
    READY -->|Ya| COMPLETE_L[Leader Logistik: Complete]
    READY -->|Belum| LEADONLY
    RAW --> BOTH{Bahan siap dan booth siap?}
    UNIT --> BOTH
    BOTH -->|Ya| COMPLETE_P[Purchasing: Complete]
    BOTH -->|Belum| RAW
    COMPLETE_L --> CLOSED[Order ditutup]
    COMPLETE_P --> CLOSED
    CLOSED --> REPORT[Laporan dan audit]
    STOCK[Stok unit] --> UNIT
    ORDER --> SHIP[Pengiriman order]
    SHIP --> FEEDBACK[Feedback publik penerima]
    FEEDBACK --> COMPLAINT[Admin meninjau keluhan]
```

## 2. Order paket: handoff antar-role

```mermaid
flowchart TD
    A[Admin / DM memilih Lead closing] --> B[Isi mitra, brand, paket, booth, desain, ukuran, jadwal]
    B --> C[Simpan order dan catat status awal]
    C --> D{Paket Hemat atau Superhemat?}
    D -->|Ya| E[Leader Logistik pilih PIC bahan baku]
    E --> F[Leader perbarui status persiapan]
    F --> G{Bahan baku Siap?}
    G -->|Tidak| F
    G -->|Ya| H[Leader Logistik tutup Complete]
    D -->|Tidak| I[Leader Logistik siapkan bahan baku]
    D -->|Tidak| J[Purchasing pilih vendor dan urus Booth Kontainer / Booth Kayu]
    I --> K{Bahan Siap?}
    J --> L{Booth siap?}
    K -->|Tidak| I
    L -->|Tidak| J
    K -->|Ya| M[Purchasing melihat status bahan]
    L --> M
    M --> N{Bahan dan booth siap?}
    N -->|Tidak| I
    N -->|Ya| O[Purchasing dapat menutup Complete]
```

**Gerbang status:** server menolak `Complete` pada paket selain Hemat/Superhemat sebelum status persiapan bahan baku `Siap`. Pada Hemat/Superhemat, penutupan dilakukan Leader Logistik setelah bahan siap.

## 3. Transaksi Bahan Baku dari API

```mermaid
flowchart TD
    API[Endpoint get_bahanbaku.php] -->|Muat ulang| CACHE[Snapshot sumber disimpan di database ERP]
    CACHE --> FILTER{Pembayaran Lunas?}
    FILTER -->|Tidak| SKIP[Tidak ditawarkan untuk proses]
    FILTER -->|Ya| LIST[Daftar transaksi lokal: Belum diproses]
    LIST -->|Leader Logistik pilih| ADD[Tambah transaksi ke proses]
    ADD --> DETAIL[Detail proses dan assignment PIC]
    DETAIL --> UPDATE[Perbarui status, hasil cek, dan catatan]
    UPDATE --> STATUS{Hasil pengecekan}
    STATUS -->|Sesuai| SAVE[Simpan perubahan dan log pengguna]
    STATUS -->|Kurang / diganti| NOTE[Isi catatan wajib]
    NOTE --> SAVE
    SAVE --> PROGRESS[Dashboard, filter, dan laporan selisih ongkir]
    API -. status kirim, ekspedisi, resi .-> DETAIL
```

Tahap proses tidak mengunci pengguna ke langkah berikutnya; Leader Logistik dapat memilih status yang sesuai kondisi aktual. Pilihan yang tersedia adalah `Menunggu Diproses`, `Sudah Disiapkan`, `Sudah Dipacking`, `Selesai`, `Terkirim`, dan `Complete`. Status pengiriman sumber dari API tetap ditampilkan terpisah dari status proses internal.

```mermaid
flowchart LR
    UPDATE[Leader Logistik memilih status aktual] --> WAIT[Menunggu Diproses]
    UPDATE --> READY[Sudah Disiapkan]
    UPDATE --> PACKED[Sudah Dipacking]
    UPDATE --> DONE[Selesai]
    UPDATE --> SENT[Terkirim]
    UPDATE --> COMPLETE[Complete]
```

## 4. Pembelian Barang: satu transaksi = satu struk

```mermaid
flowchart TD
    START[Logistik input satu struk] --> HEAD[Isi tanggal, PIC, vendor, sumber dana, dan mode belanja]
    HEAD --> MODE{Shopee atau Offline?}
    MODE -->|Shopee| SHOPEE[Isi total final, ekspedisi/resi bila ada; pembayaran penuh]
    MODE -->|Offline| OFFLINE[Isi biaya yang relevan: kurir, admin, fee, parkir]
    SHOPEE --> ITEMS[Tambahkan satu atau beberapa barang dari katalog Accurate]
    OFFLINE --> ITEMS
    ITEMS --> SAVE[Simpan header, rincian barang, harga, dan audit ke database]
    SAVE --> PAR{Tugas setelah pembelian}
    PAR --> LOG[Leader Logistik: status barang]
    LOG --> ARRIVE{Barang Sampai?}
    ARRIVE -->|Belum| LOG
    ARRIVE -->|Ya| CONDITION[Leader cek kondisi di halaman detail]
    PAR --> FIN[Finance: DP / Lunas dan checklist Accurate]
    FIN --> LOCK{Checklist Accurate disimpan?}
    LOCK -->|Belum| FIN
    LOCK -->|Ya| DEV[Checklist terkunci; hanya Developer dapat mengubah]
    SAVE --> ANALYTICS[Dashboard, histori harga, dan preview harian publik]
    CONDITION --> ANALYTICS
    DEV --> ANALYTICS
```

Preview harian adalah tautan publik baca-saja untuk tanggal yang dipilih dan berlaku tujuh hari. Detail internal tetap memerlukan login dan izin.

## 5. Pengiriman order dan feedback

```mermaid
stateDiagram-v2
    [*] --> Pending
    Pending --> Prepared
    Prepared --> Shipped
    Shipped --> Delivered
    Pending --> Cancelled
    Prepared --> Cancelled
    Shipped --> Cancelled
    Delivered --> FeedbackDibuka: penerima membuka tautan publik
    FeedbackDibuka --> DiterimaBaik
    FeedbackDibuka --> AdaKerusakan: keterangan dan foto opsional
    AdaKerusakan --> ReviewAdmin
    DiterimaBaik --> [*]
    ReviewAdmin --> TindakLanjut
    TindakLanjut --> [*]
```

Status pengiriman memperbarui status order yang terkait: `Shipped` menjadi **Dalam Perjalanan**, dan `Delivered` menjadi **Sampai**.
