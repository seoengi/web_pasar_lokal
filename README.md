# PasarLokal

Marketplace UMKM responsif dengan katalog produk, keranjang, checkout, akun pembeli, dashboard penjual, dan administrasi dasar.

## Teknologi

Backend memakai PHP native, PDO MySQL, dan skema InnoDB. XAMPP menyediakan PHP 8.3 serta ekstensi `pdo_mysql`; PHP 8.5 yang ada di PATH tidak menyertakan driver MySQL. Composer/Laravel dan dependensi npm tidak diperlukan.

- PHP 8.2+ dengan `PDO` dan `pdo_mysql` aktif
- MySQL/MariaDB, default XAMPP `127.0.0.1:3306`
- Skema di `schema.sql`; data awal di `storage/seed.json`

## Menjalankan aplikasi di Windows

1. Nyalakan **MySQL** dari XAMPP Control Panel.
2. Atur host, port, nama database, dan kredensial di `.env` (konfigurasi lokal XAMPP sudah disiapkan).
3. Jalankan `C:\xampp\php\php.exe database_setup.php` untuk membuat database/tabel dan mengimpor data awal. Jika `storage/data.json` lama tersedia dan database kosong, setup mengimpor file itu; jika tidak, setup memakai `storage/seed.json`. Database yang sudah memiliki akun tidak ditimpa.
4. Jalankan `.\start.ps1` dari PowerShell. Skrip memilih PHP XAMPP, memeriksa ekstensi, menjalankan setup yang aman diulang, lalu menyalakan server lokal.

Buka [http://127.0.0.1:8000](http://127.0.0.1:8000). Jangan gunakan PHP development server untuk deployment publik.

## Akun demo development

| Peran | Email | Kata sandi |
| --- | --- | --- |
| Pembeli | `buyer@pasarlokal.test` | `password` |
| Penjual | `seller@pasarlokal.test` | `password` |
| Admin | `admin@pasarlokal.test` | `password` |

Akun demo hanya untuk pengembangan. Setup memasukkan seed hanya ketika tabel akun masih kosong.

## Fitur

- Beranda, kategori, produk pilihan dan daftar toko.
- Katalog, pencarian, filter kategori dan harga, pengurutan, pagination, detail produk dan profil toko publik.
- Keranjang, checkout per toko, validasi harga/stok di server, transaksi database, status pesanan dan pengembalian stok satu kali saat dibatalkan.
- Registrasi buyer, login/logout, profil buyer, riwayat dan detail pesanannya.
- Seller dapat mengelola profil toko, produk, stok, unggah gambar JPG/PNG/WebP maks. 4 MB, dan pesanan tokonya.
- Admin dapat membuat akun seller beserta toko, mengaktifkan/menonaktifkan akun dan toko, serta mengelola kategori, produk, dan pesanan.
- CSRF token, cookie sesi HttpOnly/SameSite, password hash, escaping keluaran, validasi hak akses/kepemilikan, dan perlindungan unggahan.

## Batasan MVP

- Checkout dibatasi satu toko per pesanan. Konfirmasi pembayaran manual dilakukan di luar aplikasi; tidak ada payment gateway, pelacakan kurir, atau verifikasi pembayaran otomatis.
- Sebelum deployment publik, siapkan HTTPS, backup database, dan kredensial aplikasi dengan hak minimum. Akun demo harus diganti/dinonaktifkan.
- Font dan beberapa gambar demo memakai URL eksternal.

## File proyek

- `index.php` — halaman dan aksi aplikasi.
- `database.php` — koneksi PDO, baca/tulis data, transaksi.
- `schema.sql` — tabel dan relasi MySQL.
- `database_setup.php` — pembuatan skema dan impor seed (CLI saja).
- `storage/seed.json` — data awal akun demo, toko, kategori, dan produk.
- `.env.example` — contoh konfigurasi tanpa rahasia; `.env` lokal diabaikan Git.
- `assets/app.css` — tampilan responsif.
- `router.php` — router PHP lokal dan proteksi folder penyimpanan.
- `.htaccess`, `storage/.htaccess`, `uploads/.htaccess` — aturan Apache dan proteksi file.
- `start.ps1` — pemeriksaan konfigurasi, setup, lalu menjalankan server Windows.

## QA dan status database

- `php -l` digunakan untuk memeriksa file PHP.
- Berhasil tersambung ke MariaDB XAMPP. Database `pasarlokal` dibuat dan seed dimuat: 3 akun, 8 toko, 8 produk, 0 pesanan.
- PHP XAMPP berhasil merender katalog dari MySQL dan uji round-trip transaksi baca/tulis berhasil tanpa mengubah nilai data.
- Alur registrasi/login, checkout/stok, unggah gambar, pembatalan satu kali, filter, dan pembatasan kepemilikan sebelumnya diuji saat backend masih JSON; alur bisnis tersebut belum diulang pada backend MySQL.
- Pemeriksaan tampilan browser pada seluruh tujuh breakpoint di dokumen desain juga belum dapat dilakukan karena pembatasan socket lokal.
# web_pasar_lokal
