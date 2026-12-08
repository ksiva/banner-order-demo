<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

// First admin login, for hosts without a command line. Works only while no admin exists,
// and only with the setup_key from config.php.

use Banner\App;
use function Banner\h;

App::startSession();
App::securityHeaders();
$store = App::store();
$count = (int) $store->pdo()->query('SELECT COUNT(*) FROM ' . (App::config()['table_prefix'] ?? 'banner_') . 'admins')->fetchColumn();
if ($count > 0) {
    http_response_code(404);
    exit('Setup is closed: an admin already exists. Log in at login.php.');
}
$msg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key = (string) ($_POST['setup_key'] ?? '');
    $user = trim((string) ($_POST['username'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');
    $cfgKey = (string) (App::config()['setup_key'] ?? '');
    if (!App::checkCsrf()) {
        $msg = 'The form expired. Please try again.';
    } elseif ($cfgKey === '' || str_starts_with($cfgKey, 'CHANGE-ME') || !hash_equals($cfgKey, $key)) {
        $msg = 'Wrong setup key. Set setup_key in config.php first.';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $user) || strlen($pass) < 10) {
        $msg = 'Username: 3-60 letters or digits. Password: at least 10 characters.';
    } else {
        $store->setAdmin($user, $pass);
        header('Location: login.php', true, 303);
        exit;
    }
}
$base = App::baseUrl();
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><link rel="icon" href="data:,"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Set up · Banner admin</title><link rel="stylesheet" href="<?= h($base) ?>assets/admin.css"></head>
<body class="ad-login">
<form method="post" class="ad-card ad-card--login">
  <h1>Create the admin login</h1>
  <?php if ($msg): ?><p class="ad-flash ad-flash--bad"><?= h($msg) ?></p><?php endif; ?>
  <?= App::csrfField() ?>
  <label>Setup key (from config.php)<input name="setup_key" type="password" required></label>
  <label>Username<input name="username" required></label>
  <label>Password (10+ characters)<input name="password" type="password" minlength="10" required></label>
  <button type="submit" class="ad-btn">Create login</button>
</form>
</body></html>
