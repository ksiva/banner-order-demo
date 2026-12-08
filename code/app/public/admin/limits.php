<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

use Banner\Admin;
use Banner\App;
use Banner\Format;
use Banner\OrderInput;
use Banner\Pricing;
use Banner\Upload;
use function Banner\h;

$user = Admin::requireLogin();
$store = App::store();
$s = $store->settings();
$units = $s['units'] === 'metric' ? 'metric' : 'imperial';

/** Size field value in base units from ft+in or cm inputs; null if invalid. */
function read_size(array $p, string $key, string $units): ?int
{
    if ($units === 'metric') {
        $v = OrderInput::int((string) ($p[$key . '_cm'] ?? ''));
        return ($v === null || $v < 1) ? null : $v;
    }
    $f = OrderInput::int((string) ($p[$key . '_ft'] ?? ''));
    $i = OrderInput::int((string) ($p[$key . '_in'] ?? ''));
    if ($f === null || $i === null || $i > 11 || $f * 12 + $i < 1) {
        return null;
    }
    return $f * 12 + $i;
}

/** Switch every stored size and rate between ft/in and m/cm. Integer maths, rounded to the cent. */
function convert_units(Banner\Store $store, string $to): void
{
    $toMetric = $to === 'metric';
    $area = static fn (int $c): int => $toMetric ? Pricing::divRound($c * 107639104, 10000000) : Pricing::divRound($c * 10000000, 107639104);
    $len = static fn (int $c): int => $toMetric ? Pricing::divRound($c * 32808399, 10000000) : Pricing::divRound($c * 10000000, 32808399);
    $size = static fn (int $v): int => $toMetric ? Pricing::divRound($v * 254, 100) : Pricing::divRound($v * 100, 254);
    $set = $store->settings();
    foreach (['min_w', 'max_w', 'min_h', 'max_h'] as $k) {
        $store->setSetting($k, (string) $size((int) $set[$k]));
    }
    $presets = [];
    foreach (explode(',', (string) $set['size_presets']) as $item) {
        if (preg_match('/^(\d+)x(\d+)$/', trim($item), $m) === 1) {
            $presets[] = $size((int) $m[1]) . 'x' . $size((int) $m[2]);
        }
    }
    $store->setSetting('size_presets', implode(',', $presets));
    foreach ($store->materials() as $m) {
        $store->saveMaterial((int) $m['id'], $m['name'], $m['description'], $area((int) $m['rate_cents']), (int) $m['sort'], (bool) $m['active']);
    }
    // "Recommend over" is an area threshold (ft² or m²), so it converts the other way round from a rate.
    $advise = static fn (int $v): int => $v <= 0 ? 0 : max(1, $toMetric ? Pricing::divRound($v * 9290304, 100000000) : Pricing::divRound($v * 107639104, 10000000));
    foreach ($store->groups() as $g) {
        $store->saveGroup((int) $g['id'], $g['name'], $g['help'], (int) $g['sort'], (bool) $g['active'], $advise((int) $g['advise_area']));
        foreach ($store->options((int) $g['id']) as $o) {
            $amt = (int) $o['amount_cents'];
            $amt = match ($o['charge_type']) { 'per_length' => $len($amt), 'per_area' => $area($amt), default => $amt };
            $store->saveOption((int) $o['id'], (int) $g['id'], ['label' => $o['label'], 'charge_type' => $o['charge_type'], 'amount_cents' => $amt,
                'edges' => $o['edges'], 'spacing' => $size((int) $o['spacing']), 'is_default' => (bool) $o['is_default'], 'sort' => (int) $o['sort'], 'active' => (bool) $o['active'],
                'only_materials' => Banner\Store::idList((string) ($o['only_materials'] ?? ''))]);
        }
    }
    $store->setSetting('units', $to);
}

