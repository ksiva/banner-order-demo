<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

// Artwork files live outside the web root; only a logged-in admin gets them, always as a download.

use Banner\Admin;
use Banner\App;

Admin::requireLogin();
$order = App::store()->order((int) ($_GET['id'] ?? 0));
$file = $order['artwork_file'] ?? '';
if (!preg_match('/^[a-f0-9]{32}\.[a-z0-9]{2,4}$/', $file) || !is_file($path = App::storageDir() . '/' . $file)) {
    http_response_code(404);
    exit('File not found.');
}
$name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $order['artwork_name']) ?: $file;
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
readfile($path);
