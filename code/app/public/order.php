<?php
declare(strict_types=1);
require __DIR__ . '/boot.php';

// Receives the order form. The price is worked out again here from the posted choices:
// a price sent by the browser is never used.

use Banner\App;
use Banner\Format;
use Banner\OrderInput;
use Banner\Page;
use Banner\Upload;

App::startSession();
$store = App::store();
$cfg = $store->config();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $id = (int) ($_GET['done'] ?? 0);
    $order = in_array($id, $_SESSION['banner_my_orders'] ?? [], true) ? $store->order($id) : null;
    if ($order === null) {
        header('Location: ' . App::baseUrl() . 'banner.php');
        exit;
    }
    Page::render('thanks', ['order' => $order, 'cfg' => $cfg], 'Order received');
    exit;
}

$errors = [];
if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // PHP drops the whole form when the request is too big: show only this message, not a page of false errors.
    http_response_code(413);
    $msg = 'The file is larger than this server accepts (' . ini_get('post_max_size') . '). Please choose a smaller file, or send guidelines instead.';
    Page::render('order-page', ['cfg' => $cfg, 'values' => [], 'errors' => ['artwork' => $msg]], $cfg['product_title']);
    exit;
} elseif (!App::checkCsrf()) {
    $errors['form'] = 'Your session expired. Please check the details and press Add to Cart again.';
}

$q = OrderInput::quote($_POST, $cfg);
$errors += $q['errors'];

$job = trim((string) ($_POST['job_name'] ?? ''));
if ($job === '' || mb_strlen($job) > 120) {
    $errors['job_name'] = 'Please give the job a name or PO number.';
}
$email = trim((string) ($_POST['email'] ?? ''));
if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    $errors['email'] = 'That email address does not look right.';
}
$notes = trim((string) ($_POST['artwork_notes'] ?? ''));
if (mb_strlen($notes) > 2000) {
    $errors['artwork'] = 'Please keep the guidelines under 2000 characters.';
}

$stored = $original = '';
if (!isset($errors['artwork'])) {
    [$stored, $original, $upErr] = Upload::store('artwork', $cfg['upload'], App::storageDir());
    if ($upErr !== null) {
        $errors['artwork'] = $upErr;
    } elseif ($stored === '' && $notes === '') {
        $errors['artwork'] = 'Please upload your artwork, or write guidelines for it.';
    }
}

if ($errors !== []) {
    if ($stored !== '') {
        @unlink(App::storageDir() . '/' . $stored); // keep no files from orders that were not placed
    }
    http_response_code(422);
    Page::render('order-page', ['cfg' => $cfg, 'values' => $_POST, 'errors' => $errors], $cfg['product_title']);
    exit;
}

$in = $q['input'];
$materialName = '';
foreach ($cfg['materials'] as $m) {
    if ($m['id'] === $in['material']) {
        $materialName = $m['name'];
    }
}
$order = [
    'created_at' => gmdate('Y-m-d H:i:s'),
    'job_name' => $job,
    'email' => $email,
    'qty' => $in['qty'],
    'width' => $in['width'],
    'height' => $in['height'],
    'units' => $cfg['units'],
    'material_name' => $materialName,
    'options_json' => json_encode(['lines' => $q['lines']], JSON_UNESCAPED_UNICODE),
    'artwork_file' => $stored,
    'artwork_name' => $original,
    'artwork_notes' => $notes,
    'unit_cents' => $q['unit_cents'],
    'total_cents' => $q['total_cents'],
    'status' => 'new',
];
$order['id'] = $store->saveOrder($order);
$order['size_label'] = Format::size($in['width'], $cfg['units']) . ' x ' . Format::size($in['height'], $cfg['units']);
$_SESSION['banner_my_orders'][] = $order['id'];
unset($_SESSION['banner_csrf']); // one order per form load

$next = function_exists('banner_after_order') ? banner_after_order($order) : null;
header('Location: ' . ($next ?? App::baseUrl() . 'order.php?done=' . $order['id']), true, 303);