if (Admin::guardPost()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'password') {
        $row = $store->admin($user);
        $new = (string) ($_POST['new_password'] ?? '');
        if ($row === null || !password_verify((string) ($_POST['current_password'] ?? ''), $row['password_hash'])) {
            Admin::flash('The current password is wrong.', 'bad');
        } elseif (strlen($new) < 10 || $new !== (string) ($_POST['repeat_password'] ?? '')) {
            Admin::flash('The new password must be 10+ characters and typed the same twice.', 'bad');
        } else {
            $store->setAdmin($user, $new);
            Admin::flash('Password changed.');
        }
    } elseif ($action === 'units') {
        $to = ($_POST['units'] ?? '') === 'metric' ? 'metric' : 'imperial';
        if ($to !== $units) {
            $pdo = $store->pdo();
            $pdo->beginTransaction();
            convert_units($store, $to);
            $pdo->commit();
            Admin::flash('Switched to ' . ($to === 'metric' ? 'cm and m²' : 'feet/inches and ft²') . '. Sizes and rates were converted: please round the rates to your price list.');
        }
    } else {
        $p = $_POST;
        $vals = [];
        foreach (['min_w', 'max_w', 'min_h', 'max_h'] as $k) {
            $vals[$k] = read_size($p, $k, $units);
        }
        $minPrice = Admin::cents($p['min_price'] ?? '0');
        $maxMb = OrderInput::int((string) ($p['upload_max_mb'] ?? ''));
        $typesIn = array_values(array_intersect(array_keys(Upload::MIME), (array) ($p['types'] ?? [])));
        $presets = OrderInput::parsePresets((string) ($p['size_presets'] ?? ''), $units);
        $problems = [];
        if ($presets === null) {
            $problems[] = $units === 'metric' ? 'popular sizes must look like 300x100, 150x50 (up to 8)' : 'popular sizes must look like 6x3, 8x4 in feet (up to 8)';
        }
        if (in_array(null, $vals, true)) {
            $problems[] = 'every size needs a whole number (inches 0-11)';
        } elseif ($vals['min_w'] > $vals['max_w'] || $vals['min_h'] > $vals['max_h']) {
            $problems[] = 'a minimum is larger than its maximum';
        }
        if ($minPrice === null) {
            $problems[] = 'the minimum price must look like 25.00';
        }
        if ($maxMb === null || $maxMb < 1 || $maxMb > 500) {
            $problems[] = 'the upload limit must be 1 to 500 MB';
        }
        if ($typesIn === []) {
            $problems[] = 'tick at least one artwork file type';
        }
        $title = Admin::text($p['product_title'] ?? '', 120);
        $currency = Admin::text($p['currency'] ?? '', 4);
        if ($title === '' || $currency === '') {
            $problems[] = 'the page title and currency sign are needed';
        }
        if ($problems !== []) {
            Admin::flash('Nothing saved: ' . implode('; ', $problems) . '.', 'bad');
        } else {
            foreach ($vals as $k => $v) {
                $store->setSetting($k, (string) $v);
            }
            $store->setSetting('min_price_cents', (string) $minPrice);
            $store->setSetting('upload_max_mb', (string) $maxMb);
            $store->setSetting('upload_types', implode(',', $typesIn));
            $store->setSetting('product_title', $title);
            $store->setSetting('currency', $currency);
            $store->setSetting('size_presets', (string) $presets);
            Admin::flash('Saved. The order page checks sizes and files against these limits now.');
        }
    }
    header('Location: limits.php', true, 303);
    exit;
}

$toBytes = static function (string $v): int {
    $n = (int) $v;
    return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
};
$upMax = (string) ini_get('upload_max_filesize');
$postMax = (string) ini_get('post_max_size');
$serverMax = ($toBytes($postMax) > 0 && $toBytes($postMax) < $toBytes($upMax)) ? $postMax : $upMax;
$types = array_filter(array_map('trim', explode(',', $s['upload_types'])));
Admin::head('Size limits and artwork uploads', 'limits.php', $user);

