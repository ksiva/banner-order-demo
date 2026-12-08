<?php
// First visit in this browser: create the tables, load the starting data, the admin login and three sample orders.
function banner_demo_init(string $db, string $uploads): void
{
    @mkdir(dirname($db), 0777, true);
    @mkdir($uploads, 0777, true);
    $pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $run = static function (string $sql, string $sep) use ($pdo): void {
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode($sep, $sql))) as $s) {
            $pdo->exec($s);
        }
    };
    $run(file_get_contents('/app/sql/schema.sqlite.sql'), ';');
    $run(file_get_contents('/app/sql/seed.sql'), ";\n");
    $run(file_get_contents('/demo/orders.sql'), ";\n");
    $pdo->prepare('INSERT INTO banner_admins (username, password_hash) VALUES (?, ?)')->execute(['owner', password_hash('demo-banner-2026', PASSWORD_DEFAULT)]);
    $pdo->prepare('INSERT OR REPLACE INTO banner_settings (k, v) VALUES (?, ?)')->execute(['upload_max_mb', '5']);
    copy('/demo/sample-artwork.png', $uploads . '/dae0a5744b1a1c5e8b29c224126e6066.png');
}
