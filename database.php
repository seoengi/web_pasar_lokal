<?php

declare(strict_types=1);

function db_config(): array
{
    static $config;
    if ($config !== null) return $config;
    $path = __DIR__ . '/.env';
    $env = is_file($path) ? parse_ini_file($path, false, INI_SCANNER_RAW) : [];
    if (!is_array($env)) $env = [];
    $value = static function (string $key, string $default) use ($env): string {
        $v = $env[$key] ?? getenv($key);
        return $v === false || $v === null ? $default : (string)$v;
    };
    $config = ['host' => $value('DB_HOST', '127.0.0.1'), 'port' => $value('DB_PORT', '3306'), 'name' => $value('DB_DATABASE', 'pasarlokal'), 'user' => $value('DB_USERNAME', 'root'), 'password' => $value('DB_PASSWORD', '')];
    return $config;
}

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    if (!in_array('mysql', PDO::getAvailableDrivers(), true)) throw new RuntimeException('Driver PDO MySQL tidak aktif. Jalankan aplikasi dengan PHP XAMPP atau aktifkan pdo_mysql.');
    $c = db_config();
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . $c['port'] . ';dbname=' . $c['name'] . ';charset=utf8mb4';
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5];
    if (getenv('VERCEL') && defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
        $caPaths = [getenv('DB_SSL_CA') ?: '', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/pki/tls/cert.pem'];
        foreach ($caPaths as $caPath) if ($caPath && is_file($caPath)) {
            if (defined('PDO::MYSQL_ATTR_SSL_CA')) $options[constant('PDO::MYSQL_ATTR_SSL_CA')] = $caPath;
            break;
        }
        $options[constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')] = true;
    }
    $pdo = new PDO($dsn, $c['user'], $c['password'], $options);
    return $pdo;
}

function db_migrate(): void
{
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    if ($sql === false) throw new RuntimeException('schema.sql tidak ditemukan.');
    $c = db_config();
    if (!preg_match('/^[A-Za-z0-9_]+$/', $c['name'])) throw new RuntimeException('Nama database hanya boleh berisi huruf, angka, dan underscore.');
    $server = new PDO('mysql:host=' . $c['host'] . ';port=' . $c['port'] . ';charset=utf8mb4', $c['user'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . $c['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $server->exec('USE `' . $c['name'] . '`');
    $sql = preg_replace('/^\s*(CREATE DATABASE[^;]+;|USE [^;]+;)/mi', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', (string)$sql))) as $statement) $server->exec($statement);
}

function db_read_data(): array
{
    $pdo = db();
    $users = [];
    foreach ($pdo->query('SELECT id,name,email,password_hash,role,shop_id,active,phone,address FROM users ORDER BY id') as $u) $users[] = ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'password' => $u['password_hash'], 'role' => $u['role'], 'shop_id' => $u['shop_id'] === null ? null : (int)$u['shop_id'], 'active' => (bool)$u['active'], 'phone' => $u['phone'], 'address' => $u['address']];
    $shops = [];
    foreach ($pdo->query('SELECT id,name,city,description,active FROM shops ORDER BY id') as $s) $shops[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'city' => $s['city'], 'description' => $s['description'], 'active' => (bool)$s['active']];
    $categories = $pdo->query('SELECT name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $products = [];
    foreach ($pdo->query('SELECT id,name,category,price,stock,shop_id,description,image,featured,active FROM products ORDER BY id') as $p) $products[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'category' => $p['category'], 'price' => (int)$p['price'], 'stock' => (int)$p['stock'], 'shop_id' => (int)$p['shop_id'], 'description' => $p['description'], 'image' => $p['image'], 'featured' => (bool)$p['featured'], 'active' => (bool)$p['active']];
    $orders = [];
    $orderIndex = [];
    foreach ($pdo->query('SELECT id,user_id,total,address,phone,note,payment,status,created_at FROM orders ORDER BY id') as $o) {
        $id = (int)$o['id'];
        $orderIndex[$id] = count($orders);
        $orders[] = ['id' => $id, 'user_id' => (int)$o['user_id'], 'items' => [], 'total' => (int)$o['total'], 'address' => $o['address'], 'phone' => $o['phone'], 'note' => $o['note'], 'payment' => $o['payment'], 'status' => $o['status'], 'created_at' => $o['created_at']];
    }
    foreach ($pdo->query('SELECT order_id,product_id,product_name,image,shop_id,shop_name,qty,unit_price FROM order_items ORDER BY id') as $it) {
        $oid = (int)$it['order_id'];
        if (!isset($orderIndex[$oid])) continue;
        $orders[$orderIndex[$oid]]['items'][] = ['product_id' => (int)$it['product_id'], 'name' => $it['product_name'], 'image' => $it['image'], 'shop_id' => (int)$it['shop_id'], 'shop_name' => $it['shop_name'], 'qty' => (int)$it['qty'], 'price' => (int)$it['unit_price']];
    }
    $next = [];
    foreach (['users' => 'user', 'shops' => 'shop', 'products' => 'product', 'orders' => 'order'] as $table => $key) $next[$key] = (int)$pdo->query('SELECT COALESCE(MAX(id),0)+1 FROM ' . $table)->fetchColumn();
    return ['users' => $users, 'shops' => $shops, 'categories' => $categories, 'products' => $products, 'orders' => $orders, 'next' => $next];
}

function db_upsert(PDO $pdo, string $table, array $columns, array $rows, array $updates): void
{
    if (!$rows) return;
    $names = implode(',', array_map(fn($c) => '`' . $c . '`', $columns));
    $marks = implode(',', array_fill(0, count($columns), '?'));
    $sets = implode(',', array_map(fn($c) => '`' . $c . '`=VALUES(`' . $c . '`)', $updates));
    $stmt = $pdo->prepare('INSERT INTO `' . $table . '` (' . $names . ') VALUES (' . $marks . ') ON DUPLICATE KEY UPDATE ' . $sets);
    foreach ($rows as $row) $stmt->execute(array_map(fn($c) => $row[$c] ?? null, $columns));
}

function db_write_data(PDO $pdo, array $d): void
{
    db_upsert($pdo, 'shops', ['id', 'name', 'city', 'description', 'active'], $d['shops'], ['name', 'city', 'description', 'active']);
    db_upsert($pdo, 'users', ['id', 'name', 'email', 'password_hash', 'role', 'shop_id', 'active', 'phone', 'address'], array_map(fn($u) => ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'password_hash' => $u['password'], 'role' => $u['role'], 'shop_id' => $u['shop_id'] ?? null, 'active' => $u['active'] ?? true, 'phone' => $u['phone'] ?? '', 'address' => $u['address'] ?? ''], $d['users']), ['name', 'email', 'password_hash', 'role', 'shop_id', 'active', 'phone', 'address']);
    $categoryInsert = $pdo->prepare('INSERT IGNORE INTO categories (name) VALUES (?)');
    foreach ($d['categories'] as $name) $categoryInsert->execute([$name]);
    $stmt = $pdo->prepare('DELETE FROM categories WHERE name=?');
    foreach ($pdo->query('SELECT name FROM categories')->fetchAll(PDO::FETCH_COLUMN) as $existing) if (!in_array($existing, $d['categories'], true)) $stmt->execute([$existing]);
    db_upsert($pdo, 'products', ['id', 'name', 'category', 'price', 'stock', 'shop_id', 'description', 'image', 'featured', 'active'], array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'category' => $p['category'], 'price' => $p['price'], 'stock' => $p['stock'], 'shop_id' => $p['shop_id'], 'description' => $p['description'], 'image' => $p['image'], 'featured' => $p['featured'] ?? false, 'active' => $p['active'] ?? true], $d['products']), ['name', 'category', 'price', 'stock', 'shop_id', 'description', 'image', 'featured', 'active']);
    $productIds = array_map(fn($p) => (int)$p['id'], $d['products']);
    if ($productIds) {
        $marks = implode(',', array_fill(0, count($productIds), '?'));
        $del = $pdo->prepare('DELETE FROM products WHERE id NOT IN (' . $marks . ')');
        $del->execute($productIds);
    } else $pdo->exec('DELETE FROM products');
    db_upsert($pdo, 'orders', ['id', 'user_id', 'total', 'address', 'phone', 'note', 'payment', 'status', 'created_at'], array_map(fn($o) => ['id' => $o['id'], 'user_id' => $o['user_id'], 'total' => $o['total'], 'address' => $o['address'], 'phone' => $o['phone'], 'note' => $o['note'], 'payment' => $o['payment'], 'status' => $o['status'], 'created_at' => $o['created_at']], $d['orders']), ['user_id', 'total', 'address', 'phone', 'note', 'payment', 'status', 'created_at']);
    $item = $pdo->prepare('INSERT IGNORE INTO order_items (order_id,product_id,product_name,image,shop_id,shop_name,qty,unit_price) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($d['orders'] as $o) foreach ($o['items'] as $it) $item->execute([$o['id'], $it['product_id'], $it['name'], $it['image'], $it['shop_id'], $it['shop_name'], $it['qty'], $it['price']]);
}

function db_mutate(callable $callback): mixed
{
    $pdo = db();
    $lock = $pdo->query("SELECT GET_LOCK('pasarlokal_state_write',10)")->fetchColumn();
    if ((int)$lock !== 1) throw new RuntimeException('Database sedang sibuk. Coba lagi.');
    try {
        $pdo->beginTransaction();
        $state = db_read_data();
        $result = $callback($state);
        db_write_data($pdo, $state);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('pasarlokal_state_write')");
    }
}

final class MySqlSessionHandler implements SessionHandlerInterface
{
    public function __construct(private PDO $pdo) {}
    public function open(string $path, string $name): bool
    {
        return true;
    }
    public function close(): bool
    {
        return true;
    }
    public function read(string $id): string|false
    {
        $q = $this->pdo->prepare('SELECT payload FROM app_sessions WHERE id=? AND expires_at>?');
        $q->execute([$id, time()]);
        $payload = $q->fetchColumn();
        return $payload === false ? '' : (string)$payload;
    }
    public function write(string $id, string $data): bool
    {
        $expires = time() + max(1, (int)ini_get('session.gc_maxlifetime'));
        $q = $this->pdo->prepare('INSERT INTO app_sessions (id,payload,expires_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)');
        return $q->execute([$id, $data, $expires]);
    }
    public function destroy(string $id): bool
    {
        $q = $this->pdo->prepare('DELETE FROM app_sessions WHERE id=?');
        return $q->execute([$id]);
    }
    public function gc(int $max_lifetime): int|false
    {
        $q = $this->pdo->prepare('DELETE FROM app_sessions WHERE expires_at<?');
        $q->execute([time()]);
        return $q->rowCount();
    }
}

function db_store_uploaded_image(string $mime, string $bytes): string
{
    $id = bin2hex(random_bytes(16));
    $q = db()->prepare('INSERT INTO uploaded_images (id,mime_type,image_data) VALUES (?,?,?)');
    $q->bindValue(1, $id);
    $q->bindValue(2, $mime);
    $q->bindValue(3, $bytes, PDO::PARAM_LOB);
    $q->execute();
    return 'db-image:' . $id;
}

function db_get_uploaded_image(string $id): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $id)) return null;
    $q = db()->prepare('SELECT mime_type,image_data FROM uploaded_images WHERE id=?');
    $q->execute([$id]);
    $image = $q->fetch();
    if (!$image) return null;
    $bytes = $image['image_data'];
    if (is_resource($bytes)) $bytes = stream_get_contents($bytes);
    return ['mime' => $image['mime_type'], 'data' => (string)$bytes];
}
