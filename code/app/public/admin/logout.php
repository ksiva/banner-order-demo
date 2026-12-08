<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

use Banner\App;

App::startSession();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && App::checkCsrf()) {
    // Only our own keys: the session may be your shop's, so the shopper's cart and login stay.
    unset($_SESSION['banner_admin'], $_SESSION['banner_admin_seen'], $_SESSION['banner_csrf'], $_SESSION['banner_flash']);
    session_regenerate_id(true);
}
header('Location: login.php', true, 303);
