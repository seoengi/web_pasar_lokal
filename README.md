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
3. Jalankan `C:\xampp\php\php.exe database_setup.php --seed-demo` untuk membuat database/tabel dan memuat akun demo. Setup produksi tanpa opsi ini hanya membuat skema dan tidak menambahkan akun demo. Database yang sudah memiliki akun tidak ditimpa.
4. Jalankan `.\start.ps1` dari PowerShell. Skrip memilih PHP XAMPP, memeriksa ekstensi, menjalankan setup yang aman diulang, lalu menyalakan server lokal.

Buka [http://127.0.0.1:8000](http://127.0.0.1:8000). Jangan gunakan PHP development server untuk deployment publik.

## Akun demo development

| Peran | Email | Kata sandi |
| --- | --- | --- |
| Pembeli | `buyer@pasarlokal.test` | `password` |
| Penjual | `seller@pasarlokal.test` | `password` |
| Admin | `admin@pasarlokal.test` | `password` |

Akun demo hanya untuk pengembangan. Setup lokal memasukkan seed hanya ketika tabel akun masih kosong dan dipanggil dengan `--seed-demo` (`start.ps1` melakukannya otomatis).

## Deployment ke Vercel

Proyek menyertakan `vercel.json` dan entry point `api/index.php`. PHP di Vercel memakai runtime komunitas `vercel-php`, bukan runtime resmi Vercel. Runtime yang dikonfigurasi adalah `vercel-php@0.9.0`.

1. Push repository ini ke GitHub lalu impor `seoengi/web_pasar_lokal` di Vercel.
2. Sediakan MySQL/MariaDB yang dapat diakses dari internet. MySQL XAMPP di komputer lokal tidak dapat menjadi database production Vercel. Buat database dan jalankan isi `schema.sql` pada database tersebut.
3. Atur environment variables di pengaturan proyek Vercel: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`. Jangan commit `.env` atau membagikan kredensial database.
4. Deploy ulang setelah variabel tersedia. Buat admin production secara aman melalui CLI menggunakan variabel `INITIAL_ADMIN_NAME`, `INITIAL_ADMIN_EMAIL`, `INITIAL_ADMIN_PASSWORD` pada `database_create_admin.php`; file ini hanya berjalan lewat CLI.

Filesystem Vercel hanya-baca. Sesi dan gambar unggahan deployment karena itu disimpan di tabel MySQL `app_sessions` dan `uploaded_images`; unggahan lokal tetap disimpan di disk. Siapkan backup serta akun database dengan hak minimum sebelum membuka situs untuk umum.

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
- `database_setup.php` — pembuatan skema dan impor seed demo opsional (CLI saja).
- `database_create_admin.php` — membuat admin production dari environment CLI.
- `vercel.json`, `api/index.php` — konfigurasi deployment dan entry point Vercel.
- `storage/seed.json` — data awal akun demo, toko, kategori, dan produk.
- `.env.example` — contoh konfigurasi tanpa rahasia; `.env` lokal diabaikan Git.
- `assets/app.css` — tampilan responsif.
- `router.php` — router PHP lokal dan proteksi folder penyimpanan.
- `.htaccess`, `storage/.htaccess`, `uploads/.htaccess` — aturan Apache dan proteksi file.
- `start.ps1` — pemeriksaan konfigurasi, setup, lalu menjalankan server Windows.

## QA dan status database

- `php -l` digunakan untuk memeriksa file PHP.
- Berhasil tersambung ke MariaDB XAMPP. Database `pasarlokal` dibuat dan seed dimuat; data lokal selanjutnya dapat berubah selama penggunaan.
- PHP XAMPP berhasil merender katalog dari MySQL dan uji round-trip transaksi baca/tulis berhasil tanpa mengubah nilai data.
- Alur registrasi/login, checkout/stok, unggah gambar, pembatalan satu kali, filter, dan pembatasan kepemilikan sebelumnya diuji saat backend masih JSON; alur bisnis tersebut belum diulang pada backend MySQL.
- Pemeriksaan tampilan browser pada seluruh tujuh breakpoint di dokumen desain juga belum dapat dilakukan karena pembatasan socket lokal.
# web_pasar_lokal
