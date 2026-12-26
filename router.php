<?php

declare(strict_types=1);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$blocked = ['/.env', '/database_setup.php', '/schema.sql'];
if (in_array($path, $blocked, true)) {
    http_response_code(404);
    exit('Not found');
}
$file = realpath(__DIR__ . $path);
$storage = realpath(__DIR__ . '/storage');
if ($storage && $file && ($file === $storage || str_starts_with($file, $storage . DIRECTORY_SEPARATOR))) {
    http_response_code(404);
    exit('Not found');
}
if ($path !== '/' && $file && is_file($file)) return false;
require __DIR__ . '/index.php';
