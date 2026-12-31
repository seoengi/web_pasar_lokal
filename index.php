<?php

declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('session.use_strict_mode', '1');
require_once __DIR__ . '/database.php';
function database_error(Throwable $e): never
{
    error_log('PasarLokal database error: ' . $e->getMessage());
    if (!headers_sent()) http_response_code(503);
    exit('<main style="font:16px Arial,sans-serif;max-width:680px;margin:12vh auto;padding:24px;color:#202923"><h1>Database PasarLokal belum siap</h1><p>Pastikan MySQL/MariaDB XAMPP berjalan, salin <code>.env.example</code> menjadi <code>.env</code>, lalu jalankan <code>php database_setup.php</code> memakai PHP XAMPP.</p><p>Detail teknis tersimpan di log server.</p></main>');
}
try {
    $sessionPdo = db();
} catch (Throwable $e) {
    database_error($e);
}
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || !empty(getenv('VERCEL'))]);
session_set_save_handler(new MySqlSessionHandler($sessionPdo), true);
session_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
date_default_timezone_set('Asia/Jakarta');
function read_data(): array
{
    return db_read_data();
}
function mutate(callable $fn): mixed
{
    return db_mutate($fn);
}
function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function rupiah(int|float $n): string
{
    return 'Rp' . number_format((float)$n, 0, ',', '.');
}
function user(): ?array
{
    return $_SESSION['user'] ?? null;
}
function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}
function go(string $url): never
{
    header('Location: ' . $url);
    exit;
}
function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}
function post_only(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Metode tidak diizinkan.');
    }
    if (!hash_equals(csrf(), (string)($_POST['_token'] ?? ''))) {
        http_response_code(419);
        exit('Sesi formulir berakhir. Muat ulang halaman.');
    }
}
function require_role(array $roles): void
{
    if (!user()) {
        flash('Masuk terlebih dahulu untuk melanjutkan.', 'error');
        go('?page=login');
    }
    if (!in_array(user()['role'], $roles, true)) {
        http_response_code(403);
        exit('Anda tidak memiliki akses ke halaman ini.');
    }
}
function product_by_id(array $d, int $id): ?array
{
    foreach ($d['products'] as $p) if ((int)$p['id'] === $id) return $p;
    return null;
}
function shop_by_id(array $d, int $id): ?array
{
    foreach ($d['shops'] as $s) if ((int)$s['id'] === $id) return $s;
    return null;
}
function product_image_upload(): ?string
{
    if (empty($_FILES['photo']['tmp_name']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($_FILES['photo']['size'] ?? 0) > 4 * 1024 * 1024) throw new DomainException('Foto harus berukuran maksimal 4 MB.');
    $bytes = file_get_contents($_FILES['photo']['tmp_name']);
    if ($bytes === false) throw new DomainException('Foto tidak dapat dibaca.');
    $mime = null;
    $ext = null;
    if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
        $mime = 'image/jpeg';
        $ext = 'jpg';
    } elseif (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
        $mime = 'image/png';
        $ext = 'png';
    } elseif (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
        $mime = 'image/webp';
        $ext = 'webp';
    }
    $info = @getimagesizefromstring($bytes);
    if (!$mime || !$info || ($info['mime'] ?? '') !== $mime) throw new DomainException('File bukan gambar JPG, PNG, atau WebP yang valid.');
    if (getenv('VERCEL')) return db_store_uploaded_image($mime, $bytes);
    if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0755, true);
    $name = bin2hex(random_bytes(18)) . '.' . $ext;
    if (file_put_contents(__DIR__ . '/uploads/' . $name, $bytes, LOCK_EX) === false) throw new DomainException('Foto gagal disimpan.');
    return 'uploads/' . $name;
}
function image_url(string $image): string
{
    return str_starts_with($image, 'db-image:') ? '?page=media&id=' . rawurlencode(substr($image, 9)) : $image;
}
function product_image_url(string $name, string $image): string
{
    $n = strtolower($name);
    $local = match (true) {
        str_contains($n, 'pisang coklat'), str_contains($n, 'pisang cokelat') => 'assets/products/pisang-coklat-taro.jpg',
        str_contains($n, 'kopi arabika lereng ijen') => 'assets/products/kopi-arabika-ijen.jpg',
        str_contains($n, 'tas anyaman pandan') => 'assets/products/tas_ayam.jpg',
        str_contains($n, 'lilin aromaterapi senja') => 'assets/products/lilin-aromaterapi-senja.jpg',
        default => ''
    };
    return $local !== '' ? $local : image_url($image);
}
function notice(): string
{
    if (empty($_SESSION['flash'])) return '';
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="notice ' . e($f['type']) . '">' . e($f['message']) . '</div>';
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    $data = read_data();
} catch (Throwable $e) {
    database_error($e);
}
if (user()) {
    $sessionUser = null;
    foreach ($data['users'] as $stored) if ((int)$stored['id'] === (int)user()['id']) {
        $sessionUser = $stored;
        break;
    }
    if (!$sessionUser || empty($sessionUser['active'])) {
        $_SESSION = [];
        session_regenerate_id(true);
    } else $_SESSION['user'] = $sessionUser;
}
$page = $_GET['page'] ?? 'home';
if ($method === 'POST') {
    try {
        post_only();
        $action = $_POST['action'] ?? '';
        if ($action === 'register') {
            $name = trim((string)($_POST['name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || !hash_equals($password, (string)($_POST['password_confirmation'] ?? ''))) {
                flash('Periksa nama, email, dan kata sandi. Pastikan konfirmasi kata sandi sesuai.', 'error');
                go('?page=register');
            }
            $id = mutate(function (&$d) use ($name, $email, $password) {
                foreach ($d['users'] as $u) if ($u['email'] === $email) return 0;
                $id = $d['next']['user']++;
                $d['users'][] = ['id' => $id, 'name' => $name, 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'buyer'];
                return $id;
            });
            if (!$id) {
                flash('Email sudah digunakan.', 'error');
                go('?page=register');
            }
            $_SESSION['user'] = ['id' => $id, 'name' => $name, 'email' => $email, 'role' => 'buyer'];
            flash('Akun berhasil dibuat. Selamat datang!');
            go('?page=account');
        }
        if ($action === 'login') {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $pw = (string)($_POST['password'] ?? '');
            $found = null;
            foreach ($data['users'] as $u) if ($u['email'] === $email && password_verify($pw, $u['password'])) {
                $found = $u;
                break;
            }
            if (!$found || empty($found['active'])) {
                flash('Email/kata sandi tidak cocok atau akun sedang dinonaktifkan.', 'error');
                go('?page=login');
            }
            session_regenerate_id(true);
            $_SESSION['user'] = $found;
            flash('Berhasil masuk.');
            go($found['role'] === 'seller' || $found['role'] === 'admin' ? '?page=dashboard' : '?page=account');
        }
        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            session_start();
            flash('Anda telah keluar.');
            go('?page=home');
        }
        if ($action === 'add_cart') {
            $id = (int)($_POST['product_id'] ?? 0);
            $qty = max(1, (int)($_POST['qty'] ?? 1));
            $p = product_by_id($data, $id);
            if (!$p || $p['stock'] < 1) {
                flash('Produk sedang habis.', 'error');
                go('?page=catalog');
            }
            $cart = $_SESSION['cart'] ?? [];
            $cart[$id] = min((int)($cart[$id] ?? 0) + $qty, (int)$p['stock']);
            $_SESSION['cart'] = $cart;
            flash('Produk ditambahkan ke keranjang.');
            go('?page=cart');
        }
        if ($action === 'change_cart') {
            $id = (int)($_POST['product_id'] ?? 0);
            $delta = (int)($_POST['delta'] ?? 0);
            $p = product_by_id($data, $id);
            $cart = $_SESSION['cart'] ?? [];
            if ($p && in_array($delta, [-1, 1], true)) {
                $quantity = max(0, min((int)$p['stock'], (int)($cart[$id] ?? 0) + $delta));
                if ($quantity > 0) $cart[$id] = $quantity;
                else unset($cart[$id]);
            }
            $_SESSION['cart'] = $cart;
            if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                $total = 0;
                foreach ($cart as $productId => $count) {
                    $item = product_by_id($data, (int)$productId);
                    if ($item) $total += (int)$item['price'] * (int)$count;
                }
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'quantity' => (int)($cart[$id] ?? 0),
                    'stock' => (int)($p['stock'] ?? 0),
                    'count' => array_sum($cart),
                    'lineTotal' => rupiah((int)($p['price'] ?? 0) * (int)($cart[$id] ?? 0)),
                    'total' => rupiah($total),
                ]);
                exit;
            }
            go('?page=cart');
        }
        if ($action === 'update_cart') {
            $cart = $_SESSION['cart'] ?? [];
            if (isset($_POST['remove_product'])) {
                $removeId = (int)$_POST['remove_product'];
                unset($cart[$removeId]);
                $_SESSION['cart'] = $cart;
                flash('Produk dihapus dari keranjang.');
                go('?page=cart');
            }
            foreach ($cart as $id => $qty) {
                $n = (int)($_POST['qty'][$id] ?? 0);
                if ($n <= 0) unset($cart[$id]);
                else {
                    $p = product_by_id($data, (int)$id);
                    $cart[$id] = min($n, (int)($p['stock'] ?? 0));
                    if ($cart[$id] < 1) unset($cart[$id]);
                }
            }
            $_SESSION['cart'] = $cart;
            flash('Keranjang diperbarui.');
            go('?page=cart');
        }
        if ($action === 'checkout') {
            require_role(['buyer']);
            $address = trim((string)($_POST['address'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $note = trim((string)($_POST['note'] ?? ''));
            $payment = $_POST['payment'] ?? 'transfer';
            $cart = $_SESSION['cart'] ?? [];
            if (strlen($address) < 10 || strlen($phone) < 8 || !in_array($payment, ['transfer', 'cod'], true) || !$cart) {
                flash('Lengkapi alamat dan nomor telepon, lalu periksa keranjang.', 'error');
                go('?page=checkout');
            }
            $shopIds = [];
            foreach ($cart as $pid => $qty) {
                $cp = product_by_id($data, (int)$pid);
                if ($cp) $shopIds[] = (int)$cp['shop_id'];
            }
            if (count(array_unique($shopIds)) > 1) {
                flash('Checkout dilakukan per toko. Hapus produk toko lain atau buat pesanan terpisah.', 'error');
                go('?page=cart');
            }
            try {
                $orderId = mutate(function (&$d) use ($cart, $address, $phone, $note, $payment) {
                    $items = [];
                    $total = 0;
                    foreach ($cart as $pid => $qty) {
                        $idx = null;
                        foreach ($d['products'] as $i => $p) if ((int)$p['id'] === (int)$pid) {
                            $idx = $i;
                            break;
                        }
                        if ($idx === null) throw new DomainException('Produk dalam keranjang tidak lagi tersedia.');
                        $p = $d['products'][$idx];
                        $shop = shop_by_id($d, (int)$p['shop_id']);
                        if (empty($p['active']) || empty($shop['active']) || (int)$p['stock'] < (int)$qty) throw new DomainException('Stok ' . $p['name'] . ' tidak mencukupi atau produk tidak tersedia.');
                        $items[] = ['product_id' => $p['id'], 'name' => $p['name'], 'image' => $p['image'], 'shop_id' => $p['shop_id'], 'shop_name' => $shop['name'], 'qty' => (int)$qty, 'price' => (int)$p['price']];
                        $total += (int)$p['price'] * (int)$qty;
                    }
                    $id = $d['next']['order']++;
                    foreach ($items as $it) foreach ($d['products'] as &$p) if ((int)$p['id'] === (int)$it['product_id']) {
                        $p['stock'] -= $it['qty'];
                        break;
                    }
                    unset($p);
                    $d['orders'][] = ['id' => $id, 'user_id' => user()['id'], 'items' => $items, 'total' => $total, 'address' => $address, 'phone' => $phone, 'note' => $note, 'payment' => $payment, 'status' => 'Menunggu Konfirmasi', 'created_at' => date('Y-m-d H:i')];
                    return $id;
                });
                unset($_SESSION['cart']);
                flash('Pesanan berhasil dibuat.');
                go('?page=order&id=' . $orderId);
            } catch (DomainException $ex) {
                flash($ex->getMessage(), 'error');
                go('?page=cart');
            }
        }
        if ($action === 'save_product') {
            require_role(['seller', 'admin']);
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $category = trim((string)($_POST['category'] ?? ''));
            $price = (int)($_POST['price'] ?? 0);
            $stock = (int)($_POST['stock'] ?? 0);
            $desc = trim((string)($_POST['description'] ?? ''));
            $img = trim((string)($_POST['image'] ?? ''));
            $existing = $id ? product_by_id($data, $id) : null;
            if ($existing && user()['role'] === 'seller' && (int)$existing['shop_id'] !== (int)user()['shop_id']) {
                http_response_code(403);
                exit('Tidak diizinkan.');
            }
            try {
                $uploaded = product_image_upload();
                if ($uploaded) $img = $uploaded;
            } catch (DomainException $ex) {
                flash($ex->getMessage(), 'error');
                go('?page=product-form' . ($id ? '&id=' . $id : ''));
            }
            if ($img === '' && $existing) $img = $existing['image'];
            $isLocal = (bool)preg_match('~^uploads/[a-f0-9]{36}\.(jpg|png|webp)$~', $img);
            $validUrl = filter_var($img, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($img, PHP_URL_SCHEME)), ['http', 'https'], true);
            if (strlen($name) < 3 || !in_array($category, $data['categories'], true) || $price < 1 || $stock < 0 || strlen($desc) < 10 || (!$validUrl && !$isLocal)) {
                flash('Lengkapi data produk dengan benar. Foto dapat berupa URL HTTP/HTTPS atau unggahan JPG, PNG, WebP maksimal 4 MB.', 'error');
                go('?page=product-form' . ($id ? '&id=' . $id : ''));
            }
            $shopId = user()['role'] === 'seller' ? (int)user()['shop_id'] : (int)($_POST['shop_id'] ?? 1);
            if (!shop_by_id($data, $shopId)) {
                flash('Toko tidak ditemukan.', 'error');
                go('?page=product-form');
            }
            mutate(function (&$d) use ($id, $name, $category, $price, $stock, $desc, $img, $shopId, $existing) {
                if ($id) {
                    foreach ($d['products'] as &$p) if ((int)$p['id'] === $id && (user()['role'] === 'admin' || (int)$p['shop_id'] === (int)user()['shop_id'])) {
                        $p = array_merge($p, ['name' => $name, 'category' => $category, 'price' => $price, 'stock' => $stock, 'description' => $desc, 'image' => $img]);
                        break;
                    }
                    unset($p);
                } else {
                    $d['products'][] = ['id' => $d['next']['product']++, 'name' => $name, 'category' => $category, 'price' => $price, 'stock' => $stock, 'shop_id' => $shopId, 'description' => $desc, 'image' => $img, 'featured' => false, 'active' => true];
                }
            });
            flash('Produk disimpan.');
            go('?page=dashboard');
        }
        if ($action === 'delete_product') {
            require_role(['seller', 'admin']);
            $id = (int)($_POST['id'] ?? 0);
            mutate(function (&$d) use ($id) {
                $d['products'] = array_values(array_filter($d['products'], fn($p) => (int)$p['id'] !== $id || (user()['role'] !== 'admin' && (int)$p['shop_id'] !== (int)user()['shop_id'])));
            });
            flash('Produk dihapus.');
            go('?page=dashboard');
        }
        if ($action === 'order_status') {
            require_role(['seller', 'admin']);
            $id = (int)($_POST['id'] ?? 0);
            $status = (string)($_POST['status'] ?? '');
            $valid = ['Menunggu Konfirmasi', 'Diproses', 'Dikirim / Siap Diambil', 'Selesai', 'Dibatalkan'];
            if (!in_array($status, $valid, true)) {
                flash('Status pesanan tidak valid.', 'error');
                go('?page=dashboard');
            }
            $changed = mutate(function (&$d) use ($id, $status) {
                $transitions = ['Menunggu Konfirmasi' => ['Diproses', 'Dibatalkan'], 'Diproses' => ['Dikirim / Siap Diambil', 'Dibatalkan'], 'Dikirim / Siap Diambil' => ['Selesai'], 'Selesai' => [], 'Dibatalkan' => []];
                foreach ($d['orders'] as &$o) {
                    $owns = user()['role'] === 'admin';
                    foreach ($o['items'] as $it) if ((int)$it['shop_id'] === (int)(user()['shop_id'] ?? -1)) $owns = true;
                    if ((int)$o['id'] === $id && $owns && in_array($status, $transitions[$o['status']] ?? [], true)) {
                        if ($status === 'Dibatalkan') {
                            foreach ($o['items'] as $it) foreach ($d['products'] as &$p) if ((int)$p['id'] === (int)$it['product_id']) $p['stock'] += $it['qty'];
                            unset($p);
                        }
                        $o['status'] = $status;
                        unset($o);
                        return true;
                    }
                }
                unset($o);
                return false;
            });
            flash($changed ? 'Status pesanan diperbarui.' : 'Perubahan status tidak diizinkan atau pesanan tidak ditemukan.', $changed ? 'ok' : 'error');
            go('?page=dashboard');
        }
        if ($action === 'save_category') {
            require_role(['admin']);
            $cat = trim((string)($_POST['category'] ?? ''));
            if (strlen($cat) < 2 || strlen($cat) > 40) {
                flash('Nama kategori harus 2–40 karakter.', 'error');
                go('?page=dashboard#categories');
            }
            mutate(function (&$d) use ($cat) {
                $d['categories'] = $d['categories'] ?? [];
                if (!in_array($cat, $d['categories'], true)) $d['categories'][] = $cat;
            });
            flash('Kategori tersedia untuk produk baru.');
            go('?page=dashboard#categories');
        }
        if ($action === 'delete_category') {
            require_role(['admin']);
            $cat = trim((string)($_POST['category'] ?? ''));
            $used = in_array($cat, array_column($data['products'], 'category'), true);
            if ($used) {
                flash('Kategori masih dipakai produk dan tidak dapat dihapus.', 'error');
                go('?page=dashboard#categories');
            }
            mutate(function (&$d) use ($cat) {
                $d['categories'] = array_values(array_filter($d['categories'], fn($c) => $c !== $cat));
            });
            flash('Kategori dihapus.');
            go('?page=dashboard#categories');
        }
        if ($action === 'save_profile') {
            require_role(['buyer', 'seller']);
            $name = trim((string)($_POST['name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $address = trim((string)($_POST['address'] ?? ''));
            if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || ($phone !== '' && strlen($phone) < 8)) {
                flash('Periksa nama, email, dan nomor telepon.', 'error');
                go('?page=account');
            }
            $ok = mutate(function (&$d) use ($name, $email, $phone, $address) {
                foreach ($d['users'] as &$u) {
                    if ($u['email'] === $email && (int)$u['id'] !== (int)user()['id']) return false;
                    if ((int)$u['id'] === (int)user()['id']) {
                        $u = array_merge($u, ['name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address]);
                        $_SESSION['user'] = $u;
                    }
                }
                unset($u);
                return true;
            });
            flash($ok ? 'Profil diperbarui.' : 'Email sudah digunakan.', $ok ? 'ok' : 'error');
            go(user()['role'] === 'seller' ? '?page=dashboard' : '?page=account');
        }
        if ($action === 'save_shop') {
            require_role(['seller']);
            $name = trim((string)($_POST['name'] ?? ''));
            $city = trim((string)($_POST['city'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            if (strlen($name) < 2 || strlen($city) < 2 || strlen($description) < 10) {
                flash('Lengkapi nama toko, kota, dan deskripsi.', 'error');
                go('?page=shop-profile');
            }
            mutate(function (&$d) use ($name, $city, $description) {
                foreach ($d['shops'] as &$s) if ((int)$s['id'] === (int)user()['shop_id']) $s = array_merge($s, ['name' => $name, 'city' => $city, 'description' => $description]);
                unset($s);
            });
            flash('Profil toko diperbarui.');
            go('?page=dashboard');
        }
        if ($action === 'create_seller') {
            require_role(['admin']);
            $name = trim((string)($_POST['name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            $shopName = trim((string)($_POST['shop_name'] ?? ''));
            $city = trim((string)($_POST['city'] ?? ''));
            if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($shopName) < 2 || strlen($city) < 2) {
                flash('Lengkapi data penjual dan toko. Kata sandi minimal 8 karakter.', 'error');
                go('?page=dashboard#shops');
            }
            $created = mutate(function (&$d) use ($name, $email, $password, $shopName, $city) {
                foreach ($d['users'] as $u) if ($u['email'] === $email) return false;
                $sid = $d['next']['shop']++;
                $uid = $d['next']['user']++;
                $d['shops'][] = ['id' => $sid, 'name' => $shopName, 'city' => $city, 'description' => 'Toko lokal PasarLokal.', 'active' => true];
                $d['users'][] = ['id' => $uid, 'name' => $name, 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'seller', 'shop_id' => $sid, 'active' => true, 'phone' => '', 'address' => ''];
                return true;
            });
            flash($created ? 'Akun penjual dan toko dibuat.' : 'Email sudah digunakan.', $created ? 'ok' : 'error');
            go('?page=dashboard#shops');
        }
        if ($action === 'toggle_user') {
            require_role(['admin']);
            $id = (int)($_POST['id'] ?? 0);
            if ($id === (int)user()['id']) {
                flash('Akun admin yang sedang dipakai tidak dapat dinonaktifkan.', 'error');
                go('?page=dashboard#users');
            }
            mutate(function (&$d) use ($id) {
                foreach ($d['users'] as &$u) if ((int)$u['id'] === $id) $u['active'] = !($u['active'] ?? true);
                unset($u);
            });
            flash('Status akun diperbarui.');
            go('?page=dashboard#users');
        }
        if ($action === 'toggle_shop') {
            require_role(['admin']);
            $id = (int)($_POST['id'] ?? 0);
            mutate(function (&$d) use ($id) {
                foreach ($d['shops'] as &$s) if ((int)$s['id'] === $id) $s['active'] = !($s['active'] ?? true);
                unset($s);
            });
            flash('Status toko diperbarui.');
            go('?page=dashboard#shops');
        }
    } catch (Throwable $e) {
        database_error($e);
    }
}
try {
    $data = read_data();
} catch (Throwable $e) {
    database_error($e);
}
$page = $_GET['page'] ?? 'home';
$q = trim((string)($_GET['q'] ?? ''));
$category = (string)($_GET['category'] ?? '');
$sort = (string)($_GET['sort'] ?? 'popular');
$minPrice = max(0, (int)($_GET['min_price'] ?? 0));
$maxPrice = max(0, (int)($_GET['max_price'] ?? 0));
$cart = $_SESSION['cart'] ?? [];
$cartCount = array_sum($cart);
if ($page === 'media') {
    $image = db_get_uploaded_image((string)($_GET['id'] ?? ''));
    if (!$image) {
        http_response_code(404);
        exit('Gambar tidak ditemukan.');
    }
    header('Content-Type: ' . $image['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Content-Length: ' . strlen($image['data']));
    exit($image['data']);
}
$filtered = array_values(array_filter($data['products'], function ($p) use ($q, $category, $minPrice, $maxPrice, $data) {
    $s = shop_by_id($data, (int)$p['shop_id']);
    return !empty($p['active']) && !empty($s['active']) && (!$q || stripos($p['name'] . ' ' . $p['description'] . ' ' . ($s['name'] ?? ''), $q) !== false) && (!$category || $p['category'] === $category) && (!$minPrice || $p['price'] >= $minPrice) && (!$maxPrice || $p['price'] <= $maxPrice);
}));
if ($sort === 'low') usort($filtered, fn($a, $b) => $a['price'] <=> $b['price']);
elseif ($sort === 'high') usort($filtered, fn($a, $b) => $b['price'] <=> $a['price']);
elseif ($sort === 'new') $filtered = array_reverse($filtered);
$perPage = 12;
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$totalFiltered = count($filtered);
$pageCount = max(1, (int)ceil($totalFiltered / $perPage));
$catalogParams = ['page' => 'catalog', 'q' => $q, 'category' => $category, 'sort' => $sort, 'min_price' => $minPrice, 'max_price' => $maxPrice];
$filtered = array_slice($filtered, ($pageNum - 1) * $perPage, $perPage);
$categories = array_values(array_unique(array_merge($data['categories'] ?? [], array_column($data['products'], 'category'))));
function quantity_control(int $id, int $quantity, int $stock, string $name): string
{
    return '<form method="post" class="quantity-control" data-quantity-control data-product-id="' . $id . '" data-stock="' . $stock . '">' .
        '<input type="hidden" name="_token" value="' . csrf() . '">' .
        '<input type="hidden" name="action" value="change_cart">' .
        '<input type="hidden" name="product_id" value="' . $id . '">' .
        '<button type="submit" name="delta" value="-1" aria-label="Kurangi ' . e($name) . '"' . ($quantity <= 0 ? ' disabled' : '') . '>−</button>' .
        '<span data-quantity aria-live="polite">' . $quantity . '</span>' .
        '<button type="submit" name="delta" value="1" aria-label="Tambah ' . e($name) . '"' . ($quantity >= $stock ? ' disabled' : '') . '>+</button></form>';
}
function product_card(array $p, array $d): string
{
    $shop = shop_by_id($d, (int)$p['shop_id']);
    $stock = $p['stock'] < 1 ? '<span class="stock out">Habis</span>' : ($p['stock'] < 6 ? '<span class="stock low">Sisa ' . $p['stock'] . '</span>' : '');
    return '<article class="product-card"><a class="product-image" href="?page=product&id=' . $p['id'] . '"><img src="' . e(product_image_url($p['name'], $p['image'])) . '" alt="Foto ' . e($p['name']) . '" loading="lazy"><span class="product-category">' . e($p['category']) . '</span></a><div class="product-info"><a class="product-name" href="?page=product&id=' . $p['id'] . '">' . e($p['name']) . '</a><a class="product-shop" href="?page=shop&id=' . $p['shop_id'] . '">' . e($shop['name'] ?? 'Toko Lokal') . ' · ' . e($shop['city'] ?? 'Indonesia') . '</a><div class="product-bottom"><strong>' . rupiah($p['price']) . '</strong>' . $stock . '</div></div></article>';
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#167d68">
    <title><?= e(match ($page) {
                'home' => 'PasarLokal — Produk lokal, cerita istimewa',
                'catalog' => 'Katalog Produk',
                'product' => 'Detail Produk',
                'cart' => 'Keranjang',
                'checkout' => 'Checkout',
                'dashboard' => 'Dashboard',
                default => 'PasarLokal'
            }) ?></title>
    <link rel="preconnect" href="https://images.unsplash.com">
    <link rel="stylesheet" href="assets/app.css?v=<?= substr(hash_file('sha256', __DIR__ . '/assets/app.css'), 0, 12) ?>">
</head>

<body>
    <header class="site-header">
        <div class="header-inner"><a class="brand" href="?page=home"><span class="brand-mark" aria-hidden="true">p</span><span>pasar<span>lokal</span></span></a>
            <form class="search" action="" method="get"><input type="hidden" name="page" value="catalog"><span>⌕</span><input name="q" placeholder="Cari produk lokal..." value="<?= e($q) ?>" aria-label="Cari produk"><button aria-label="Cari">Cari</button></form>
            <nav class="main-nav"><a href="?page=catalog">Jelajahi</a><a href="?page=catalog&category=Makanan">Makanan</a><a href="?page=catalog&category=Kerajinan">Kerajinan</a></nav>
            <div class="header-actions"><a class="icon-link cart-link" href="?page=cart"><span>♧</span><span>Keranjang</span><b data-cart-count <?= $cartCount ? '' : 'hidden' ?>><?= $cartCount ?></b></a><?php if (user()): ?><a class="avatar-link" href="?page=<?= in_array(user()['role'], ['seller', 'admin'], true) ? 'dashboard' : 'account' ?>"><?= e(substr(user()['name'], 0, 1)) ?></a><?php else: ?><a class="login-link" href="?page=login">Masuk</a><a class="button small" href="?page=register">Daftar</a><?php endif; ?></div><button class="mobile-menu" aria-label="Buka menu" aria-expanded="false" aria-controls="mobile-navigation">☰</button>
        </div>
        <div class="mobile-nav" id="mobile-navigation"><a href="?page=catalog">Jelajahi produk</a><a href="?page=cart">Keranjang (<span data-cart-count><?= $cartCount ?></span>)</a><a href="?page=<?= user() ? 'account' : 'login' ?>"><?= user() ? 'Akun saya' : 'Masuk / Daftar' ?></a></div>
    </header>
    <main><?= notice() ?>
        <?php if ($page === 'home'): ?>
            <section class="hero">
                <div class="hero-copy">
                    <div class="eyebrow"><i></i> DARI TANGAN LOKAL, UNTUK SEMUA</div>
                    <h1>Temukan yang<br><em>istimewa</em> di sekitar.</h1>
                    <p>Produk pilihan dari usaha lokal yang punya cerita. Belanja dengan hati, dukung ekonomi negeri.</p>
                    <div class="hero-actions"><a class="button" href="?page=catalog">Jelajahi produk <span>↗</span></a><a class="text-link" href="?page=catalog&sort=new">Lihat produk terbaru <span>→</span></a></div>
                    <div class="hero-proof">
                        <div class="proof-avatars"><i>🌿</i><i>☕</i><i>🧺</i></div><span><b><?= count($data['shops']) ?></b> usaha lokal bergabung</span>
                    </div>
                </div>
                <div class="hero-art"><img class="hero-photo" src="assets/hero/peta-nusantara.png" alt="Ilustrasi peta Nusantara dengan produk unggulan UMKM Indonesia">
                    <div class="floating-note"><span class="note-icon">✳</span><span><b>Dibuat dengan hati</b><small>100% usaha lokal</small></span></div>
                    <div class="hero-stamp">LOCAL<br>IS<br>LOVELY</div>
                </div>
                <div class="hero-index">01 <span></span> 04</div>
            </section>
            <section class="category-section section-wrap">
                <div class="section-heading">
                    <div><span class="eyebrow">PILIHAN UNTUKMU</span>
                        <h2>Jelajahi kategori</h2>
                    </div><a class="text-link" href="?page=catalog">Semua kategori <span>→</span></a>
                </div>
                <div class="category-grid"><?php $icons = ['Makanan' => '🥐', 'Minuman' => '☕', 'Kerajinan' => '🧺', 'Perawatan' => '🌿'];
                                            foreach ($categories as $i => $cat): ?><a href="?page=catalog&category=<?= urlencode($cat) ?>" class="category-tile"><span class="category-icon"><?= $icons[$cat] ?? '✳' ?></span><span><b><?= e($cat) ?></b><small><?= count(array_filter($data['products'], fn($p) => $p['category'] === $cat)) ?> produk</small></span><i>↗</i></a><?php endforeach; ?></div>
            </section>
            <section class="featured-section">
                <div class="section-wrap">
                    <div class="section-heading">
                        <div><span class="eyebrow">DIPILIH DENGAN CERMAT</span>
                            <h2>Favorit minggu ini</h2>
                            <p class="section-sub">Karya terbaik dari para pengusaha lokal.</p>
                        </div><a class="text-link" href="?page=catalog">Lihat semua produk <span>→</span></a>
                    </div>
                    <div class="product-grid"><?php foreach (array_slice(array_values(array_filter($data['products'], fn($p) => $p['featured'] && $p['stock'] > 0 && !empty($p['active']) && !empty(shop_by_id($data, (int)$p['shop_id'])['active']))), 0, 4) as $p) echo product_card($p, $data); ?></div>
                </div>
            </section>
            <section class="story-banner section-wrap">
                <div class="story-image"><img src="assets/story/pengrajin-lokal.jpg" alt="Pengrajin lokal sedang berkarya di ruang kerja" loading="lazy"></div>
                <div class="story-copy"><span class="eyebrow">DAMPAK KECIL, ARTI BESAR</span>
                    <h2>Setiap belanja,<br>ada cerita yang tumbuh.</h2>
                    <p>Di balik setiap produk ada tangan-tangan terampil, keluarga, dan mimpi yang sedang dibangun. Terima kasih sudah memilih produk lokal.</p><a class="button outline" href="?page=catalog">Kenali karya mereka <span>→</span></a>
                    <div class="story-numbers"><span><b><?= count($data['shops']) ?></b><small>Usaha lokal</small></span><span><b><?= count($data['products']) ?></b><small>Produk pilihan</small></span><span><b><?= count(array_unique(array_filter(array_column($data['shops'], 'city')))) ?></b><small>Kota asal</small></span></div>
                </div>
            </section>
            <section class="shop-section section-wrap">
                <div class="section-heading">
                    <div><span class="eyebrow">KISAH DI BALIK PRODUK</span>
                        <h2>Kenalan dengan toko lokal</h2>
                    </div><a class="text-link" href="?page=catalog">Temukan toko <span>→</span></a>
                </div>
                <div class="shop-grid"><?php foreach (array_slice(array_values(array_filter($data['shops'], fn($ss) => !empty($ss['active']))), 0, 4) as $i => $s): ?><a class="shop-card" href="?page=shop&id=<?= $s['id'] ?>"><span class="shop-art art-<?= $i + 1 ?>"><?= ['🍃', '☕', '🧶', '🍯'][$i] ?></span><span class="shop-data"><b><?= e($s['name']) ?></b><small>⌖ <?= e($s['city']) ?></small><em>Lihat produk toko →</em></span></a><?php endforeach; ?></div>
            </section>
            <section class="newsletter">
                <div><span class="eyebrow">KABAR BAIK DARI LOKAL</span>
                    <h2>Cerita baru, langsung ke inbox.</h2>
                    <p>Inspirasi produk lokal dan kabar menarik dari komunitas kami.</p>
                </div>
                <form onsubmit="event.preventDefault();this.innerHTML='<span class=\'success-msg\'>Terima kasih, sampai jumpa di inbox!</span>'"><label class="sr-only" for="news-email">Email</label><input id="news-email" type="email" required placeholder="Alamat email kamu"><button class="button">Ikuti kabar <span>→</span></button></form>
            </section>
        <?php elseif ($page === 'catalog'): ?><section class="page-hero compact">
                <div class="eyebrow">PASAR PILIHAN LOKAL</div>
                <h1>Temukan produk<br><em>favoritmu.</em></h1>
                <p>Produk berkualitas, dibuat dengan cerita dan sepenuh hati.</p>
            </section>
            <section class="catalog section-wrap">
                <aside class="filters">
                    <h3>Filter produk</h3>
                    <form method="get"><input type="hidden" name="page" value="catalog"><label>Cari produk<input name="q" value="<?= e($q) ?>" placeholder="Nama produk atau toko"></label><label>Kategori<select name="category">
                                <option value="">Semua kategori</option><?php foreach ($categories as $c): ?><option <?= $category === $c ? 'selected' : '' ?> value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
                            </select></label><label>Harga minimum<input type="number" name="min_price" min="0" value="<?= e($minPrice ?: '') ?>" placeholder="Rp"></label><label>Harga maksimum<input type="number" name="max_price" min="0" value="<?= e($maxPrice ?: '') ?>" placeholder="Rp"></label><label>Urutkan<select name="sort">
                                <option value="popular">Pilihan kami</option>
                                <option value="low" <?= $sort === 'low' ? 'selected' : '' ?>>Harga terendah</option>
                                <option value="high" <?= $sort === 'high' ? 'selected' : '' ?>>Harga tertinggi</option>
                                <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>Terbaru</option>
                            </select></label><button class="button full">Terapkan filter</button></form>
                </aside>
                <div class="catalog-main">
                    <div class="catalog-toolbar"><span><b><?= count($filtered) ?></b> produk ditemukan</span><span>Produk lokal, dikurasi untukmu ✳</span></div><?php if ($filtered): ?><div class="product-grid"><?php foreach ($filtered as $p) echo product_card($p, $data); ?></div><?php else: ?><div class="empty-state"><span>⌕</span>
                            <h3>Belum ada produk yang cocok</h3>
                            <p>Coba kata kunci atau kategori lain.</p><a class="button" href="?page=catalog">Lihat semua produk</a>
                        </div><?php endif; ?><?php if ($pageCount > 1): ?><nav class="pagination" aria-label="Halaman katalog"><?php if ($pageNum > 1): ?><a href="<?= e('?' . http_build_query($catalogParams + ['p' => $pageNum - 1])) ?>">← Sebelumnya</a><?php endif; ?> <span>Halaman <?= $pageNum ?> dari <?= $pageCount ?></span> <?php if ($pageNum < $pageCount): ?><a href="<?= e('?' . http_build_query($catalogParams + ['p' => $pageNum + 1])) ?>">Berikutnya →</a><?php endif; ?></nav><?php endif; ?>
                </div>
            </section>
            <?php elseif ($page === 'product'): $p = product_by_id($data, (int)($_GET['id'] ?? 0));
            $ps = $p ? shop_by_id($data, (int)$p['shop_id']) : null;
            if (!$p || empty($p['active']) || empty($ps['active'])): ?><div class="empty-state section-wrap">
                    <h2>Produk tidak ditemukan</h2><a href="?page=catalog">Kembali ke katalog</a>
                </div><?php else: $s = shop_by_id($data, (int)$p['shop_id']); ?><section class="product-detail section-wrap">
                    <div class="breadcrumbs"><a href="?page=home">Beranda</a> / <a href="?page=catalog">Produk</a> / <?= e($p['name']) ?></div>
                    <div class="detail-layout">
                        <div class="detail-image"><img src="<?= e(product_image_url($p['name'], $p['image'])) ?>" alt="Foto <?= e($p['name']) ?>"></div>
                        <div class="detail-info"><span class="eyebrow"><?= e($p['category']) ?> · PRODUK LOKAL</span>
                            <h1><?= e($p['name']) ?></h1><a class="detail-shop" href="?page=shop&id=<?= $s['id'] ?>">⌖ <?= e($s['name']) ?>, <?= e($s['city']) ?> <span>↗</span></a>
                            <div class="detail-price"><?= rupiah($p['price']) ?></div>
                            <div class="stock-detail"><?= $p['stock'] > 0 ? '● Tersedia · stok ' . $p['stock'] : '○ Stok habis' ?></div>
                            <p class="detail-description"><?= nl2br(e($p['description'])) ?></p><?php if ($p['stock'] > 0): ?><form method="post" class="add-form"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="add_cart"><input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                                <div class="detail-quantity"><label for="detail-qty">Jumlah</label><div class="detail-stepper" data-detail-stepper>
                                    <button type="button" data-step="-1" aria-label="Kurangi jumlah" disabled>−</button>
                                    <input id="detail-qty" name="qty" type="number" min="1" max="<?= $p['stock'] ?>" value="1" required>
                                    <button type="button" data-step="1" aria-label="Tambah jumlah" <?= $p['stock'] <= 1 ? 'disabled' : '' ?>>+</button>
                                </div></div><button class="button">Tambah ke keranjang <span>→</span></button></form><?php endif; ?><div class="detail-promise"><span>♧</span>
                                <div><b>Dikirim langsung dari <?= e($s['city']) ?></b><small>Dukung usaha dan pengrajin lokal.</small></div>
                            </div>
                        </div>
                    </div>
                </section><?php endif; ?>
        <?php elseif ($page === 'cart'): ?><section class="section-wrap page-content">
                <div class="page-title"><span class="eyebrow">BELANJAANMU</span>
                    <h1>Keranjang <em>belanja.</em></h1>
                    <p>Periksa lagi pilihan produk lokalmu.</p>
                </div><?php if (!$cart): ?><div class="empty-state"><span>♧</span>
                        <h3>Keranjangmu masih kosong</h3>
                        <p>Temukan produk lokal yang punya cerita.</p><a class="button" href="?page=catalog">Jelajahi produk</a>
                    </div><?php else: $total = 0; ?>
                        <div class="cart-layout">
                            <div class="cart-items"><?php foreach ($cart as $id => $qty): $p = product_by_id($data, (int)$id);
                                                        if (!$p) continue;
                                                        $s = shop_by_id($data, (int)$p['shop_id']);
                                                        $total += $p['price'] * $qty; ?><article class="cart-item"><img src="<?= e(product_image_url($p['name'], $p['image'])) ?>" alt="Foto <?= e($p['name']) ?>">
                                        <div class="cart-item-info"><a href="?page=product&id=<?= $p['id'] ?>"><b><?= e($p['name']) ?></b></a><small><?= e($s['name']) ?> · <?= rupiah($p['price']) ?> / buah</small><strong data-line-total><?= rupiah($p['price'] * $qty) ?></strong></div>
                                        <?= quantity_control((int)$id, (int)$qty, (int)$p['stock'], $p['name']) ?>
                                        <button type="submit" class="cart-icon-button cart-remove" form="remove-cart-<?= $id ?>" title="Buang produk" aria-label="Buang <?= e($p['name']) ?> dari keranjang">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M9 6V4h6v2M6 6l1 15h10l1-15M10 10v7m4-7v7"/></svg>
                                        </button>
                                    </article><?php endforeach; ?></div>
                            <aside class="order-summary">
                                <h3>Ringkasan</h3>
                                <div><span>Subtotal</span><b data-cart-total><?= rupiah($total) ?></b></div>
                                <div><span>Pengiriman</span><span>Dihitung penjual</span></div>
                                <hr>
                                <div class="summary-total"><span>Total sementara</span><b data-cart-total><?= rupiah($total) ?></b></div>
                                <p>Biaya pengiriman dikonfirmasi penjual setelah pesanan dibuat.</p><a class="button full" href="?page=checkout">Lanjut checkout <span>→</span></a><a class="text-link centered" href="?page=catalog">Lanjut belanja</a>
                            </aside>
                        </div>
                    <?php foreach ($cart as $id => $qty): ?>
                        <form method="post" id="remove-cart-<?= (int)$id ?>">
                            <input type="hidden" name="_token" value="<?= csrf() ?>">
                            <input type="hidden" name="action" value="update_cart">
                            <input type="hidden" name="remove_product" value="<?= (int)$id ?>">
                        </form>
                    <?php endforeach; endif; ?>
            </section>
        <?php elseif ($page === 'checkout'): require_role(['buyer']);
            $cart = $_SESSION['cart'] ?? [];
            $total = 0;
            foreach ($cart as $id => $qty) {
                $p = product_by_id($data, (int)$id);
                if ($p) $total += $p['price'] * $qty;
            } ?><section class="section-wrap page-content">
                <div class="page-title"><span class="eyebrow">LANGKAH TERAKHIR</span>
                    <h1>Atur pengiriman <em>pesanan.</em></h1>
                </div><?php if (!$cart): ?><div class="empty-state">
                        <h3>Keranjangmu kosong</h3><a class="button" href="?page=catalog">Jelajahi produk</a>
                    </div><?php else: ?><form method="post" class="checkout-layout"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="checkout">
                        <div class="checkout-fields">
                            <section class="form-card">
                                <h2>Informasi penerima</h2><label>Nama penerima<input value="<?= e(user()['name']) ?>" readonly></label><label>Nomor telepon<input name="phone" required minlength="8" value="<?= e(user()['phone'] ?? '') ?>" placeholder="08xxxxxxxxxx"></label><label>Alamat lengkap<textarea name="address" required minlength="10" rows="3" placeholder="Jalan, nomor rumah, kelurahan, kecamatan, kota, kode pos"><?= e(user()['address'] ?? '') ?></textarea></label><label>Catatan untuk penjual <span class="muted">(opsional)</span><textarea name="note" rows="2" placeholder="Patokan rumah atau catatan lainnya"></textarea></label>
                            </section>
                            <section class="form-card">
                                <h2>Metode pembayaran</h2><label class="radio-choice"><input type="radio" name="payment" value="transfer" checked><span><b>Transfer bank manual</b><small>Detail rekening akan dikonfirmasi penjual.</small></span></label><label class="radio-choice"><input type="radio" name="payment" value="cod"><span><b>Bayar saat diterima</b><small>Konfirmasi ketersediaan dengan penjual.</small></span></label>
                            </section>
                        </div>
                        <aside class="order-summary">
                            <h3>Pesananmu</h3><?php foreach ($cart as $id => $qty): $p = product_by_id($data, (int)$id);
                                                    if ($p): ?><div class="mini-item"><span><?= e($p['name']) ?> <small>× <?= $qty ?></small></span><b><?= rupiah($p['price'] * $qty) ?></b></div><?php endif;
                                                                                                                                                                                            endforeach; ?>
                            <hr>
                            <div class="summary-total"><span>Total produk</span><b><?= rupiah($total) ?></b></div>
                            <p>Harga dan ketersediaan diperiksa kembali saat pesanan dibuat. Pembayaran manual belum diverifikasi otomatis.</p><button class="button full">Buat pesanan <span>→</span></button>
                        </aside>
                    </form><?php endif; ?>
            </section>
        <?php elseif ($page === 'login' || $page === 'register'): ?><style>
                @import url('assets/auth.css');
            </style>
            <section class="auth-wrap">
                <div class="auth-art"><img class="auth-panel-image" src="<?= $page === 'login' ? 'assets/auth/login-panel.jpg' : 'assets/auth/register-panel.jpg' ?>" alt="Ilustrasi pasar Nusantara dan pesan PasarLokal untuk pembeli"></div>
                <div class="auth-form"><a class="text-link" href="?page=home">← Kembali ke beranda</a><span class="eyebrow"><?= $page === 'login' ? 'SELAMAT DATANG KEMBALI' : 'DAFTAR AKUN BARU' ?></span>
                    <h1><?= $page === 'login' ? 'Masuk ke akunmu.' : 'Buat akun baru.' ?></h1>
                    <p><?= $page === 'login' ? 'Gabung dan dukung usaha lokal di sekitarmu.' : 'Bergabunglah dengan PasarLokal dan mulai jelajahi produk lokal terbaik.' ?></p>
                    <form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="<?= $page === 'login' ? 'login' : 'register' ?>"><?php if ($page === 'register'): ?><label>Nama lengkap<input name="name" required minlength="2" autocomplete="name" placeholder="Nama kamu"></label><?php endif; ?><label>Email<input name="email" required type="email" autocomplete="email" placeholder="nama@email.com"></label><label>Kata sandi<input name="password" required type="password" minlength="8" autocomplete="<?= $page === 'login' ? 'current-password' : 'new-password' ?>" placeholder="Minimal 8 karakter"></label><?php if ($page === 'register'): ?><label>Konfirmasi kata sandi<input name="password_confirmation" required type="password" minlength="8" autocomplete="new-password" placeholder="Ulangi kata sandi"></label><?php endif; ?><button class="button full"><?= $page === 'login' ? 'Masuk' : 'Daftar akun' ?> <span>→</span></button></form>
                    <p class="auth-switch"><?= $page === 'login' ? 'Belum punya akun?' : 'Sudah punya akun?' ?> <a href="?page=<?= $page === 'login' ? 'register' : 'login' ?>"><?= $page === 'login' ? 'Daftar di sini' : 'Masuk' ?></a></p><?php if (empty(getenv('VERCEL'))): ?><div class="demo-hint"><b>Akun demo development</b><br>Buyer: buyer@pasarlokal.test · Seller: seller@pasarlokal.test · Admin: admin@pasarlokal.test<br>Kata sandi semua: <code>password</code></div><?php endif; ?>
                </div>
                </div>
            </section>
        <?php elseif ($page === 'account'): require_role(['buyer']);
            $orders = array_values(array_filter($data['orders'], fn($o) => (int)$o['user_id'] === (int)user()['id'])); ?><section class="section-wrap page-content">
                <div class="account-head">
                    <div><span class="eyebrow">RUANG PERSONAL</span>
                        <h1>Halo, <?= e(user()['name']) ?>.</h1>
                        <p>Senang melihatmu kembali di PasarLokal.</p>
                    </div>
                    <form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="logout"><button class="button outline">Keluar</button></form>
                </div>
                <div class="form-card">
                    <h2>Pesanan saya</h2><?php if (!$orders): ?><div class="empty-inline">Belum ada pesanan. <a href="?page=catalog">Yuk, temukan produk lokal pertamamu.</a></div><?php else: ?><div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Pesanan</th>
                                        <th>Tanggal</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody><?php foreach (array_reverse($orders) as $o): ?><tr>
                                            <td>#PL-<?= str_pad((string)$o['id'], 5, '0', STR_PAD_LEFT) ?></td>
                                            <td><?= e($o['created_at']) ?></td>
                                            <td><?= rupiah($o['total']) ?></td>
                                            <td><span class="status-pill"><?= e($o['status']) ?></span></td>
                                            <td><a href="?page=order&id=<?= $o['id'] ?>">Detail →</a></td>
                                        </tr><?php endforeach; ?></tbody>
                            </table>
                        </div><?php endif; ?>
                </div>
                <div class="form-card" style="margin-top:18px">
                    <h2>Profil pembeli</h2>
                    <form method="post" class="product-edit-form"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="save_profile"><label>Nama lengkap<input name="name" required value="<?= e(user()['name']) ?>"></label><label>Email<input type="email" name="email" required value="<?= e(user()['email']) ?>"></label><label>Nomor telepon<input name="phone" value="<?= e(user()['phone'] ?? '') ?>"></label><label>Alamat tersimpan<textarea name="address" rows="3"><?= e(user()['address'] ?? '') ?></textarea></label><button class="button">Simpan profil</button></form>
                </div>
            </section>
            <?php elseif ($page === 'order'): require_role(['buyer', 'seller', 'admin']);
            $o = null;
            foreach ($data['orders'] as $candidate) if ((int)$candidate['id'] === (int)($_GET['id'] ?? 0)) $o = $candidate;
            if (!$o || (user()['role'] === 'buyer' && (int)$o['user_id'] !== (int)user()['id']) || (user()['role'] === 'seller' && !array_filter($o['items'], fn($it) => (int)$it['shop_id'] === (int)user()['shop_id']))) {
                http_response_code(404); ?><div class="empty-state section-wrap">
                    <h2>Pesanan tidak ditemukan</h2><a href="?page=account">Kembali</a>
                </div><?php } else { ?><section class="section-wrap page-content"><a href="?page=account" class="text-link">← Kembali</a>
                    <div class="page-title"><span class="eyebrow">DETAIL PESANAN</span>
                        <h1>Pesanan #PL-<?= str_pad((string)$o['id'], 5, '0', STR_PAD_LEFT) ?></h1>
                        <p><?= e($o['created_at']) ?> · <span class="status-pill"><?= e($o['status']) ?></span></p>
                    </div>
                    <div class="cart-layout">
                        <div class="cart-items"><?php foreach ($o['items'] as $it): ?><article class="cart-item"><img src="<?= e(product_image_url($it['name'], $it['image'])) ?>" alt="Foto <?= e($it['name']) ?>">
                                    <div class="cart-item-info"><b><?= e($it['name']) ?></b><small><?= e($it['shop_name']) ?> · <?= $it['qty'] ?> buah</small><strong><?= rupiah($it['price'] * $it['qty']) ?></strong></div>
                                </article><?php endforeach; ?></div>
                        <aside class="order-summary">
                            <h3>Informasi pengiriman</h3>
                            <p><?= e($o['address']) ?><br><?= e($o['phone']) ?></p>
                            <div><span>Pembayaran</span><b><?= $o['payment'] === 'cod' ? 'Bayar saat diterima' : 'Transfer manual' ?></b></div>
                            <hr>
                            <div class="summary-total"><span>Total</span><b><?= rupiah($o['total']) ?></b></div>
                            <p>Status pembayaran manual perlu dikonfirmasi langsung oleh penjual.</p>
                        </aside>
                    </div>
                </section><?php } ?>
            <?php elseif ($page === 'shop'): $publicShop = shop_by_id($data, (int)($_GET['id'] ?? 0));
            if (!$publicShop || empty($publicShop['active'])): ?><section class="section-wrap page-content">
                    <div class="empty-state">
                        <h2>Toko tidak ditemukan</h2><a class="button" href="?page=catalog">Jelajahi produk</a>
                    </div>
                </section><?php else: $shopProducts = array_values(array_filter($data['products'], fn($p) => (int)$p['shop_id'] === (int)$publicShop['id'] && !empty($p['active']))); ?><section class="page-hero compact">
                    <div class="eyebrow">TOKO LOKAL · <?= e($publicShop['city']) ?></div>
                    <h1><?= e($publicShop['name']) ?></h1>
                    <p><?= e($publicShop['description']) ?></p>
                </section>
                <section class="section-wrap page-content">
                    <div class="section-heading">
                        <div><span class="eyebrow">ETALASE TOKO</span>
                            <h2><?= count($shopProducts) ?> produk</h2>
                        </div>
                    </div><?php if ($shopProducts): ?><div class="product-grid"><?php foreach ($shopProducts as $sp) echo product_card($sp, $data); ?></div><?php else: ?><div class="empty-state">Belum ada produk aktif di toko ini.</div><?php endif; ?>
                </section><?php endif; ?>
            +<?php elseif ($page === 'shop-profile'): require_role(['seller']);
                $sellerShop = shop_by_id($data, (int)user()['shop_id']); ?><section class="section-wrap page-content"><a class="text-link" href="?page=dashboard">← Dashboard</a>
                <div class="page-title"><span class="eyebrow">TOKO SAYA</span>
                    <h1>Profil <em>toko.</em></h1>
                </div>
                <form method="post" class="form-card product-edit-form"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="save_shop"><label>Nama toko<input name="name" required value="<?= e($sellerShop['name'] ?? '') ?>"></label><label>Kota<input name="city" required value="<?= e($sellerShop['city'] ?? '') ?>"></label><label>Deskripsi<textarea name="description" required minlength="10" rows="4"><?= e($sellerShop['description'] ?? '') ?></textarea></label><button class="button">Simpan profil toko</button></form>
            </section>
            +<?php elseif ($page === 'admin-users'): require_role(['admin']); ?><section class="section-wrap page-content">
                <div class="page-title"><span class="eyebrow">ADMINISTRASI</span>
                    <h1>Pengguna & <em>penjual.</em></h1>
                    <p>Kelola akses akun. Penjual baru dibuat bersama tokonya.</p>
                </div>
                <form method="post" class="form-card product-edit-form">
                    <h2>Tambah akun penjual dan toko</h2><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="create_seller">
                    <div class="field-row"><label>Nama pemilik<input name="name" required minlength="2"></label><label>Email login<input type="email" name="email" required></label><label>Kata sandi awal<input type="password" name="password" required minlength="8"></label></div>
                    <div class="field-row"><label>Nama toko<input name="shop_name" required></label><label>Kota<input name="city" required></label></div><button class="button">Buat akun penjual</button>
                </form>
                <div class="form-card" style="margin-top:18px">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nama</th>
                                    <th>Email</th>
                                    <th>Peran</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody><?php foreach ($data['users'] as $au): ?><tr>
                                        <td><?= e($au['name']) ?></td>
                                        <td><?= e($au['email']) ?></td>
                                        <td><?= e($au['role']) ?></td>
                                        <td><?= $au['active'] ? 'Aktif' : 'Nonaktif' ?></td>
                                        <td><?php if ((int)$au['id'] !== (int)user()['id']): ?><form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="toggle_user"><input type="hidden" name="id" value="<?= $au['id'] ?>"><button class="button small outline"><?= $au['active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form><?php else: ?>Akun aktif<?php endif; ?></td>
                                    </tr><?php endforeach; ?></tbody>
                        </table>
                    </div>
                </div><a class="text-link" href="?page=dashboard">← Kembali ke dashboard</a>
            </section>
            +<?php elseif ($page === 'admin-shops'): require_role(['admin']); ?><section class="section-wrap page-content">
                <div class="page-title"><span class="eyebrow">ADMINISTRASI</span>
                    <h1>Toko <em>lokal.</em></h1>
                    <p>Aktifkan atau nonaktifkan etalase toko.</p>
                </div>
                <div class="form-card">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nama toko</th>
                                    <th>Kota</th>
                                    <th>Deskripsi</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody><?php foreach ($data['shops'] as $as): ?><tr>
                                        <td><?= e($as['name']) ?></td>
                                        <td><?= e($as['city']) ?></td>
                                        <td><?= e($as['description']) ?></td>
                                        <td><?= $as['active'] ? 'Aktif' : 'Nonaktif' ?></td>
                                        <td>
                                            <form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="toggle_shop"><input type="hidden" name="id" value="<?= $as['id'] ?>"><button class="button small outline"><?= $as['active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
                                        </td>
                                    </tr><?php endforeach; ?></tbody>
                        </table>
                    </div>
                </div><a class="text-link" href="?page=dashboard">← Kembali ke dashboard</a>
            </section>
            <?php elseif (in_array($page, ['dashboard', 'product-form'], true)): require_role(['seller', 'admin']);
                $isAdmin = user()['role'] === 'admin';
                $myProducts = array_values(array_filter($data['products'], fn($p) => $isAdmin || (int)$p['shop_id'] === (int)user()['shop_id']));
                $shop = $isAdmin ? null : shop_by_id($data, (int)user()['shop_id']);
                $myOrders = array_values(array_filter($data['orders'], function ($o) use ($isAdmin) {
                    if ($isAdmin) return true;
                    foreach ($o['items'] as $it) if ((int)$it['shop_id'] === (int)user()['shop_id']) return true;
                    return false;
                }));
                if ($page === 'product-form'): $edit = product_by_id($data, (int)($_GET['id'] ?? 0));
                    if ($edit && !$isAdmin && (int)$edit['shop_id'] !== (int)user()['shop_id']) {
                        http_response_code(403);
                        exit('Tidak diizinkan.');
                    } ?><section class="section-wrap page-content"><a class="text-link" href="?page=dashboard">← Dashboard</a>
                    <div class="page-title"><span class="eyebrow">KATALOG TOKO</span>
                        <h1><?= $edit ? 'Edit' : 'Tambah' ?> <em>produk.</em></h1>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="form-card product-edit-form"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="save_product"><input type="hidden" name="id" value="<?= $edit['id'] ?? 0 ?>"><label>Nama produk<input name="name" required minlength="3" value="<?= e($edit['name'] ?? '') ?>"></label>
                        <div class="field-row"><label>Kategori<input list="category-list" name="category" required value="<?= e($edit['category'] ?? '') ?>"><datalist id="category-list"><?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></label><label>Harga (rupiah)<input type="number" min="1" name="price" required value="<?= e($edit['price'] ?? '') ?>"></label><label>Stok<input type="number" min="0" name="stock" required value="<?= e($edit['stock'] ?? 0) ?>"></label></div><label>URL foto (opsional)<input type="url" name="image" value="<?= e($edit['image'] ?? '') ?>" placeholder="https://"></label><label>Unggah foto JPG, PNG, WebP · maks. 4 MB<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><label>Deskripsi<textarea name="description" required minlength="10" rows="4"><?= e($edit['description'] ?? '') ?></textarea></label><?php if ($isAdmin): ?><label>ID toko<input type="number" name="shop_id" min="1" value="<?= e($edit['shop_id'] ?? 1) ?>"></label><?php endif; ?><button class="button">Simpan produk</button>
                    </form>
                </section><?php else: ?><section class="section-wrap page-content">
                    <div class="dashboard-heading">
                        <div><span class="eyebrow"><?= $isAdmin ? 'ADMINISTRASI PLATFORM' : 'RUANG USAHA LOKAL' ?></span>
                            <h1><?= $isAdmin ? 'Dashboard PasarLokal' : 'Halo, ' . e($shop['name'] ?? 'Penjual') ?>.</h1>
                            <p><?= $isAdmin ? 'Ringkasan aktivitas platform.' : 'Kelola produk dan pesanan toko kamu.' ?></p>
                        </div>
                        <form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="logout"><button class="button outline">Keluar</button></form>
                    </div><?php if (!$isAdmin): ?><a class="text-link" href="?page=shop-profile">Kelola profil toko →</a><?php else: ?><a class="text-link" href="?page=admin-users">Kelola pengguna & toko →</a><?php endif; ?><div class="metric-grid">
                        <div class="metric-card"><span><?= $isAdmin ? 'Pengguna' : 'Produk aktif' ?></span><b><?= $isAdmin ? count($data['users']) : count($myProducts) ?></b><small>✳ Data terkini</small></div>
                        <div class="metric-card"><span><?= $isAdmin ? 'Toko' : 'Pesanan masuk' ?></span><b><?= $isAdmin ? count($data['shops']) : count($myOrders) ?></b><small>↗ Di platform</small></div>
                        <div class="metric-card"><span><?= $isAdmin ? 'Pesanan' : 'Stok menipis' ?></span><b><?= $isAdmin ? count($data['orders']) : count(array_filter($myProducts, fn($p) => $p['stock'] < 6)) ?></b><small>Perlu diperhatikan</small></div>
                    </div><?php if ($isAdmin): ?><div class="dashboard-tabs"><a href="#products">Produk</a><a href="#orders">Pesanan</a><a href="?page=admin-users">Pengguna & penjual</a><a href="?page=admin-shops">Toko</a><a href="#categories">Kategori</a></div>
                        <div id="users" class="form-card">
                            <h2>Pengguna terdaftar</h2>
                            <div class="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Nama</th>
                                            <th>Email</th>
                                            <th>Peran</th>
                                        </tr>
                                    </thead>
                                    <tbody><?php foreach ($data['users'] as $u): ?><tr>
                                                <td><?= e($u['name']) ?></td>
                                                <td><?= e($u['email']) ?></td>
                                                <td><span class="status-pill"><?= e($u['role']) ?></span></td>
                                            </tr><?php endforeach; ?></tbody>
                                </table>
                            </div>
                        </div>
                        <div id="categories" class="form-card category-admin">
                            <h2>Kategori produk</h2>
                            <div class="category-chips"><?php foreach ($categories as $c): ?><span><?= e($c) ?><?php if (!in_array($c, array_column($data['products'], 'category'), true)): ?><form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="delete_category"><input type="hidden" name="category" value="<?= e($c) ?>"><button aria-label="Hapus kategori <?= e($c) ?>">×</button></form><?php endif; ?></span><?php endforeach; ?></div>
                            <form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="save_category"><label>Kategori baru<input name="category" required placeholder="Contoh: Pakaian"></label><button class="button small">Tambah</button></form>
                        </div><?php endif; ?><div class="dashboard-section" id="products">
                        <div class="section-heading">
                            <div><span class="eyebrow">ETALASE</span>
                                <h2><?= $isAdmin ? 'Semua produk' : 'Produk toko' ?></h2>
                            </div><a class="button small" href="?page=product-form">＋ Tambah produk</a>
                        </div>
                        <div class="table-wrap form-card">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Harga</th>
                                        <th>Stok</th>
                                        <th>Kategori</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody><?php foreach ($myProducts as $p): ?><tr>
                                            <td>
                                                <div class="table-product"><img src="<?= e(product_image_url($p['name'], $p['image'])) ?>" alt="Foto <?= e($p['name']) ?>"><b><?= e($p['name']) ?></b></div>
                                            </td>
                                            <td><?= rupiah($p['price']) ?></td>
                                            <td><span class="<?= $p['stock'] < 6 ? 'low-text' : '' ?>"><?= $p['stock'] ?></span></td>
                                            <td><?= e($p['category']) ?></td>
                                            <td class="table-actions"><a href="?page=product-form&id=<?= $p['id'] ?>">Edit</a>
                                                <form method="post" onsubmit="return confirm('Hapus produk ini?')"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button>Hapus</button></form>
                                            </td>
                                        </tr><?php endforeach; ?></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dashboard-section" id="orders">
                        <div class="section-heading">
                            <div><span class="eyebrow">TRANSAKSI</span>
                                <h2>Pesanan masuk</h2>
                            </div>
                        </div><?php if (!$myOrders): ?><div class="form-card empty-inline">Belum ada pesanan yang masuk.</div><?php else: foreach (array_reverse($myOrders) as $o): ?><article class="seller-order form-card">
                                    <div><b>#PL-<?= str_pad((string)$o['id'], 5, '0', STR_PAD_LEFT) ?></b><small><?= e($o['created_at']) ?> · <?= count($o['items']) ?> item · <?= rupiah($o['total']) ?></small><span class="status-pill"><?= e($o['status']) ?></span></div>
                                    <form method="post"><input type="hidden" name="_token" value="<?= csrf() ?>"><input type="hidden" name="action" value="order_status"><input type="hidden" name="id" value="<?= $o['id'] ?>"><label class="sr-only">Status<select name="status"><?php foreach (['Menunggu Konfirmasi', 'Diproses', 'Dikirim / Siap Diambil', 'Selesai', 'Dibatalkan'] as $st): ?><option <?= $o['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?></select></label><button class="button small">Perbarui status</button></form>
                                </article><?php endforeach;
                                                                                                                            endif; ?>
                    </div>
                </section><?php endif; ?>
        <?php else: ?><div class="empty-state section-wrap">
                <h2>Halaman tidak ditemukan</h2><a class="button" href="?page=home">Kembali ke beranda</a>
            </div><?php endif; ?>
    </main>
    <footer class="site-footer">
        <div class="footer-main">
            <div class="footer-brand"><a class="brand" href="?page=home"><span class="brand-mark" aria-hidden="true">p</span><span>pasar<span>lokal</span></span></a>
                <p>Temukan Produk Lokal,<br>Dukung Usaha Sekitar.</p>
                <div class="social-links"><a href="#" aria-label="Instagram">ig</a><a href="#" aria-label="TikTok">tk</a><a href="#" aria-label="Facebook">fb</a></div>
            </div>
            <div><b>Jelajahi</b><a href="?page=catalog">Semua produk</a><a href="?page=catalog&category=Makanan">Makanan & minuman</a><a href="?page=catalog&category=Kerajinan">Kerajinan</a></div>
            <div><b>PasarLokal</b><a href="?page=catalog">Tentang kami</a><a href="?page=register">Jadi penjual</a><a href="?page=login">Bantuan</a></div>
            <div class="footer-note"><span>✳</span>
                <p>Belanja lebih dekat,<br>berdampak lebih besar.</p><small>Dibuat untuk usaha lokal Indonesia.</small>
            </div>
        </div>
        <div class="footer-bottom"><span>© 2026 PasarLokal. Tumbuh bersama usaha lokal.</span><span>Dengan hati, dari Indonesia <b>♥</b></span></div>
    </footer>
    <script src="assets/app.js?v=<?= substr(hash_file('sha256', __DIR__ . '/assets/app.js'), 0, 12) ?>" defer></script>
</body>

</html>
