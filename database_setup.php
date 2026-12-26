<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found');
}
require_once __DIR__ . '/database.php';
try {
    db_migrate();
    $pdo = db();
    $count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $seedDemo = in_array('--seed-demo', $argv ?? [], true) || getenv('SEED_DEMO') === '1';
    if ($count === 0 && $seedDemo) {
        $source = is_file(__DIR__ . '/storage/data.json') ? __DIR__ . '/storage/data.json' : __DIR__ . '/storage/seed.json';
        $data = json_decode((string)file_get_contents($source), true);
        if (!is_array($data)) throw new RuntimeException('Berkas seed tidak valid.');
        $data['categories'] = $data['categories'] ?? ['Makanan', 'Minuman', 'Kerajinan', 'Perawatan'];
        foreach ($data['users'] as &$u) {
            $u['active'] = $u['active'] ?? true;
            $u['phone'] = $u['phone'] ?? '';
            $u['address'] = $u['address'] ?? '';
        }
        unset($u);
        foreach ($data['shops'] as &$s) $s['active'] = $s['active'] ?? true;
        unset($s);
        foreach ($data['products'] as &$p) $p['active'] = $p['active'] ?? true;
        unset($p);
        $pdo->beginTransaction();
        try {
            db_write_data($pdo, $data);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        echo 'Skema MySQL siap dan data seed development berhasil diimpor dari ' . basename($source) . PHP_EOL;
    } elseif ($count === 0) echo 'Skema MySQL siap, tanpa akun demo. Buat admin awal secara aman sebelum membuka situs.' . PHP_EOL;
    else echo 'Skema MySQL siap. Database berisi ' . $count . ' akun; data yang ada tidak diubah.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Setup MySQL gagal: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
