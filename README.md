# Smart Campus Canteen

Aplikasi pemesanan makanan & manajemen kantin kampus. PHP 8.x (PDO) + MySQL/MariaDB, Tailwind CSS (CDN), Alpine.js.
Butuh internet saat dibuka karena Tailwind, Alpine, font, dan foto menu dimuat dari CDN.

## Instalasi (XAMPP / Laragon)
1. Salin folder `projekweb075` ke `htdocs` (XAMPP) atau `www` (Laragon).
2. Jalankan Apache dan MySQL.
3. Impor database: phpMyAdmin > Import > pilih `db_kantin_kampus.sql`.
   Atau lewat terminal: `mysql -u root < db_kantin_kampus.sql`.
   Bila database dari versi sebelumnya sudah ada dan datanya ingin dipertahankan, cukup impor `migrasi_v2.sql`
   (menambah kolom jenis layanan/nomor meja dan pengaturan jumlah meja).
4. Bila MySQL Anda memakai password atau user lain, ubah `config/database.php`
   (atau set env `KANTIN_DB_HOST`, `KANTIN_DB_NAME`, `KANTIN_DB_USER`, `KANTIN_DB_PASS`).
5. Buka `http://localhost/projekweb075/`.
6. Pastikan folder `uploads/menus/` bisa ditulis oleh web server (untuk upload foto menu).

## Akun demo
| Peran  | Email                | Password     |
|--------|----------------------|--------------|
| Admin  | admin@kantin.test    | Admin123!    |
| Tenant | sri@kantin.test      | Tenant123!   |
| Tenant | rangga@kantin.test   | Tenant123!   |
| Tenant | dimas@kantin.test    | Tenant123!   |

Ganti password demo sebelum dipakai di server publik.

## Cara membuka login staf (tidak ada tombol login di header)
- Klik 3 kali cepat pada logo "Smart Campus Canteen" di header, atau
- tekan `Ctrl + Shift + L`, atau
- klik ikon gembok kecil transparan di footer.

Tab "Daftar Tenant" ada di modal yang sama. Admin memilih di menu Pengaturan apakah pendaftar langsung aktif atau menunggu persetujuan (bawaan: menunggu).

## QR Code Meja (makan di tempat)
1. Admin > tab **QR Meja**: isi *Alamat website* yang bisa dibuka dari HP pelanggan (mis. `http://192.168.1.10/projekweb075`,
   bukan `localhost`) dan *Jumlah meja*, lalu **Simpan & buat ulang QR**.
2. Klik **Cetak Semua QR Meja** (A4, tiap kartu bertuliskan "MEJA N") dan tempel di meja masing-masing.
3. Pelanggan scan QR: halaman pesan terbuka dengan nomor meja terisi otomatis (tersimpan 4 jam di perangkat).
   Mereka memilih *Makan di tempat* atau *Bawa pulang*; nomor meja ikut tersimpan di pesanan.
4. Dashboard tenant menampilkan lencana "Meja N" / "Bawa pulang" di setiap pesanan dan notifikasi pesanan baru memuat nomor mejanya.
QR dibuat di browser memakai pustaka lokal `assets/qrcode.js` (MIT), sehingga tidak memerlukan internet.

## Laporan (gabungan: harian / mingguan / bulanan)
- **Tenant**: tab *Laporan* memuat satu tampilan dengan pilihan Harian, Mingguan (Senin-Minggu), atau Bulanan, berisi pendapatan kotor/bersih
  miliknya sendiri, metode bayar, produk terlaris, dan daftar transaksi. Tutup kasir + catatan inovasi dilakukan pada tampilan Harian.
- **Admin**: tab *Laporan* memuat pilihan periode yang sama, tetapi hanya data **operasional** (jumlah transaksi, porsi, status, menu terlaris,
  tempat makan, metode bayar, daftar transaksi per tenant, catatan inovasi). **Tidak ada nilai pendapatan tenant**; hal ini ditegakkan
  di server (query admin tidak mengambil kolom uang), bukan sekadar disembunyikan di tampilan.
- Cetak (print out) dan Export CSV mengikuti periode yang dipilih: `admin/print_report.php?period=daily|weekly|monthly&ref=YYYY-MM-DD[&tenant=ID]`.

## Struktur
```
index.php                  halaman mahasiswa (tanpa login)
api/menus.php              daftar menu + stok real-time (JSON)
api/order.php              POST buat pesanan, GET cek status
auth/login.php, register_tenant.php, logout.php
tenant/dashboard.php, api.php
admin/dashboard.php, api.php, print_report.php, export_csv.php, print_qr.php
assets/qrcode.js           pustaka pembuat QR (lokal)
migrasi_v2.sql             upgrade DB lama ke versi nomor meja
config/database.php        koneksi, session, CSRF, RBAC
config/reports.php         perhitungan laporan harian/mingguan/bulanan (tenant: ada rupiah; admin: hanya operasional)
db_kantin_kampus.sql       skema + data dummy
```

## Aturan bisnis yang dipakai (silakan ubah bila perlu)
- Keranjang berisi banyak tenant dipecah menjadi satu pesanan per tenant, masing-masing punya kode `ORD-YYYYMMDD-001`
  (nomor urut berjalan per hari untuk seluruh kantin, sehingga kode selalu unik).
- Stok berkurang saat pesanan dibuat (dikunci transaksi database agar tidak oversell) dan dikembalikan bila pesanan dibatalkan.
- Status pesanan (Menunggu, Disiapkan, Siap Diambil, Selesai, Batal) terpisah dari status bayar (Lunas / Belum).
  Pendapatan hanya menghitung pesanan yang lunas dan tidak dibatalkan.
- Pendapatan bersih = kotor dikurangi komisi kantin per tenant (bawaan 5%, bisa diubah Admin di Edit Tenant).
- Tenant yang sudah punya riwayat pesanan/laporan tidak bisa dihapus (agar data keuangan aman); gunakan "Nonaktifkan".
- Dashboard tenant memeriksa pesanan baru tiap 5 detik. Notifikasi suara aktif setelah tombol "Aktifkan suara" diklik (aturan browser).
- Export CSV memakai pemisah titik koma (`;`) agar langsung rapi di Excel berbahasa Indonesia.
- Pesanan makan di tempat wajib bernomor meja (1 sampai jumlah meja yang diatur Admin); pesanan bawa pulang tidak memakai meja.
- Pembayaran QRIS/E-Wallet bersifat konfirmasi manual oleh tenant (belum terhubung payment gateway).

## Keamanan
PDO prepared statements, `password_hash`/`password_verify`, RBAC berbasis session (status akun dicek ulang di setiap request,
jadi tenant yang di-suspend langsung keluar), token CSRF di semua POST, pembatasan percobaan login per IP, validasi MIME gambar
upload, dan `.htaccess` yang menolak akses ke `config/` serta mencegah eksekusi script di `uploads/`.
Saat produksi: gunakan HTTPS dan atur `display_errors=Off`.
