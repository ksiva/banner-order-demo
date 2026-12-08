<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

// Live price from the server: same engine the order uses. The page calls this after the
// instant in-browser price, so the shopper sees the server agrees before adding to cart.

use Banner\App;
use Banner\OrderInput;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    App::json(['ok' => false, 'error' => 'POST only'], 405);
}
$cfg = App::store()->config();
$q = OrderInput::quote($_POST, $cfg);
App::json([
    'ok' => $q['ok'],
    'errors' => $q['errors'],
    'lines' => $q['lines'],
    'unit_cents' => $q['unit_cents'],
    'total_cents' => $q['total_cents'],
]);