$sizeInput = static function (string $key) use ($s, $units): string {
    $v = (int) $s[$key];
    if ($units === 'metric') {
        return '<span class="ad-unit"><input name="' . $key . '_cm" value="' . $v . '" inputmode="numeric" aria-label="' . $key . ' cm"><i>cm</i></span>';
    }
    return '<span class="ad-unit"><input name="' . $key . '_ft" value="' . intdiv($v, 12) . '" inputmode="numeric" aria-label="' . $key . ' feet"><i>ft</i></span>'
        . '<span class="ad-unit"><input name="' . $key . '_in" value="' . ($v % 12) . '" inputmode="numeric" aria-label="' . $key . ' inches"><i>in</i></span>';
};
?>
<form method="post" class="ad-card">
  <?= App::csrfField() ?><input type="hidden" name="action" value="limits">
  <h2>Banner sizes customers can order</h2>
  <table class="ad-sizes">
    <thead><tr><th></th><th>Minimum</th><th>Maximum</th></tr></thead>
    <tbody>
      <tr><th>Width</th><td><span class="ad-pair"><?= $sizeInput('min_w') ?></span></td><td><span class="ad-pair"><?= $sizeInput('max_w') ?></span></td></tr>
      <tr><th>Height</th><td><span class="ad-pair"><?= $sizeInput('min_h') ?></span></td><td><span class="ad-pair"><?= $sizeInput('max_h') ?></span></td></tr>
    </tbody>
  </table>
  <?php
  $presetText = implode(', ', array_map(
      static fn (array $p): string => str_replace([' cm', ' '], '', Format::preset($p[0], $p[1], $units)),
      Banner\Store::presets((string) $s['size_presets'], 1, PHP_INT_MAX, 1, PHP_INT_MAX)
  ));
  ?>
  <label class="ad-wide">Popular sizes: one-tap buttons on the order page (width x height in <?= $units === 'metric' ? 'cm' : 'feet' ?>; sizes outside the limits are not shown)
    <input name="size_presets" value="<?= h($presetText) ?>" placeholder="<?= $units === 'metric' ? '100x50, 200x100, 300x100' : '3x2, 6x3, 8x4, 20x10' ?>" maxlength="200"></label>
  <p class="ad-note">Now: <?= h(Format::size((int) $s['min_w'], $units)) ?> to <?= h(Format::size((int) $s['max_w'], $units)) ?> wide, <?= h(Format::size((int) $s['min_h'], $units)) ?> to <?= h(Format::size((int) $s['max_h'], $units)) ?> high. Sizes outside are stopped on the page and again on the server.</p>

  <h2>Artwork uploads</h2>
  <div class="ad-row2">
    <label>Largest file (MB)<input name="upload_max_mb" value="<?= (int) $s['upload_max_mb'] ?>" inputmode="numeric"></label>
    <div><b>File types accepted</b><div class="ad-checks">
      <?php foreach (array_keys(Upload::MIME) as $t): ?><label><input type="checkbox" name="types[]" value="<?= h($t) ?>" <?= in_array($t, $types, true) ? 'checked' : '' ?>> <?= h(strtoupper($t)) ?></label><?php endforeach; ?>
    </div></div>
  </div>
  <p class="ad-note">This server accepts uploads up to <?= h((string) $serverMax) ?> (the smaller of upload_max_filesize and post_max_size in php.ini).<?php if ((int) $s['upload_max_mb'] * 1048576 > $toBytes((string) $serverMax)): ?> <strong>Raise these in php.ini, or lower the largest file above: bigger files will be refused.</strong><?php endif; ?> Each file's content is checked, not only its name.</p>

  <h2>Page and price</h2>
  <div class="ad-row2">
    <label>Page title<input name="product_title" value="<?= h($s['product_title']) ?>" maxlength="120"></label>
    <label>Currency sign<input name="currency" value="<?= h($s['currency']) ?>" maxlength="4"></label>
    <label>Minimum price per banner (0 = none)<span class="ad-money"><i><?= h($s['currency']) ?></i><input name="min_price" value="<?= h(Admin::money((int) $s['min_price_cents'])) ?>" inputmode="decimal"></span></label>
  </div>
  <div class="ad-actions"><button type="submit" class="ad-btn">Save limits</button></div>
</form>

<form method="post" class="ad-card ad-inline">
  <?= App::csrfField() ?><input type="hidden" name="action" value="units">
  <label>Measure in
    <select name="units"><option value="imperial" <?= $units === 'imperial' ? 'selected' : '' ?>>Feet and inches, price per ft²</option><option value="metric" <?= $units === 'metric' ? 'selected' : '' ?>>Centimetres, price per m²</option></select></label>
  <button type="submit" class="ad-btn ad-btn--ghost">Switch units</button>
  <span class="ad-note">Switching converts every size and rate for you.</span>
</form>

<form method="post" class="ad-card ad-inline">
  <?= App::csrfField() ?><input type="hidden" name="action" value="password">
  <label>Current password<input type="password" name="current_password" autocomplete="current-password"></label>
  <label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="10"></label>
  <label>New password again<input type="password" name="repeat_password" autocomplete="new-password" minlength="10"></label>
  <button type="submit" class="ad-btn ad-btn--ghost">Change password</button>
</form>
<?php Admin::foot();
