<?php
// Settings for the in-browser demo: PHP 8.4 compiled to WebAssembly, SQLite kept in this browser's storage.
// A real install uses config.sample.php with MySQL.
$dataDir = '/persist/banner';
$db = $dataDir . '/demo.sqlite';
if (!is_dir('/persist/sessions')) {
    mkdir('/persist/sessions', 0700, true);
}
if (!is_file($db)) {
    require '/demo/init.php';
    banner_demo_init($db, $dataDir . '/uploads');
}
preg_match('#^(.*?/run/)#', (string) ($_SERVER['REQUEST_URI'] ?? '/run/'), $m);
return [
    'db' => ['dsn' => 'sqlite:' . $db, 'user' => null, 'pass' => null],
    'table_prefix' => 'banner_',
    'storage_dir' => $dataDir . '/uploads',
    'base_url' => $m[1] ?? '/run/',
    'theme_header' => null,
    'theme_footer' => null,
    'session_name' => '',
    'demo_note' => 'Live demo: the real PHP code runs inside your browser (PHP 8.4 as WebAssembly, SQLite). Admin login: owner / demo-banner-2026. Your changes stay in this browser only.',
    'setup_key' => bin2hex(random_bytes(16)),
];
