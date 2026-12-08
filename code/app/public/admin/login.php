<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

use Banner\Admin;
use Banner\App;
use function Banner\h;

App::startSession();
App::securityHeaders();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!App::checkCsrf()) {
        $error = 'The form expired. Please try again.';
    } else {
        $error = Admin::attemptLogin(App::store(), Admin::text($_POST['username'] ?? '', 60), (string) ($_POST['password'] ?? ''));
        if ($error === null) {
            header('Location: materials.php', true, 303);
            exit;
        }
    }
}
$base = App::baseUrl();
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in · Banner admin</title><link rel="stylesheet" href="<?= h($base) ?>assets/admin.css"></head>
<body class="ad-login">
<form method="post" class="ad-card ad-card--login">
  <h1>Banner admin</h1>
  <?php if (!empty(App::config()['demo_note'])): ?><p class="ad-flash ad-flash--ok"><?= h((string) App::config()['demo_note']) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="ad-flash ad-flash--bad" role="alert"><?= h($error) ?></p><?php endif; ?>
  <?= App::csrfField() ?>
  <label>Username<input name="username" autocomplete="username" required autofocus></label>
  <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
  <button type="submit" class="ad-btn">Log in</button>
</form>
</body></html>
