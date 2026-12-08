<?php
declare(strict_types=1);
require __DIR__ . '/boot.php';

use Banner\App;
use Banner\Page;

App::startSession();
$cfg = App::store()->config();
Page::render('order-page', ['cfg' => $cfg, 'values' => [], 'errors' => []], $cfg['product_title']);
