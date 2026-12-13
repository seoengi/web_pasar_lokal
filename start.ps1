$ErrorActionPreference = 'Stop'

$phpExe = if (Test-Path 'C:\xampp\php\php.exe') { 'C:\xampp\php\php.exe' } else { (Get-Command php -ErrorAction SilentlyContinue).Source }
if (-not $phpExe) { throw 'PHP 8.2 atau lebih baru belum ditemukan di PATH.' }
$modules = & $phpExe -m
if ($modules -notcontains 'PDO' -or $modules -notcontains 'pdo_mysql') {
    throw 'Ekstensi PDO MySQL belum aktif. Gunakan PHP XAMPP atau aktifkan pdo_mysql.'
}
if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }

& $phpExe -l index.php
if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan index.php gagal.' }
& $phpExe -l router.php
if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan router.php gagal.' }
& $phpExe -l database.php
if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan database.php gagal.' }
& $phpExe database_setup.php --seed-demo
if ($LASTEXITCODE -ne 0) { throw 'Setup database gagal. Pastikan MySQL XAMPP berjalan dan .env benar.' }

& $phpExe -S 127.0.0.1:8000 router.php
