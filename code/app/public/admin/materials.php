<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

use Banner\Admin;
use Banner\App;
use Banner\Format;
use Banner\Pricing;
use function Banner\h;

$user = Admin::requireLogin();
$store = App::store();
$cfg = $store->config();
$units = $cfg['units'];
$au = Format::areaUnit($units);

if (Admin::guardPost()) {
    $rows = [];
    $problems = [];
    foreach ((array) ($_POST['m'] ?? []) as $id => $r) {
        $id = (int) $id;
        if (!is_array($r) || $id <= 0) {
            continue;
        }
        if (!empty($r['delete'])) {
            $rows[] = ['delete', $id];
            continue;
        }
        $name = Admin::text($r['name'] ?? '', 120);
        $rate = Admin::cents($r['rate'] ?? '');
        if ($name === '' || $rate === null || $rate < 1) {
            $problems[] = ($name ?: 'Material #' . $id) . ': needs a name and a rate like 0.79';
            continue;
        }
        $rows[] = ['save', $id, $name, Admin::text($r['description'] ?? '', 255), $rate, (int) ($r['sort'] ?? 0), !empty($r['active'])];
    }
    $n = $_POST['new'] ?? [];
    if (is_array($n) && trim((string) ($n['name'] ?? '')) !== '') {
        $rate = Admin::cents($n['rate'] ?? '');
        if ($rate === null || $rate < 1) {
            $problems[] = 'New material: the rate must look like 0.79';
        } else {
            $rows[] = ['save', null, Admin::text($n['name'], 120), Admin::text($n['description'] ?? '', 255), $rate, (int) ($n['sort'] ?? 99), true];
        }
    }
    if ($problems !== []) {
        Admin::flash('Nothing saved. ' . implode('. ', $problems) . '.', 'bad');
    } else {
        $pdo = $store->pdo();
        $pdo->beginTransaction();
        foreach ($rows as $r) {
            $r[0] === 'delete' ? $store->deleteMaterial($r[1]) : $store->saveMaterial($r[1], $r[2], $r[3], $r[4], $r[5], $r[6]);
        }
        $pdo->commit();
        Admin::flash('Materials saved. The order page uses the new rates now.');
    }
    header('Location: materials.php', true, 303);
    exit;
}

// Example size for the "price for" column: 20' x 10' (or 300 x 100 cm), kept inside the limits.
$l = $cfg['limits'];
$ew = max($l['min_w'], min($l['max_w'], $units === 'metric' ? 300 : 240));
$eh = max($l['min_h'], min($l['max_h'], $units === 'metric' ? 100 : 120));
$areaDiv = Pricing::perUnit($units) ** 2;

Admin::head('Materials and ' . $au . ' rates', 'materials.php', $user);
?>
<p class="ad-lead">Each material has its own price per <?= h($au) ?>. Changes show on the order page as soon as you save. Untick <em>On</em> to hide a material without deleting it.</p>
<?php Admin::tester($cfg); ?>
<form method="post" class="ad-card">
  <?= App::csrfField() ?>
  <div class="ad-scroll">
  <table class="ad-table">
    <thead><tr><th>Material</th><th>Description (shown to shoppers)</th><th class="w-rate">Price per <?= h($au) ?></th><th class="w-num">Order</th><th class="w-chk">On</th><th class="w-ex">Price for <?= h(Format::size($ew, $units)) ?> x <?= h(Format::size($eh, $units)) ?></th><th class="w-chk">Delete</th></tr></thead>
    <tbody>
    <?php foreach ($store->materials() as $m): $id = (int) $m['id']; ?>
      <tr>
        <td><input name="m[<?= $id ?>][name]" value="<?= h($m['name']) ?>" maxlength="120" required aria-label="Material name"></td>
        <td><input name="m[<?= $id ?>][description]" value="<?= h($m['description']) ?>" maxlength="255" aria-label="Description"></td>
        <td><span class="ad-money"><i><?= h($cfg['currency']) ?></i><input name="m[<?= $id ?>][rate]" value="<?= h(Admin::money((int) $m['rate_cents'])) ?>" inputmode="decimal" aria-label="Price per <?= h($au) ?>"></span></td>
        <td><input name="m[<?= $id ?>][sort]" value="<?= (int) $m['sort'] ?>" inputmode="numeric" aria-label="Order"></td>
        <td class="c"><input type="checkbox" name="m[<?= $id ?>][active]" value="1" <?= $m['active'] ? 'checked' : '' ?> aria-label="Shown on the order page"></td>
        <td class="ex"><?= h(Format::money(Pricing::divRound((int) $m['rate_cents'] * $ew * $eh, $areaDiv), $cfg['currency'])) ?></td>
        <td class="c"><input type="checkbox" name="m[<?= $id ?>][delete]" value="1" aria-label="Delete this material"></td>
      </tr>
    <?php endforeach; ?>
      <tr class="ad-new">
        <td><input name="new[name]" placeholder="+ New material name" maxlength="120" aria-label="New material name"></td>
        <td><input name="new[description]" placeholder="Short description" maxlength="255" aria-label="New material description"></td>
        <td><span class="ad-money"><i><?= h($cfg['currency']) ?></i><input name="new[rate]" placeholder="0.00" inputmode="decimal" aria-label="New material price"></span></td>
        <td><input name="new[sort]" value="99" inputmode="numeric" aria-label="New material order"></td>
        <td colspan="3"></td>
      </tr>
    </tbody>
  </table>
  </div>
  <div class="ad-actions"><button type="submit" class="ad-btn">Save materials</button></div>
</form>
<?php Admin::foot();
